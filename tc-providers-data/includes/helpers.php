<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads an ACF field by literal key, falling back to native user_meta when ACF is inactive.
 */
function mp_providers_get_acf($field_key, $user_key, $format_value = true) {
    if (empty($field_key)) {
        return null;
    }

    if (function_exists('get_field')) {
        return get_field($field_key, $user_key, $format_value);
    }

    if (is_string($user_key) && strpos($user_key, 'user_') === 0) {
        $user_id = absint(substr($user_key, 5));
        if ($user_id > 0) {
            return get_user_meta($user_id, $field_key, true);
        }
    }

    return null;
}

/**
 * Reads a semantic profile field prioritizing agnostic provider_* keys,
 * with automatic fallback to legacy_field_map (vendor_*) and native user_meta.
 */
function mp_providers_get_field($semantic_key, $user_id, $format_value = true) {
    $config   = mp_providers_get_config();
    $user_key = 'user_' . absint($user_id);

    $primary_key = isset($config['field_map'][$semantic_key]) ? $config['field_map'][$semantic_key] : '';
    if ($primary_key !== '') {
        $value = mp_providers_get_acf($primary_key, $user_key, $format_value);
        if ($value !== null && $value !== '') {
            return $value;
        }
    }

    $legacy_key = isset($config['legacy_field_map'][$semantic_key]) ? $config['legacy_field_map'][$semantic_key] : '';
    if ($legacy_key !== '' && $legacy_key !== $primary_key) {
        $legacy_value = mp_providers_get_acf($legacy_key, $user_key, $format_value);
        if ($legacy_value !== null && $legacy_value !== '') {
            return $legacy_value;
        }
    }

    return null;
}

/**
 * Reads the provider gallery directly from raw user_meta in a single lookup,
 * avoiding ACF's get_field(..., true) / acf_get_attachment() overhead.
 * Checks canonical `provider_gallery` first, then falls back to `vendor_gallery`.
 *
 * @return array<int, array{type: string, image_id: int, video_url: string}>
 */
function mp_providers_get_gallery_raw($user_id) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return array();
    }

    $meta = get_user_meta($user_id);
    if (!is_array($meta) || empty($meta)) {
        return array();
    }

    $prefix = '';
    $count  = 0;
    foreach (array('provider_gallery', 'vendor_gallery') as $candidate_prefix) {
        if (isset($meta[$candidate_prefix][0]) && is_numeric($meta[$candidate_prefix][0])) {
            $candidate_count = (int) $meta[$candidate_prefix][0];
            if ($candidate_count > 0) {
                $prefix = $candidate_prefix;
                $count  = $candidate_count;
                break;
            }
        }
    }

    if ($prefix === '' || $count < 1) {
        return array();
    }

    $items = array();
    for ($i = 0; $i < $count; $i++) {
        $type_key  = $prefix . '_' . $i . '_type';
        $image_key = $prefix . '_' . $i . '_image';
        $video_key = $prefix . '_' . $i . '_video';

        $type      = isset($meta[$type_key][0]) ? strtolower(trim((string) $meta[$type_key][0])) : 'image';
        $image_id  = (isset($meta[$image_key][0]) && is_numeric($meta[$image_key][0])) ? (int) $meta[$image_key][0] : 0;
        $video_raw = isset($meta[$video_key][0]) ? $meta[$video_key][0] : '';
        $video_url = '';

        if (is_numeric($video_raw) && (int) $video_raw > 0) {
            $resolved = wp_get_attachment_url((int) $video_raw);
            if ($resolved) {
                $video_url = (string) $resolved;
            }
        } elseif (is_string($video_raw)) {
            $video_url = trim($video_raw);
        }

        $items[] = array(
            'type'      => $type !== '' ? $type : 'image',
            'image_id'  => $image_id,
            'video_url' => $video_url,
        );
    }

    return $items;
}

/**
 * Extracts an image URL from an ACF image array, attachment ID, or URL string.
 * For thumbnails, tries card-thumb (300x400) -> custom-card-avatar -> medium -> full URL.
 * For 'full', always returns the original full-size URL (watermarked in S3).
 */
function mp_providers_extract_image_url($image_field, $preferred_size = 'card-thumb') {
    if (empty($image_field)) {
        return null;
    }

    if (is_string($image_field) && !is_numeric(trim($image_field))) {
        return esc_url_raw($image_field);
    }

    $candidates = ($preferred_size === 'full')
        ? array('full')
        : array($preferred_size, 'card-thumb', 'custom-card-avatar', 'medium');

    if (is_array($image_field)) {
        if ($preferred_size !== 'full' && !empty($image_field['sizes']) && is_array($image_field['sizes'])) {
            foreach ($candidates as $size_key) {
                if (!empty($image_field['sizes'][$size_key])) {
                    return esc_url_raw($image_field['sizes'][$size_key]);
                }
            }
        }

        if (!empty($image_field['url'])) {
            return esc_url_raw($image_field['url']);
        }

        if (!empty($image_field['ID'])) {
            $image_field = (int) $image_field['ID'];
        } else {
            return null;
        }
    }

    if (is_numeric(is_string($image_field) ? trim($image_field) : $image_field)) {
        $attachment_id = (int) trim((string) $image_field);
        if ($preferred_size === 'full') {
            $full_url = wp_get_attachment_image_url($attachment_id, 'full');
            return $full_url ? esc_url_raw($full_url) : null;
        }

        $metadata = wp_get_attachment_metadata($attachment_id);
        if (is_array($metadata) && !empty($metadata['sizes']) && is_array($metadata['sizes'])) {
            foreach ($candidates as $size_key) {
                if (isset($metadata['sizes'][$size_key])) {
                    $sized_url = wp_get_attachment_image_url($attachment_id, $size_key);
                    if ($sized_url) {
                        return esc_url_raw($sized_url);
                    }
                }
            }
        }

        $full_url = wp_get_attachment_image_url($attachment_id, 'full');
        return $full_url ? esc_url_raw($full_url) : null;
    }

    return null;
}

