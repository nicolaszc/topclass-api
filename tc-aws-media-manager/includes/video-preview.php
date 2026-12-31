<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates the private token sent by the AWS Lambda job.
 */
function mp_media_preview_api_permission($request) {
    $config   = mp_media_get_config();
    $expected = (string) $config['preview_api_token'];
    $provided = (string) $request->get_header('X-Media-Preview-Token');

    if ($provided === '') {
        $provided = (string) $request->get_header('X-Topclass-Preview-Token');
    }

    return $expected !== '' && $provided !== '' && hash_equals($expected, $provided);
}

/**
 * Saves the public preview URL and video duration on the product.
 */
function mp_media_save_video_preview_meta($request) {
    $config      = mp_media_get_config();
    $product_id  = absint($request->get_param('product_id'));
    $preview_url = esc_url_raw((string) $request->get_param('preview_url'));
    $duration_ms = absint($request->get_param('duration_ms'));

    if (!$product_id || get_post_type($product_id) !== 'product') {
        return new WP_Error('invalid_product', 'Product does not exist.', array('status' => 400));
    }

    $expected_host = strtolower((string) wp_parse_url($config['cloudfront_domain'], PHP_URL_HOST));
    $url_host      = strtolower((string) wp_parse_url($preview_url, PHP_URL_HOST));
    $url_scheme    = wp_parse_url($preview_url, PHP_URL_SCHEME);

    if (!$preview_url || $url_scheme !== 'https' || ($expected_host !== '' && $url_host !== $expected_host)) {
        return new WP_Error('invalid_preview_url', 'Invalid preview URL.', array('status' => 400));
    }

    if ($duration_ms < 1) {
        return new WP_Error('invalid_duration', 'Duration must be greater than zero.', array('status' => 400));
    }

    update_post_meta($product_id, '_mp_preview_url', $preview_url);
    update_post_meta($product_id, '_mp_video_duration_ms', $duration_ms);
    update_post_meta($product_id, '_mp_video_ready', '1');

    // Temporary backwards compatibility while legacy sites migrate.
    update_post_meta($product_id, '_topclass_preview_url', $preview_url);
    update_post_meta($product_id, '_topclass_video_duration_ms', $duration_ms);

    return rest_ensure_response(array(
        'product_id'  => $product_id,
        'preview_url' => $preview_url,
        'duration_ms' => $duration_ms,
        'saved'       => true,
    ));
}

add_action('rest_api_init', function () {
    $config    = mp_media_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/video-preview', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_media_save_video_preview_meta',
        'permission_callback' => 'mp_media_preview_api_permission',
    ));

    if ($namespace !== 'topclass/v1') {
        register_rest_route('topclass/v1', '/video-preview', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'mp_media_save_video_preview_meta',
            'permission_callback' => 'mp_media_preview_api_permission',
        ));
    }
});

/**
 * Read-only product sidebar metabox displaying the saved preview video.
 */
function mp_media_render_video_preview_metabox($post) {
    $preview_url = get_post_meta($post->ID, '_mp_preview_url', true);
    if (!$preview_url) {
        $preview_url = get_post_meta($post->ID, '_topclass_preview_url', true);
    }

    $duration_ms = absint(get_post_meta($post->ID, '_mp_video_duration_ms', true));
    if (!$duration_ms) {
        $duration_ms = absint(get_post_meta($post->ID, '_topclass_video_duration_ms', true));
    }

    if (!$preview_url) {
        echo '<p>Todavía no hay un preview guardado para este producto.</p>';
        return;
    }

    if ($duration_ms > 0) {
        $seconds = (int) round($duration_ms / 1000);
        $label   = floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
        echo '<p><strong>Duración del video:</strong> ' . esc_html($label) . '</p>';
    }

    echo '<video controls muted playsinline preload="metadata" style="display:block;width:100%;max-width:360px;height:auto;">';
    echo '<source src="' . esc_url($preview_url) . '" type="video/mp4">';
    echo '</video>';
    echo '<p><a href="' . esc_url($preview_url) . '" target="_blank" rel="noopener noreferrer">Abrir preview</a></p>';
}

add_action('add_meta_boxes_product', function () {
    add_meta_box(
        'mp-media-video-preview',
        'Preview de video',
        'mp_media_render_video_preview_metabox',
        'product',
        'side',
        'default'
    );
});
