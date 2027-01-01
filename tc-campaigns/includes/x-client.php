<?php

if (!defined('ABSPATH')) {
    exit;
}

define('MP_CAMPAIGNS_X_OAUTH2_OPTION', 'mp_campaigns_x_oauth2_tokens');

/**
 * Reads stored OAuth 2.0 tokens merged with optional wp-config.php overrides.
 *
 * @return array{access_token: string, refresh_token: string, expires_at: int, scope: string, connected_at: string}
 */
function mp_campaigns_x_get_oauth2_tokens() {
    $saved = get_option(MP_CAMPAIGNS_X_OAUTH2_OPTION, array());
    if (!is_array($saved)) {
        $saved = array();
    }

    $cfg     = mp_campaigns_get_x_config();
    $access  = !empty($saved['access_token']) ? trim((string) $saved['access_token']) : $cfg['oauth2_access_token'];
    $refresh = !empty($saved['refresh_token']) ? trim((string) $saved['refresh_token']) : $cfg['oauth2_refresh_token'];

    return array(
        'access_token'  => $access,
        'refresh_token' => $refresh,
        'expires_at'    => isset($saved['expires_at']) ? (int) $saved['expires_at'] : 0,
        'scope'         => isset($saved['scope']) ? (string) $saved['scope'] : '',
        'connected_at'  => isset($saved['connected_at']) ? (string) $saved['connected_at'] : '',
    );
}

/**
 * Persists OAuth 2.0 tokens returned by X API token endpoint.
 *
 * @param array<string, mixed> $token_response Decoded JSON response.
 */
function mp_campaigns_x_save_oauth2_tokens($token_response) {
    $existing   = mp_campaigns_x_get_oauth2_tokens();
    $expires_in = isset($token_response['expires_in']) ? max(60, (int) $token_response['expires_in']) : 7200;

    $data = array(
        'access_token'  => !empty($token_response['access_token']) ? trim((string) $token_response['access_token']) : $existing['access_token'],
        'refresh_token' => !empty($token_response['refresh_token']) ? trim((string) $token_response['refresh_token']) : $existing['refresh_token'],
        'expires_at'    => time() + $expires_in,
        'scope'         => isset($token_response['scope']) ? (string) $token_response['scope'] : $existing['scope'],
        'connected_at'  => $existing['connected_at'] !== '' ? $existing['connected_at'] : current_time('mysql'),
    );

    update_option(MP_CAMPAIGNS_X_OAUTH2_OPTION, $data, false);
    return $data;
}

/**
 * Refreshes the X OAuth 2.0 access token using the stored refresh token.
 *
 * @return string|WP_Error Fresh Bearer access token or error.
 */
