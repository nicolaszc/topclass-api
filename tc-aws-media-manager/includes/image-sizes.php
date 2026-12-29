<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers thumbnail (card-thumb 300x400) and hero banner (hero-banner 1280x320)
 * sub-sizes (both kept watermark-free in S3 via WordPress's -WxH suffix).
 */
function mp_media_register_image_sizes() {
    $config = mp_media_get_config();
    add_image_size(
        $config['thumb_size_name'],
        (int) $config['thumb_width'],
        (int) $config['thumb_height'],
        true
    );
    add_image_size(
        $config['banner_size_name'],
        (int) $config['banner_width'],
        (int) $config['banner_height'],
        true
    );
}

if (did_action('after_setup_theme')) {
    mp_media_register_image_sizes();
} else {
    add_action('after_setup_theme', 'mp_media_register_image_sizes');
}

/**
 * Keeps only card-thumb (300x400) and hero-banner (1280x320) alongside the original image,
 * preventing unnecessary intermediate sizes from being generated and uploaded to S3.
 */
function mp_media_filter_intermediate_sizes($sizes) {
    $config    = mp_media_get_config();
    $keep_keys = array(
        $config['thumb_size_name'],
        $config['banner_size_name'],
    );

    if (defined('MP_KEEP_WP_THUMBNAIL') && MP_KEEP_WP_THUMBNAIL) {
        $keep_keys[] = 'thumbnail';
    }

    $filtered = array();
    foreach ($keep_keys as $key) {
        if (isset($sizes[$key])) {
            $filtered[$key] = $sizes[$key];
        }
    }

    // Fallbacks in case registered sizes were not present in the incoming array.
    if (!isset($filtered[$config['thumb_size_name']])) {
        $filtered[$config['thumb_size_name']] = array(
            'width'  => (int) $config['thumb_width'],
            'height' => (int) $config['thumb_height'],
            'crop'   => true,
        );
    }

    if (!isset($filtered[$config['banner_size_name']])) {
        $filtered[$config['banner_size_name']] = array(
            'width'  => (int) $config['banner_width'],
            'height' => (int) $config['banner_height'],
            'crop'   => true,
        );
    }

    return $filtered;
}
add_filter('intermediate_image_sizes_advanced', 'mp_media_filter_intermediate_sizes', 99);

/**
 * Ensures hero-banner always generates a distinct 4:1 (-WxH.webp) sub-size:
 * - Larger images use WordPress's standard 1280x320 centered crop.
 * - Smaller images crop proportionally to 4:1 (no upscale, upper-center Y=0.35).
 * - Exact 1280x320 steps down to 1276x319 so the generated file still carries -WxH
 *   and is automatically skipped by the watermark Lambda.
 */
function mp_media_proportional_banner_crop($output, $orig_w, $orig_h, $dest_w, $dest_h, $crop) {
    if ($crop !== true || $orig_w <= 0 || $orig_h <= 0) {
        return $output;
    }

    $config   = mp_media_get_config();
    $banner_w = (int) $config['banner_width'];
    $banner_h = (int) $config['banner_height'];

    if ((int) $dest_w !== $banner_w || (int) $dest_h !== $banner_h) {
        return $output;
    }

    // Exact match: step down to 1276x319 so WP still writes a distinct -WxH.webp sub-size.
    if ((int) $orig_w === $banner_w && (int) $orig_h === $banner_h) {
        return array(0, 0, 2, 0, $banner_w - 4, $banner_h - 1, $banner_w - 4, $banner_h - 1);
    }

    // Larger than or equal in both dimensions: let WP perform standard 1280x320 centered crop.
    if ((int) $orig_w >= $banner_w && (int) $orig_h >= $banner_h) {
        return $output;
    }

    $scale = min($orig_w / $banner_w, $orig_h / $banner_h);
    $new_w = max(1, (int) floor($banner_w * $scale));
    $new_h = max(1, (int) floor($banner_h * $scale));

    if ($new_w >= $orig_w && $new_h >= $orig_h) {
        $new_h = max(1, (int) $orig_h - 1);
    }

    $crop_w = min((int) $orig_w, $new_w);
    $crop_h = min((int) $orig_h, $new_h);
    $s_x    = (int) floor(($orig_w - $crop_w) / 2);
    $s_y    = (int) floor(($orig_h - $crop_h) * 0.35);

    return array(0, 0, $s_x, $s_y, $new_w, $new_h, $crop_w, $crop_h);
}
add_filter('image_resize_dimensions', 'mp_media_proportional_banner_crop', 10, 6);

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
