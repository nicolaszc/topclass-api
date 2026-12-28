<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registra el tamaño de thumbnail único usado en cards y galerías (sin watermark en S3).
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
 * Conserva únicamente el tamaño card-thumb (300x400) además del original,
 * evitando generar y subir tamaños intermedios innecesarios a S3.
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

    // Respaldo por si el tamaño registrado no vino en el arreglo inicial.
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
 * Configura el límite máximo de subida desde MP_MAX_UPLOAD_MB (default: 256 MB).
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
