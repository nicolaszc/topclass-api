<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Verifies the shared commerce secret for server-to-server streaming authorization.
 * Self-contained so `tc-aws-media-manager` does not hard-depend on `tc-commerce`.
 *
 * @param WP_REST_Request $request Incoming REST request.
 * @return true|WP_Error
 */
function mp_media_verify_stream_secret_permission($request) {
    if (function_exists('mp_commerce_verify_secret_permission')) {
        return mp_commerce_verify_secret_permission($request);
    }

    $expected = defined('MP_COMMERCE_SECRET') ? trim((string) MP_COMMERCE_SECRET) : '';
    if ($expected === '') {
        return new WP_Error(
            'commerce_not_configured',
            'Commerce secret not configured.',
            array('status' => 503)
        );
    }

    $provided = (string) $request->get_header('X-MP-Commerce-Secret');
    if ($provided === '' || !hash_equals($expected, $provided)) {
        return new WP_Error(
            'forbidden',
            'Invalid streaming authorization credentials.',
            array('status' => 403)
        );
    }

    return true;
}

/**
 * Returns the relative S3 object key for a product's private source video.
 * Prefers direct `_mp_video_s3_path` meta; falls back to WooCommerce `_downloadable_files`.
 */
function mp_media_get_product_s3_path($product_id) {
    $product_id = absint($product_id);
    if ($product_id < 1) {
        return '';
    }

    $direct = trim((string) get_post_meta($product_id, '_mp_video_s3_path', true));
    if ($direct !== '') {
        return ltrim($direct, '/');
    }

    $downloads = get_post_meta($product_id, '_downloadable_files', true);
    if (empty($downloads) || !is_array($downloads)) {
        return '';
    }

    $first = reset($downloads);
    if (!is_array($first) || empty($first['file'])) {
        return '';
    }

    $file_url = (string) $first['file'];
    $parsed   = wp_parse_url($file_url, PHP_URL_PATH);
    return ltrim($parsed ? (string) $parsed : $file_url, '/');
}

/**
 * Returns true when a paid content product has a processed video ready for delivery.
 */
function mp_media_is_product_video_ready($product_id) {
    $product_id = absint($product_id);
    if ($product_id < 1 || get_post_type($product_id) !== 'product') {
        return false;
    }

    if (get_post_meta($product_id, '_mp_video_ready', true) === '1') {
        return mp_media_get_product_s3_path($product_id) !== '';
    }

    $preview_url = (string) get_post_meta($product_id, '_mp_preview_url', true);
    if ($preview_url === '') {
        $preview_url = (string) get_post_meta($product_id, '_topclass_preview_url', true);
    }

    $duration_ms = absint(get_post_meta($product_id, '_mp_video_duration_ms', true));
    if ($duration_ms < 1) {
        $duration_ms = absint(get_post_meta($product_id, '_topclass_video_duration_ms', true));
    }

    return ($preview_url !== '' && $duration_ms > 0 && mp_media_get_product_s3_path($product_id) !== '');
}

/**
 * Checks whether a WordPress user is authorized to stream a product.
 *
 * @return array{access: bool, role: string}
 */
function mp_media_user_has_product_access($user_id, $product_id) {
    $user_id    = absint($user_id);
    $product_id = absint($product_id);

    if ($user_id < 1 || $product_id < 1) {
        return array('access' => false, 'role' => '');
    }

    $user = get_user_by('id', $user_id);
    if (!$user instanceof WP_User) {
        return array('access' => false, 'role' => '');
    }

    if (user_can($user, 'manage_options')) {
        return array('access' => true, 'role' => 'admin');
    }

    if (function_exists('wc_customer_bought_product') && wc_customer_bought_product($user->user_email, $user_id, $product_id)) {
        return array('access' => true, 'role' => 'client');
    }

    $post = get_post($product_id);
    if (!$post instanceof WP_Post) {
        return array('access' => false, 'role' => '');
    }

    if ((int) $post->post_author === $user_id) {
        return array('access' => true, 'role' => 'author');
    }

    $config         = mp_media_get_config();
    $user_vendor_id = absint(get_user_meta($user_id, '_wcpv_active_vendor', true));
    if ($user_vendor_id > 0 && taxonomy_exists($config['provider_taxonomy'])) {
        $product_vendors = wp_get_post_terms($product_id, $config['provider_taxonomy'], array('fields' => 'ids'));
        if (!is_wp_error($product_vendors) && in_array($user_vendor_id, array_map('intval', $product_vendors), true)) {
            return array('access' => true, 'role' => 'vendor');
        }
    }

    return array('access' => false, 'role' => '');
}