/**
 * Sanitizes provider HTML descriptions to a safe allowlist of formatting tags
 * without attributes (prevents inline styles or unwanted markup from WYSIWYG pastes).
 */
function mp_providers_sanitize_description($raw) {
    if (!is_scalar($raw)) {
        return '';
    }

    $html = trim((string) $raw);
    if ($html === '') {
        return '';
    }

    $allowed_tags = array(
        'p'      => array(),
        'br'     => array(),
        'strong' => array(),
        'b'      => array(),
        'em'     => array(),
        'i'      => array(),
        'ul'     => array(),
        'ol'     => array(),
        'li'     => array(),
    );

    if (function_exists('wp_kses')) {
        $clean = wp_kses($html, $allowed_tags);
    } else {
        $clean = strip_tags($html, '<p><br><strong><b><em><i><ul><ol><li>');
    }

    return trim($clean);
}

/**
 * Normalizes availability status to 'green' | 'orange' | 'red'.
 */
function mp_providers_normalize_availability($field) {
    $value = '';
    if (is_array($field) && isset($field['value'])) {
        $value = strtolower(trim((string) $field['value']));
    } elseif (is_string($field)) {
        $value = strtolower(trim($field));
    }

    if (in_array($value, array('green', 'orange', 'red'), true)) {
        return $value;
    }

    if ($value === 'yellow') {
        return 'orange';
    }

    return 'green';
}

/**
 * Normalizes an optional sale price. Returns integer only when > 0 and strictly
 * lower than the regular price; otherwise returns null.
 */
function mp_providers_normalize_sale_price($raw_sale, $regular_price) {
    $regular = (int) $regular_price;
    if ($regular <= 0 || !is_numeric($raw_sale)) {
        return null;
    }

    $sale = (int) round((float) $raw_sale);
    if ($sale <= 0 || $sale >= $regular) {
        return null;
    }

    return $sale;
}

/**
 * Formats a duration in milliseconds as M:SS.
 */
function mp_providers_format_duration($duration_ms) {
    $ms = absint($duration_ms);
    if ($ms < 1) {
        return null;
    }

    $seconds = (int) round($ms / 1000);
    $minutes = (int) floor($seconds / 60);
    $rem     = $seconds % 60;

    return $minutes . ':' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
}

/**
 * Queries published WooCommerce products associated with the provider and splits them into:
 * - service: first product in the configured service category (also overrides base price)
 * - private_media: remaining products (paid catalog with public preview)
 */
function mp_providers_get_user_products($slug) {
    $result = array(
        'service'       => null,
        'private_media' => array(),
    );

    $config = mp_providers_get_config();
    if (empty($slug) || !taxonomy_exists($config['provider_taxonomy'])) {
        return $result;
    }

    $query = new WP_Query(array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 50,
        'no_found_rows'  => true,
        'tax_query'      => array(
            array(
                'taxonomy' => $config['provider_taxonomy'],
                'field'    => 'slug',
                'terms'    => $slug,
            ),
        ),
    ));

    if (!$query->have_posts()) {
        return $result;
    }

    while ($query->have_posts()) {
        $query->the_post();
        $product_id = get_the_ID();
        if (get_post_meta($product_id, '_mp_managed_service_product', true) === '1') {
            continue;
        }
        $title      = html_entity_decode(get_the_title($product_id), ENT_QUOTES, 'UTF-8');
        $price_raw  = get_post_meta($product_id, '_price', true);
        $price      = is_numeric($price_raw) ? (int) round((float) $price_raw) : 0;

        $terms     = wp_get_post_terms($product_id, 'product_cat');
        $cat_slug  = (!is_wp_error($terms) && !empty($terms) && !empty($terms[0]->slug)) ? (string) $terms[0]->slug : '';

        if ($cat_slug === $config['service_category_slug'] && $result['service'] === null) {
            $result['service'] = array(
                'productId' => (int) $product_id,
                'title'     => $title,
                'price'     => $price,
            );
            continue;
        }

        $preview_url = get_post_meta($product_id, '_mp_preview_url', true);
        if (!$preview_url) {
            $preview_url = get_post_meta($product_id, '_topclass_preview_url', true);
        }

        $duration_ms = absint(get_post_meta($product_id, '_mp_video_duration_ms', true));
        if (!$duration_ms) {
            $duration_ms = absint(get_post_meta($product_id, '_topclass_video_duration_ms', true));
        }

        // Anti-transfer guard: hide content products until their private video is processed.
        $allow_unprocessed = defined('MP_ALLOW_UNPROCESSED_CONTENT') && MP_ALLOW_UNPROCESSED_CONTENT;
        if (!$allow_unprocessed && (!$preview_url || $duration_ms < 1)) {
            continue;
        }

        $thumb_id  = get_post_thumbnail_id($product_id);
        $thumb_url = $thumb_id ? mp_providers_extract_image_url($thumb_id, $config['thumb_size']) : null;

        $result['private_media'][] = array(
            'productId' => (int) $product_id,
            'title'     => $title,
            'price'     => $price,
            'preview'   => $preview_url ? esc_url_raw($preview_url) : null,
            'thumb'     => $thumb_url,
            'duration'  => mp_providers_format_duration($duration_ms),
            'type'      => $preview_url ? 'video' : 'image',
        );
    }

    wp_reset_postdata();

    return $result;
}
