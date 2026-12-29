<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the single thumbnail size used in cards and galleries (kept watermark-free in S3).
 */
function mp_media_register_image_sizes() {
    $config = mp_media_get_config();
    add_image_size(
        $config['thumb_size_name'],
        (int) $config['thumb_width'],
        (int) $config['thumb_height'],
        true
    );
}

if (did_action('after_setup_theme')) {
    mp_media_register_image_sizes();
} else {
    add_action('after_setup_theme', 'mp_media_register_image_sizes');
}

/**
 * Keeps only card-thumb (300x400) alongside the original image,
 * preventing unnecessary intermediate sizes from being generated and uploaded to S3.
 */
function mp_media_filter_intermediate_sizes($sizes) {
    $config     = mp_media_get_config();
    $keep_keys  = array($config['thumb_size_name']);

    if (defined('MP_KEEP_WP_THUMBNAIL') && MP_KEEP_WP_THUMBNAIL) {
        $keep_keys[] = 'thumbnail';
    }

    $filtered = array();
    foreach ($keep_keys as $key) {
        if (isset($sizes[$key])) {
            $filtered[$key] = $sizes[$key];
        }
    }

    // Fallback in case the registered size was not present in the incoming array.
    if (!isset($filtered[$config['thumb_size_name']])) {
        $filtered[$config['thumb_size_name']] = array(
            'width'  => (int) $config['thumb_width'],
            'height' => (int) $config['thumb_height'],
            'crop'   => true,
        );
    }

    return $filtered;
}
add_filter('intermediate_image_sizes_advanced', 'mp_media_filter_intermediate_sizes', 99);

/**
 * Sets maximum upload size limit from MP_MAX_UPLOAD_MB (default: 256 MB).
 */
function mp_media_max_upload_bytes() {
    $mb = defined('MP_MAX_UPLOAD_MB') ? absint(MP_MAX_UPLOAD_MB) : 256;
    if ($mb < 1) {
        $mb = 256;
    }
    return $mb * 1024 * 1024;
}
add_filter('upload_size_limit', 'mp_media_max_upload_bytes', 999);
add_filter('max_upload_size', 'mp_media_max_upload_bytes', 999);

/**
 * Outputs generated image sub-sizes (card-thumb 300x400) as WebP by default.
 */
function mp_media_output_subsizes_as_webp($formats) {
    if (defined('MP_CONVERT_IMAGES_TO_WEBP') && !MP_CONVERT_IMAGES_TO_WEBP) {
        return $formats;
    }

    $formats['image/jpeg'] = 'image/webp';
    $formats['image/png']  = 'image/webp';

    return $formats;
}
add_filter('image_editor_output_format', 'mp_media_output_subsizes_as_webp');