/**
 * Resolves display name and slug for the creator owning a product.
 *
 * @return array{name: string, slug: string}
 */
function mp_media_get_product_creator($product_id) {
    $post = get_post($product_id);
    $name = '';
    $slug = '';

    $config = mp_media_get_config();
    if (taxonomy_exists($config['provider_taxonomy'])) {
        $terms = wp_get_post_terms($product_id, $config['provider_taxonomy']);
        if (!is_wp_error($terms) && !empty($terms) && $terms[0] instanceof WP_Term) {
            $slug = sanitize_title((string) $terms[0]->slug);
            $name = html_entity_decode((string) $terms[0]->name, ENT_QUOTES, 'UTF-8');
            $user = get_user_by('slug', $slug);
            if ($user instanceof WP_User) {
                $full = trim($user->first_name . ' ' . $user->last_name);
                if ($full !== '') {
                    $name = $full;
                }
            }
        }
    }

    if ($name === '' && $post instanceof WP_Post) {
        $author = get_user_by('id', (int) $post->post_author);
        if ($author instanceof WP_User) {
            $full = trim($author->first_name . ' ' . $author->last_name);
            $name = $full !== '' ? $full : (string) $author->display_name;
            $slug = sanitize_title($author->user_nicename !== '' ? $author->user_nicename : $author->user_login);
        }
    }

    return array(
        'name' => $name !== '' ? $name : 'Creadora',
        'slug' => $slug,
    );
}

/**
 * Replaces `{{name}}`, `{{title}}`, and `{{site}}` placeholders in caption templates.
 */
function mp_media_render_caption_template($template, $vars) {
    $clean = trim((string) $template);
    if ($clean === '') {
        return '';
    }

    return strtr($clean, array(
        '{{name}}'  => (string) ($vars['name'] ?? ''),
        '{{title}}' => (string) ($vars['title'] ?? ''),
        '{{site}}'  => (string) ($vars['site'] ?? ''),
    ));
}

/**
 * Builds complete stream metadata directly from product meta (avoiding fragile URL->ID lookups).
 *
 * @return array<string, mixed>|null
 */