function mp_campaigns_x_refresh_oauth2_token() {
    $cfg    = mp_campaigns_get_x_config();
    $tokens = mp_campaigns_x_get_oauth2_tokens();

    if ($cfg['client_id'] === '' || $tokens['refresh_token'] === '') {
        return new WP_Error('x_oauth2_refresh_missing', 'No hay refresh token o MP_X_CLIENT_ID configurado para renovar sesión en X.');
    }

    $headers = array(
        'Content-Type' => 'application/x-www-form-urlencoded',
    );
    $body = array(
        'grant_type'    => 'refresh_token',
        'refresh_token' => $tokens['refresh_token'],
        'client_id'     => $cfg['client_id'],
    );
    if ($cfg['client_secret'] !== '') {
        $headers['Authorization'] = 'Basic ' . base64_encode($cfg['client_id'] . ':' . $cfg['client_secret']);
    }

    $res = wp_remote_post('https://api.x.com/2/oauth2/token', array(
        'timeout' => 20,
        'headers' => $headers,
        'body'    => http_build_query($body),
    ));

    if (is_wp_error($res)) {
        return $res;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $json = json_decode((string) wp_remote_retrieve_body($res), true);

    if ($code < 200 || $code >= 300 || !is_array($json) || empty($json['access_token'])) {
        $msg = is_array($json) && !empty($json['error_description']) ? (string) $json['error_description'] : ('HTTP ' . $code);
        return new WP_Error('x_oauth2_refresh_failed', 'Error al renovar token OAuth 2.0 de X: ' . $msg);
    }

    $saved = mp_campaigns_x_save_oauth2_tokens($json);
    return $saved['access_token'];
}

/**
 * Returns a valid OAuth 2.0 Bearer access token, auto-refreshing if expired or forced.
 *
 * @param bool $force_refresh Force refresh even if token appears unexpired.
 * @return string|WP_Error
 */
function mp_campaigns_x_get_valid_oauth2_token($force_refresh = false) {
    $tokens = mp_campaigns_x_get_oauth2_tokens();
    $cfg    = mp_campaigns_get_x_config();

    $needs_refresh = $force_refresh
        || ($tokens['access_token'] === '' && $tokens['refresh_token'] !== '')
        || ($tokens['expires_at'] > 0 && time() >= ($tokens['expires_at'] - 120));

    if ($needs_refresh && $tokens['refresh_token'] !== '' && $cfg['client_id'] !== '') {
        return mp_campaigns_x_refresh_oauth2_token();
    }

    if ($tokens['access_token'] === '') {
        return new WP_Error('x_oauth2_missing', 'La cuenta de X no está conectada por OAuth 2.0.');
    }

    return $tokens['access_token'];
}

/**
 * Returns active X authentication mode: 'oauth2', 'oauth1', or ''.
 */
function mp_campaigns_x_get_auth_mode() {
    $tokens = mp_campaigns_x_get_oauth2_tokens();
    if ($tokens['access_token'] !== '' || $tokens['refresh_token'] !== '') {
        return 'oauth2';
    }

    $cfg = mp_campaigns_get_x_config();
    if ($cfg['api_key'] !== '' && $cfg['api_secret'] !== '' && $cfg['access_token'] !== '' && $cfg['access_secret'] !== '') {
        return 'oauth1';
    }

    return '';
}

/**
 * Checks whether X (Twitter) credentials are configured via OAuth 2.0 or legacy OAuth 1.0a.
 */
function mp_campaigns_x_is_configured() {
    return mp_campaigns_x_get_auth_mode() !== '';
}

/**
 * Starts the 1-click OAuth 2.0 PKCE authorization flow from WP Admin.
 */
function mp_campaigns_handle_x_oauth_start() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_x_oauth_start', 'mp_x_oauth_nonce');

    $cfg = mp_campaigns_get_x_config();
    if ($cfg['client_id'] === '') {
        mp_campaigns_admin_redirect('error', 'campaigns', 'Define MP_X_CLIENT_ID (y MP_X_CLIENT_SECRET) en wp-config.php antes de conectar X.');
    }

    try {
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $state    = bin2hex(random_bytes(16));
    } catch (Exception $e) {
        $verifier = wp_generate_password(64, false, false);
        $state    = md5(wp_generate_password(32, false, false) . microtime(true));
    }

    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    set_transient('mp_x_pkce_' . $state, array(
        'verifier' => $verifier,
        'user_id'  => get_current_user_id(),
    ), 10 * MINUTE_IN_SECONDS);

    $auth_url = add_query_arg(array(
        'response_type'         => 'code',
        'client_id'             => $cfg['client_id'],
        'redirect_uri'          => mp_campaigns_get_x_oauth2_redirect_uri(),
        'scope'                 => 'tweet.read tweet.write users.read media.write offline.access',
        'state'                 => $state,
        'code_challenge'        => $challenge,
        'code_challenge_method' => 'S256',
    ), 'https://x.com/i/oauth2/authorize');

    wp_redirect($auth_url);
    exit;
}
add_action('admin_post_mp_campaigns_x_oauth_start', 'mp_campaigns_handle_x_oauth_start');

/**
 * Handles the OAuth 2.0 callback from X and stores access + refresh tokens.
 */
