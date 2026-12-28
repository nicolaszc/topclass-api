<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lee un campo ACF de forma segura (no rompe si ACF no está activo).
 */
function mp_providers_get_acf($field_key, $user_key) {
    if (!function_exists('get_field') || empty($field_key)) {
        return null;
    }

    return get_field($field_key, $user_key);
}

/**
 * Extrae una URL de imagen desde array ACF, ID numérico o string directo.
 * Para thumbnails intenta card-thumb (300x400) -> custom-card-avatar -> medium -> url original.
 * Para 'full' retorna siempre la URL original (con watermark en S3).
 */
function mp_providers_extract_image_url($image_field, $preferred_size = 'card-thumb') {
    if (empty($image_field)) {
        return null;
    }

    if (is_string($image_field)) {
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

    if (is_numeric($image_field)) {
        $attachment_id = (int) $image_field;
        if ($preferred_size !== 'full') {
            foreach ($candidates as $size_key) {
                $sized_url = wp_get_attachment_image_url($attachment_id, $size_key);
                if ($sized_url) {
                    return esc_url_raw($sized_url);
                }
            }
        }

        $full_url = wp_get_attachment_image_url($attachment_id, 'full');
        return $full_url ? esc_url_raw($full_url) : null;
    }

    return null;
}

/**
 * Normaliza el estado de disponibilidad a 'green' | 'orange' | 'red'.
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
 * Formatea una duración en milisegundos como M:SS.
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
 * Consulta los productos WooCommerce asociados al vendor y los separa en:
 * - service: primer producto de la categoría configurada como servicio (incluye override de precio)
 * - private_media: resto de productos (catálogo pago con preview público)
 */
function mp_providers_get_user_products($slug) {
    $result = array(
        'service'       => null,
        'private_media' => array(),
    );

    if (empty($slug) || !taxonomy_exists(mp_providers_get_config()['vendor_taxonomy'])) {
        return $result;
    }

    $config = mp_providers_get_config();
    $query  = new WP_Query(array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 50,
        'no_found_rows'  => true,
        'tax_query'      => array(
            array(
                'taxonomy' => $config['vendor_taxonomy'],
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