function mp_media_get_product_stream_meta($product_id) {
    $product_id = absint($product_id);
    $post       = get_post($product_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'product') {
        return null;
    }

    $s3_path = mp_media_get_product_s3_path($product_id);
    if ($s3_path === '') {
        return null;
    }

    $config            = mp_media_get_config();
    $cloudfront_domain = rtrim((string) $config['cloudfront_domain'], '/');
    $path_info         = pathinfo($s3_path);
    $dir_path          = isset($path_info['dirname']) && $path_info['dirname'] !== '.' ? trim((string) $path_info['dirname'], '/') : '';
    $filename_stem     = isset($path_info['filename']) ? (string) $path_info['filename'] : '';

    if ($filename_stem === '') {
        return null;
    }

    $hls_base_url      = $cloudfront_domain . '/' . ($dir_path !== '' ? $dir_path . '/' : '') . 'hls/' . $filename_stem;
    $wildcard_resource = $cloudfront_domain . '/' . ($dir_path !== '' ? $dir_path . '/' : '') . '*';

    $duration_ms = absint(get_post_meta($product_id, '_mp_video_duration_ms', true));
    if ($duration_ms < 1) {
        $duration_ms = absint(get_post_meta($product_id, '_topclass_video_duration_ms', true));
    }

    $width  = absint(get_post_meta($product_id, '_mp_video_width', true));
    $height = absint(get_post_meta($product_id, '_mp_video_height', true));

    // Legacy fallback via attachment_url_to_postid only if direct product meta is absent.
    if ($duration_ms < 1 || $width < 1 || $height < 1) {
        $resource_url  = $cloudfront_domain . '/' . ltrim($s3_path, '/');
        $attachment_id = attachment_url_to_postid($resource_url);
        if ($attachment_id > 0) {
            $att_meta = wp_get_attachment_metadata($attachment_id);
            if (is_array($att_meta)) {
                if ($duration_ms < 1 && !empty($att_meta['length'])) {
                    $duration_ms = (int) round(((float) $att_meta['length'] + 16.0) * 1000);
                }
                if ($width < 1 && !empty($att_meta['width'])) {
                    $width = absint($att_meta['width']);
                }
                if ($height < 1 && !empty($att_meta['height'])) {
                    $height = absint($att_meta['height']);
                }
            }
        }
    }

    $duration_sec = $duration_ms > 0 ? round($duration_ms / 1000, 3) : 60.0;
    if ($width < 1) {
        $width = 1280;
    }
    if ($height < 1) {
        $height = 720;
    }

    $orientation = ($width >= $height) ? 'landscape' : 'portrait';
    $creator     = mp_media_get_product_creator($product_id);
    $title       = html_entity_decode((string) get_the_title($product_id), ENT_QUOTES, 'UTF-8');
    $thumb_id    = get_post_thumbnail_id($product_id);
    $thumb_url   = $thumb_id ? wp_get_attachment_image_url($thumb_id, $config['thumb_size_name']) : null;
    if (!$thumb_url && $thumb_id) {
        $thumb_url = wp_get_attachment_image_url($thumb_id, 'medium');
    }

    $pv_settings = function_exists('mp_site_get_private_video_settings')
        ? mp_site_get_private_video_settings()
        : array(
            'introCaptionTemplate' => '{{name}} · Contenido exclusivo',
            'outroCaptionTemplate' => '{{name}} · {{site}}',
        );

    $site_label = (string) get_bloginfo('name');
    if ($site_label === '') {
        $site_label = 'TopClassClub';
    }
    $tpl_vars = array(
        'name'  => $creator['name'],
        'title' => $title,
        'site'  => $site_label,
    );

    // Dynamic CloudFront cookie TTL: at least 30 min, ~2.5x duration + 10 min buffer, capped at 4h.
    $ttl_seconds = (int) min(14400, max(1800, ceil($duration_sec * 2.5) + 600));

    return array(
        'productId'        => $product_id,
        'title'            => $title,
        'authorName'       => $creator['name'],
        'authorSlug'       => $creator['slug'],
        'publishedAt'      => get_the_date('d-m-Y', $product_id),
        'thumb'            => $thumb_url ? esc_url_raw($thumb_url) : null,
        'hlsBaseUrl'       => $hls_base_url,
        'wildcardResource' => $wildcard_resource,
        'segmentDuration'  => (int) $config['segment_duration'],
        'durationSec'      => $duration_sec,
        'width'            => $width,
        'height'           => $height,
        'orientation'      => $orientation,
        'introCaption'     => mp_media_render_caption_template($pv_settings['introCaptionTemplate'], $tpl_vars),
        'outroCaption'     => mp_media_render_caption_template($pv_settings['outroCaptionTemplate'], $tpl_vars),
        'cookieTtlSec'     => $ttl_seconds,
    );
}

/**
 * Generates CloudFront Signed Cookie values (Policy, Signature, Key-Pair-Id)
 * using the private PEM key kept strictly on the VPS.
 *
 * @return array{policy: string, signature: string, keyPairId: string, expires: int}|null
 */
function mp_media_sign_cloudfront_policy($wildcard_resource, $expires_timestamp) {
    $config      = mp_media_get_config();
    $key_pair_id = $config['cf_key_pair_id'];
    $key_path    = $config['cf_private_key_path'];

    if ($key_pair_id === '' || $key_path === '' || !is_readable($key_path)) {
        return null;
    }

    $private_key = @file_get_contents($key_path);
    if (!$private_key) {
        return null;
    }

    $expires_timestamp = (int) $expires_timestamp;
    $policy_json       = json_encode(
        array(
            'Statement' => array(
                array(
                    'Resource'  => (string) $wildcard_resource,
                    'Condition' => array(
                        'DateLessThan' => array(
                            'AWS:EpochTime' => $expires_timestamp,
                        ),
                    ),
                ),
            ),
        ),
        JSON_UNESCAPED_SLASHES
    );

    if (!$policy_json) {
        return null;
    }

    $signature = '';
    if (!openssl_sign($policy_json, $signature, $private_key, OPENSSL_ALGO_SHA1)) {
        return null;
    }

    $url_safe = function ($bin) {
        return str_replace(array('+', '=', '/'), array('-', '_', '~'), base64_encode($bin));
    };

    return array(
        'policy'    => $url_safe($policy_json),
        'signature' => $url_safe($signature),
        'keyPairId' => $key_pair_id,
        'expires'   => $expires_timestamp,
    );
}