function mp_campaigns_handle_x_oauth_callback() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }

    if (!empty($_GET['error'])) {
        $err = sanitize_text_field((string) wp_unslash($_GET['error_description'] ?? $_GET['error']));
        mp_campaigns_admin_redirect('error', 'campaigns', 'Autorización cancelada en X: ' . $err);
    }

    $state = isset($_GET['state']) ? sanitize_text_field((string) wp_unslash($_GET['state'])) : '';
    $code  = isset($_GET['code']) ? trim((string) wp_unslash($_GET['code'])) : '';

    if ($state === '' || $code === '') {
        mp_campaigns_admin_redirect('error', 'campaigns', 'Respuesta OAuth 2.0 incompleta desde X.');
    }

    $pkce = get_transient('mp_x_pkce_' . $state);
    delete_transient('mp_x_pkce_' . $state);

    if (!is_array($pkce) || empty($pkce['verifier'])) {
        mp_campaigns_admin_redirect('error', 'campaigns', 'La sesión de autorización expiró. Intenta conectar nuevamente.');
    }

    $cfg     = mp_campaigns_get_x_config();
    $headers = array(
        'Content-Type' => 'application/x-www-form-urlencoded',
    );
    if ($cfg['client_secret'] !== '') {
        $headers['Authorization'] = 'Basic ' . base64_encode($cfg['client_id'] . ':' . $cfg['client_secret']);
    }

    $res = wp_remote_post('https://api.x.com/2/oauth2/token', array(
        'timeout' => 20,
        'headers' => $headers,
        'body'    => http_build_query(array(
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => mp_campaigns_get_x_oauth2_redirect_uri(),
            'code_verifier' => (string) $pkce['verifier'],
            'client_id'     => $cfg['client_id'],
        )),
    ));

    if (is_wp_error($res)) {
        mp_campaigns_admin_redirect('error', 'campaigns', 'Error de red intercambiando token con X: ' . $res->get_error_message());
    }

    $http_code = (int) wp_remote_retrieve_response_code($res);
    $json      = json_decode((string) wp_remote_retrieve_body($res), true);

    if ($http_code < 200 || $http_code >= 300 || !is_array($json) || empty($json['access_token'])) {
        $detail = is_array($json) && !empty($json['error_description']) ? (string) $json['error_description'] : ('HTTP ' . $http_code);
        mp_campaigns_admin_redirect('error', 'campaigns', 'X rechazó el intercambio de token: ' . $detail);
    }

    mp_campaigns_x_save_oauth2_tokens($json);
    mp_campaigns_admin_redirect('updated', 'campaigns', '¡Cuenta de X conectada correctamente por OAuth 2.0!');
}
add_action('admin_post_mp_campaigns_x_oauth_callback', 'mp_campaigns_handle_x_oauth_callback');

/**
 * Disconnects stored OAuth 2.0 tokens cleanly.
 */
function mp_campaigns_handle_x_oauth_disconnect() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_x_oauth_disconnect', 'mp_x_disc_nonce');

    delete_option(MP_CAMPAIGNS_X_OAUTH2_OPTION);
    mp_campaigns_admin_redirect('updated', 'campaigns', 'Cuenta de X desconectada.');
}
add_action('admin_post_mp_campaigns_x_oauth_disconnect', 'mp_campaigns_handle_x_oauth_disconnect');

/**
 * Builds an RFC 5849 OAuth 1.0a Authorization header (HMAC-SHA1) for legacy apps.
 */
function mp_campaigns_x_oauth_header($method, $url, $extra_params = array()) {
    $cfg = mp_campaigns_get_x_config();

    $oauth = array(
        'oauth_consumer_key'     => $cfg['api_key'],
        'oauth_nonce'            => wp_generate_password(24, false, false),
        'oauth_signature_method' => 'HMAC-SHA1',
        'oauth_timestamp'        => (string) time(),
        'oauth_token'            => $cfg['access_token'],
        'oauth_version'          => '1.0',
    );

    $parsed   = wp_parse_url($url);
    $base_url = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . ($parsed['path'] ?? '');

    $sig_params = array_merge($oauth, is_array($extra_params) ? $extra_params : array());
    if (!empty($parsed['query'])) {
        parse_str($parsed['query'], $q_params);
        if (is_array($q_params)) {
            $sig_params = array_merge($sig_params, $q_params);
        }
    }

    $encoded = array();
    foreach ($sig_params as $k => $v) {
        $encoded[rawurlencode((string) $k)] = rawurlencode((string) $v);
    }
    ksort($encoded);

    $pairs = array();
    foreach ($encoded as $k => $v) {
        $pairs[] = $k . '=' . $v;
    }

    $base_string = strtoupper($method) . '&' . rawurlencode($base_url) . '&' . rawurlencode(implode('&', $pairs));
    $signing_key = rawurlencode($cfg['api_secret']) . '&' . rawurlencode($cfg['access_secret']);
    $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $base_string, $signing_key, true));

    $header_parts = array();
    foreach ($oauth as $k => $v) {
        $header_parts[] = rawurlencode($k) . '="' . rawurlencode($v) . '"';
    }

    return 'OAuth ' . implode(', ', $header_parts);
}

