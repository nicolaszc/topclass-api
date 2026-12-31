<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks whether X (Twitter) OAuth 1.0a credentials are configured in wp-config.php.
 */
function mp_campaigns_x_is_configured() {
    $cfg = mp_campaigns_get_x_config();
    return ($cfg['api_key'] !== '' && $cfg['api_secret'] !== '' && $cfg['access_token'] !== '' && $cfg['access_secret'] !== '');
}

/**
 * Builds an RFC 5849 OAuth 1.0a Authorization header (HMAC-SHA1).
 * For JSON or multipart bodies, pass an empty $extra_params array.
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
 * Uploads a single image file (JPG/PNG/WEBP) to X media upload v1.1 and returns media_id_string.
 *
 * @return string|WP_Error
 */
function mp_campaigns_x_upload_image($file_path) {
    if (!mp_campaigns_x_is_configured()) {
        return new WP_Error('x_not_configured', 'Faltan credenciales de X en wp-config.php.');
    }
    if (!file_exists($file_path) || !is_readable($file_path)) {
        return new WP_Error('media_missing', 'Archivo de imagen no encontrado: ' . basename($file_path));
    }

    $bytes = @file_get_contents($file_path);
    if ($bytes === false || $bytes === '') {
        return new WP_Error('media_read_error', 'No se pudo leer la imagen.');
    }

    $url    = 'https://upload.twitter.com/1.1/media/upload.json';
    $params = array(
        'media_data' => base64_encode($bytes),
    );

    $res = wp_remote_post($url, array(
        'timeout' => 30,
        'headers' => array(
            'Authorization' => mp_campaigns_x_oauth_header('POST', $url, $params),
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ),
        'body'    => http_build_query($params),
    ));

    if (is_wp_error($res)) {
        return $res;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = json_decode((string) wp_remote_retrieve_body($res), true);

    if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['media_id_string'])) {
        $msg = is_array($body) && !empty($body['error']) ? (string) $body['error'] : ('HTTP ' . $code);
        return new WP_Error('x_media_error', 'Error al subir imagen a X: ' . $msg);
    }

    return (string) $body['media_id_string'];
}

/**
 * Uploads an MP4 video to X using chunked INIT / APPEND / FINALIZE / STATUS.
 *
 * @return string|WP_Error
 */
function mp_campaigns_x_upload_video($file_path) {
    if (!mp_campaigns_x_is_configured()) {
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
    $endpoint = 'https://upload.twitter.com/1.1/media/upload.json';

    // 1. INIT
    $init_params = array(
        'command'        => 'INIT',
        'total_bytes'    => (string) $size,
        'media_type'     => $mime,
        'media_category' => 'tweet_video',
    );
    $init_res = wp_remote_post($endpoint, array(
        'timeout' => 20,
        'headers' => array(
            'Authorization' => mp_campaigns_x_oauth_header('POST', $endpoint, $init_params),
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ),
        'body'    => http_build_query($init_params),
    ));
    if (is_wp_error($init_res)) {
        return $init_res;
    }
    $init_body = json_decode((string) wp_remote_retrieve_body($init_res), true);
    if (empty($init_body['media_id_string'])) {
        return new WP_Error('x_video_init', 'Error INIT video en X (HTTP ' . wp_remote_retrieve_response_code($init_res) . ').');
    }
    $media_id = (string) $init_body['media_id_string'];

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

        $app_res = wp_remote_post($endpoint, array(
            'timeout' => 60,
            'headers' => array(
                'Authorization' => mp_campaigns_x_oauth_header('POST', $endpoint, array()),
                'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
            ),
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
    $fin_res = wp_remote_post($endpoint, array(
        'timeout' => 20,
        'headers' => array(
            'Authorization' => mp_campaigns_x_oauth_header('POST', $endpoint, $fin_params),
            'Content-Type'  => 'application/x-www-form-urlencoded',
        ),
        'body'    => http_build_query($fin_params),
    ));
    if (is_wp_error($fin_res)) {
        return $fin_res;
    }
    $fin_body = json_decode((string) wp_remote_retrieve_body($fin_res), true);

    // 4. STATUS polling if async processing requested
    $attempts = 0;
    while (is_array($fin_body) && !empty($fin_body['processing_info']) && $attempts < 8) {
        $state = (string) ($fin_body['processing_info']['state'] ?? '');
        if ($state === 'succeeded') {
            break;
        }
        if ($state === 'failed') {
            return new WP_Error('x_video_failed', 'X rechazó el procesamiento del video.');
        }
        $wait = max(2, min(10, (int) ($fin_body['processing_info']['check_after_secs'] ?? 3)));
        sleep($wait);

        $status_url = add_query_arg(array(
            'command'  => 'STATUS',
            'media_id' => $media_id,
        ), $endpoint);
        $st_res = wp_remote_get($status_url, array(
            'timeout' => 15,
            'headers' => array(
                'Authorization' => mp_campaigns_x_oauth_header('GET', $status_url, array()),
            ),
        ));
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
        return new WP_Error('x_not_configured', 'Faltan credenciales de X en wp-config.php (MP_X_API_KEY / MP_X_API_SECRET / MP_X_ACCESS_TOKEN / MP_X_ACCESS_SECRET).');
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

    $url = 'https://api.x.com/2/tweets';
    $res = wp_remote_post($url, array(
        'timeout' => 20,
        'headers' => array(
            'Authorization' => mp_campaigns_x_oauth_header('POST', $url, array()),
            'Content-Type'  => 'application/json',
        ),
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