add_action('rest_api_init', function () {
    $config    = mp_media_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/stream/authorize', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_media_rest_authorize_stream',
        'permission_callback' => 'mp_media_verify_stream_secret_permission',
    ));
});

/**
 * POST /wp-json/mp/v1/stream/authorize
 * Authorizes a user (buyer/author/vendor/admin) OR optional master landing password,
 * returning stream metadata and CloudFront signed cookie values.
 */
function mp_media_rest_authorize_stream($request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
        $params = array();
    }

    $product_id      = isset($params['productId']) ? absint($params['productId']) : 0;
    $user_id         = isset($params['userId']) ? absint($params['userId']) : 0;
    $access_password = isset($params['accessPassword']) ? trim((string) $params['accessPassword']) : '';

    if ($product_id < 1 || get_post_type($product_id) !== 'product') {
        return new WP_Error('product_not_found', 'Contenido no encontrado.', array('status' => 404));
    }

    $authorized = false;
    $role       = '';

    if ($user_id > 0) {
        $check = mp_media_user_has_product_access($user_id, $product_id);
        if (!empty($check['access'])) {
            $authorized = true;
            $role       = (string) $check['role'];
        }
    }

    if (!$authorized && $access_password !== '' && function_exists('mp_site_get_private_video_settings')) {
        $pv_settings = mp_site_get_private_video_settings();
        if ($pv_settings['accessPassword'] !== '' && hash_equals($pv_settings['accessPassword'], $access_password)) {
            $authorized = true;
            $role       = 'passcode';
        }
    }

    if (!$authorized) {
        return new WP_Error(
            'stream_forbidden',
            'No tienes acceso a este contenido.',
            array('status' => 403)
        );
    }

    $meta = mp_media_get_product_stream_meta($product_id);
    if ($meta === null) {
        return new WP_Error(
            'stream_not_ready',
            'Este video aún no tiene ruta privada lista para reproducción.',
            array('status' => 404)
        );
    }

    $expires = time() + (int) $meta['cookieTtlSec'];
    $cookies = mp_media_sign_cloudfront_policy($meta['wildcardResource'], $expires);

    unset($meta['wildcardResource'], $meta['cookieTtlSec']);

    return new WP_REST_Response(array(
        'authorized' => true,
        'role'       => $role,
        'cookies'    => $cookies,
        'stream'     => $meta,
    ), 200);
}

/**
 * Legacy-compatible shortcode pointing admins/vendors to the headless protected viewer.
 */
add_shortcode('topclass_secure_content', function ($atts) {
    $atts = shortcode_atts(array(
        'product_id' => '',
    ), $atts);

    $product_id = absint($atts['product_id']);
    if ($product_id < 1) {
        $product_id = absint(get_the_ID());
    }

    if (!is_user_logged_in() || $product_id < 1) {
        return '<p>Inicia sesión para previsualizar este contenido.</p>';
    }

    $check = mp_media_user_has_product_access(get_current_user_id(), $product_id);
    if (empty($check['access'])) {
        return '<p>No tienes permisos para ver este contenido.</p>';
    }

    $frontend_url = defined('MP_FRONTEND_URL') ? rtrim((string) MP_FRONTEND_URL, '/') : 'https://dev.topclassclub.com';
    $viewer_url   = $frontend_url . '/ver/' . $product_id;

    return sprintf(
        '<p><a href="%s" target="_blank" rel="noopener noreferrer" class="button button-primary">Abrir reproductor protegido</a></p>',
        esc_url($viewer_url)
    );
});