/**
 * Extracts media ID from either X API v2 (`data.id` / `id`) or v1.1 (`media_id_string`).
 */
function mp_campaigns_x_extract_media_id($body) {
    if (!is_array($body)) {
        return '';
    }
    if (!empty($body['data']['id'])) {
        return (string) $body['data']['id'];
    }
    if (!empty($body['id'])) {
        return (string) $body['id'];
    }
    if (!empty($body['media_id_string'])) {
        return (string) $body['media_id_string'];
    }
    return '';
}

/**
 * Performs an authenticated X request supporting OAuth 2.0 (with single 401 refresh retry) and OAuth 1.0a.
 *
 * @return array|WP_Error wp_remote_request response array or WP_Error.
 */
function mp_campaigns_x_request($method, $url, $args = array(), $oauth1_extra_params = array()) {
    $mode = mp_campaigns_x_get_auth_mode();
    if ($mode === '') {
        return new WP_Error('x_not_configured', 'X API no está conectada. Usa OAuth 2.0 desde Campañas o define claves OAuth 1.0a.');
    }

    if (!isset($args['headers']) || !is_array($args['headers'])) {
        $args['headers'] = array();
    }
    $args['method'] = strtoupper($method);

    if ($mode === 'oauth2') {
        $token = mp_campaigns_x_get_valid_oauth2_token(false);
        if (is_wp_error($token)) {
            return $token;
        }
        $args['headers']['Authorization'] = 'Bearer ' . $token;
        $res = wp_remote_request($url, $args);

        if (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 401) {
            $refreshed = mp_campaigns_x_get_valid_oauth2_token(true);
            if (!is_wp_error($refreshed)) {
                $args['headers']['Authorization'] = 'Bearer ' . $refreshed;
                $res = wp_remote_request($url, $args);
            }
        }
        return $res;
    }

    $args['headers']['Authorization'] = mp_campaigns_x_oauth_header($method, $url, $oauth1_extra_params);
    return wp_remote_request($url, $args);
}

/**
 * Uploads a single image file (JPG/PNG/WEBP) to X and returns media_id.
 * Uses X API v2 (`/2/media/upload`) under OAuth 2.0 and legacy v1.1 under OAuth 1.0a.
 *
 * @return string|WP_Error
 */
function mp_campaigns_x_upload_image($file_path) {
    $mode = mp_campaigns_x_get_auth_mode();
    if ($mode === '') {
        return new WP_Error('x_not_configured', 'Faltan credenciales de X en wp-config.php.');
    }
    if (!file_exists($file_path) || !is_readable($file_path)) {
        return new WP_Error('media_missing', 'Archivo de imagen no encontrado: ' . basename($file_path));
    }

    $bytes = @file_get_contents($file_path);
    if ($bytes === false || $bytes === '') {
        return new WP_Error('media_read_error', 'No se pudo leer la imagen.');
    }

    if ($mode === 'oauth2') {
        $mime     = wp_check_filetype($file_path)['type'] ?: 'image/jpeg';
        $filename = sanitize_file_name(basename($file_path)) ?: 'image.jpg';
        $boundary = wp_generate_password(24, false, false);

        $mp_body = "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"media_category\"\r\n\r\ntweet_image\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"media_type\"\r\n\r\n{$mime}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"media\"; filename=\"{$filename}\"\r\n"
            . "Content-Type: {$mime}\r\n\r\n"
            . $bytes . "\r\n"
            . "--{$boundary}--\r\n";

        $res = mp_campaigns_x_request('POST', 'https://api.x.com/2/media/upload', array(
            'timeout' => 30,
            'headers' => array(
                'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
            ),
            'body'    => $mp_body,
        ));
    } else {
        $url    = 'https://upload.twitter.com/1.1/media/upload.json';
        $params = array('media_data' => base64_encode($bytes));
        $res    = mp_campaigns_x_request('POST', $url, array(
            'timeout' => 30,
            'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
            'body'    => http_build_query($params),
        ), $params);
    }

    if (is_wp_error($res)) {
        return $res;
    }

    $code     = (int) wp_remote_retrieve_response_code($res);
    $body     = json_decode((string) wp_remote_retrieve_body($res), true);
    $media_id = mp_campaigns_x_extract_media_id($body);

    if ($code < 200 || $code >= 300 || $media_id === '') {
        $msg = is_array($body) && !empty($body['detail']) ? (string) $body['detail']
            : (is_array($body) && !empty($body['error']) ? (string) $body['error'] : ('HTTP ' . $code));
        return new WP_Error('x_media_error', 'Error al subir imagen a X: ' . $msg);
    }

    return $media_id;
}

/**
 * Uploads an MP4 video to X using chunked INIT / APPEND / FINALIZE / STATUS.
 * Uses X API v2 (`/2/media/upload`) under OAuth 2.0 and legacy v1.1 under OAuth 1.0a.
 *
 * @return string|WP_Error
 */
function mp_campaigns_x_upload_video($file_path) {
    $mode = mp_campaigns_x_get_auth_mode();
    if ($mode === '') {
        return new WP_Error('x_not_configured', 'Faltan credenciales de X en wp-config.php.');
    }
    if (!file_exists($file_path) || !is_readable($file_path)) {
        return new WP_Error('video_missing', 'Archivo de video no encontrado.');
    }

    $size = filesize($file_path);
    if (!$size || $size <= 0) {
        return new WP_Error('video_empty', 'El archivo de video está vacío.');
    }

    $mime     = wp_check_filetype($file_path)['type'] ?: 'video/mp4';
    $endpoint = ($mode === 'oauth2')
        ? 'https://api.x.com/2/media/upload'
        : 'https://upload.twitter.com/1.1/media/upload.json';

    // 1. INIT
    $init_params = array(
        'command'        => 'INIT',
        'total_bytes'    => (string) $size,
        'media_type'     => $mime,
        'media_category' => 'tweet_video',
    );
    $init_url = ($mode === 'oauth2') ? add_query_arg($init_params, $endpoint) : $endpoint;
    $init_res = mp_campaigns_x_request('POST', $init_url, array(
        'timeout' => 20,
        'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
        'body'    => ($mode === 'oauth2') ? '' : http_build_query($init_params),
    ), $init_params);

    if (is_wp_error($init_res)) {
        return $init_res;
    }
    $init_body = json_decode((string) wp_remote_retrieve_body($init_res), true);
    $media_id  = mp_campaigns_x_extract_media_id($init_body);
    if ($media_id === '') {
        return new WP_Error('x_video_init', 'Error INIT video en X (HTTP ' . wp_remote_retrieve_response_code($init_res) . ').');
    }

    // 2. APPEND chunks (multipart/form-data)
    $handle = @fopen($file_path, 'rb');
    if (!$handle) {
        return new WP_Error('video_open', 'No se pudo abrir el video para lectura.');
    }
    $segment = 0;
    while (!feof($handle)) {
        $chunk = fread($handle, 2 * 1024 * 1024);
        if ($chunk === false || $chunk === '') {
            break;
        }
        $boundary = wp_generate_password(24, false, false);
        $mp_body  = "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"command\"\r\n\r\nAPPEND\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"media_id\"\r\n\r\n{$media_id}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"segment_index\"\r\n\r\n{$segment}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"media\"; filename=\"chunk.mp4\"\r\n"
            . "Content-Type: application/octet-stream\r\n\r\n"
            . $chunk . "\r\n"
            . "--{$boundary}--\r\n";

        $app_res = mp_campaigns_x_request('POST', $endpoint, array(
            'timeout' => 60,
            'headers' => array('Content-Type' => 'multipart/form-data; boundary=' . $boundary),
            'body'    => $mp_body,
        ));
        $app_code = is_wp_error($app_res) ? 0 : (int) wp_remote_retrieve_response_code($app_res);
        if (is_wp_error($app_res) || $app_code < 200 || $app_code >= 300) {
            fclose($handle);
            return new WP_Error('x_video_append', 'Error APPEND video en X (segmento ' . $segment . ').');
        }
        $segment++;
    }
    fclose($handle);

    // 3. FINALIZE
    $fin_params = array(
        'command'  => 'FINALIZE',
        'media_id' => $media_id,
    );
    $fin_url = ($mode === 'oauth2') ? add_query_arg($fin_params, $endpoint) : $endpoint;
    $fin_res = mp_campaigns_x_request('POST', $fin_url, array(
        'timeout' => 20,
        'headers' => array('Content-Type' => 'application/x-www-form-urlencoded'),
        'body'    => ($mode === 'oauth2') ? '' : http_build_query($fin_params),
    ), $fin_params);

    if (is_wp_error($fin_res)) {
        return $fin_res;
    }
    $fin_body = json_decode((string) wp_remote_retrieve_body($fin_res), true);

    // 4. STATUS polling if async processing requested
    $attempts = 0;
    while (is_array($fin_body) && $attempts < 8) {
        $proc = !empty($fin_body['data']['processing_info'])
            ? $fin_body['data']['processing_info']
            : (!empty($fin_body['processing_info']) ? $fin_body['processing_info'] : null);
        if (!is_array($proc)) {
            break;
        }
        $state = (string) ($proc['state'] ?? '');
        if ($state === 'succeeded') {
            break;
        }
        if ($state === 'failed') {
            return new WP_Error('x_video_failed', 'X rechazó el procesamiento del video.');
        }
        $wait = max(2, min(10, (int) ($proc['check_after_secs'] ?? 3)));
        sleep($wait);

        $status_url = add_query_arg(array(
            'command'  => 'STATUS',
            'media_id' => $media_id,
        ), $endpoint);
        $st_res = mp_campaigns_x_request('GET', $status_url, array('timeout' => 15));
        if (is_wp_error($st_res)) {
            break;
        }
        $fin_body = json_decode((string) wp_remote_retrieve_body($st_res), true);
        $attempts++;
    }

    return $media_id;
}

/**
 * Publishes a tweet via X API v2 (text-only, media-only, or combined).
 *
 * @param string   $text      Tweet body text.
 * @param string[] $media_ids Optional uploaded X media IDs (max 4 images or 1 video).
 * @return array{id: string, url: string}|WP_Error
 */
function mp_campaigns_x_publish_tweet($text, $media_ids = array()) {
    if (!mp_campaigns_x_is_configured()) {
        return new WP_Error('x_not_configured', 'X no está conectado. Usa OAuth 2.0 en Campañas o define MP_X_* en wp-config.php.');
    }

    $payload = array();
    $clean   = trim((string) $text);
    if ($clean !== '') {
        $payload['text'] = $clean;
    }

    $clean_media = array_values(array_filter(array_map('strval', (array) $media_ids)));
    if (!empty($clean_media)) {
        $payload['media'] = array('media_ids' => array_slice($clean_media, 0, 4));
    }

    if (empty($payload)) {
        return new WP_Error('x_empty_post', 'La publicación no tiene texto ni medios.');
    }

    $res = mp_campaigns_x_request('POST', 'https://api.x.com/2/tweets', array(
        'timeout' => 20,
        'headers' => array('Content-Type' => 'application/json'),
        'body'    => wp_json_encode($payload),
    ));

    if (is_wp_error($res)) {
        return $res;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = json_decode((string) wp_remote_retrieve_body($res), true);

    if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['data']['id'])) {
        $detail = '';
        if (is_array($body)) {
            if (!empty($body['detail'])) {
                $detail = (string) $body['detail'];
            } elseif (!empty($body['title'])) {
                $detail = (string) $body['title'];
            }
        }
        return new WP_Error('x_post_error', 'Error publicando en X: ' . ($detail !== '' ? $detail : ('HTTP ' . $code)));
    }

    $tweet_id = (string) $body['data']['id'];
    return array(
        'id'  => $tweet_id,
        'url' => 'https://x.com/i/web/status/' . $tweet_id,
    );
}

/**
 * Hooks tc-messaging's X dispatch filter for simple text tweets.
 */
add_filter('mp_messaging_dispatch_x', function ($handled, $user, $rendered, $context) {
    if ($handled !== null) {
        return $handled;
    }
    $text = is_array($rendered) && !empty($rendered['body']) ? (string) $rendered['body'] : '';
    $res  = mp_campaigns_x_publish_tweet($text);
    return is_wp_error($res) ? $res : true;
}, 10, 4);
