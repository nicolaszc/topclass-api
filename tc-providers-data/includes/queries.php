<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Obtiene los usuarios proveedores ordenados de forma determinística por ID ASC.
 */
function mp_providers_get_vendor_users() {
    $config = mp_providers_get_config();
    $query  = new WP_User_Query(array(
        'role'    => $config['provider_role'],
        'orderby' => 'ID',
        'order'   => 'ASC',
    ));

    $results = $query->get_results();
    return is_array($results) ? $results : array();
}

/**
 * Busca un usuario proveedor por ID numérico o slug (user_login / user_nicename).
 */
function mp_providers_find_user($identifier) {
    $config = mp_providers_get_config();
    $user   = false;

    if (is_numeric($identifier)) {
        $user = get_user_by('id', absint($identifier));
    } else {
        $slug = sanitize_title((string) $identifier);
        $user = get_user_by('login', $identifier);
        if (!$user) {
            $user = get_user_by('slug', $slug);
        }
    }

    if (!$user || !in_array($config['provider_role'], (array) $user->roles, true)) {
        return null;
    }

    return $user;
}

/**
 * Construye el payload de un proveedor compatible con la interfaz Provider del front.
 * Retorna null si le faltan campos mínimos (name, slug, priceFrom, location).
 */
function mp_providers_format_provider($user) {
    if (!$user instanceof WP_User) {
        return null;
    }

    $config   = mp_providers_get_config();
    $fields   = $config['field_map'];
    $user_key = 'user_' . $user->ID;

    $full_name = trim($user->first_name . ' ' . $user->last_name);
    if ($full_name === '') {
        $full_name = trim((string) $user->display_name);
    }

    $slug = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);

    $district_field = mp_providers_get_acf($fields['district'], $user_key);
    $district_value = is_array($district_field) ? (string) ($district_field['value'] ?? '') : '';
    $district_label = is_array($district_field) ? (string) ($district_field['label'] ?? '') : (string) $district_field;

    $price_acf = mp_providers_get_acf($fields['price'], $user_key);
    $price     = is_numeric($price_acf) ? (int) round((float) $price_acf) : 0;

    $products_data = mp_providers_get_user_products($slug);
    if (!empty($products_data['service']['price'])) {
        $price = (int) $products_data['service']['price'];
    }

    if ($full_name === '' || $slug === '' || $price <= 0 || ($district_value === '' && $district_label === '')) {
        return null;
    }

    $image_field = mp_providers_get_acf($fields['image'], $user_key);
    $image_url   = mp_providers_extract_image_url($image_field, $config['thumb_size']);

    $shows_map  = (bool) mp_providers_get_acf($fields['shows_map'], $user_key);
    $map_field  = mp_providers_get_acf($fields['google_map'], $user_key);
    $lat        = ($shows_map && is_array($map_field) && isset($map_field['lat']) && is_numeric($map_field['lat'])) ? (float) $map_field['lat'] : null;
    $lng        = ($shows_map && is_array($map_field) && isset($map_field['lng']) && is_numeric($map_field['lng'])) ? (float) $map_field['lng'] : null;

    $schedule_full = mp_providers_get_acf($fields['schedule'], $user_key);
    if ($schedule_full) {
        $schedule = 'Full-time';
    } else {
        $from     = trim((string) mp_providers_get_acf($fields['schedule_from'], $user_key));
        $to       = trim((string) mp_providers_get_acf($fields['schedule_to'], $user_key));
        $schedule = ($from !== '' && $to !== '') ? ('de ' . $from . ' a ' . $to) : null;
    }

    $country_field = mp_providers_get_acf($fields['country'], $user_key);
    $country_label = is_array($country_field) ? (string) ($country_field['label'] ?? '') : (string) $country_field;

    $rank_raw = mp_providers_get_acf($fields['rank'], $user_key);
    $rank     = is_numeric($rank_raw) ? max(0, min(3, (int) $rank_raw)) : 0;

    $featured_raw = mp_providers_get_acf($fields['featured'], $user_key);
    $featured     = $featured_raw !== null ? (bool) $featured_raw : false;

    $categories = array();
    if ($products_data['service'] !== null) {
        $categories[] = $config['service_category_slug'];
    }

    $raw_phone = (string) mp_providers_get_acf($fields['phone'], $user_key);
    if (function_exists('mp_site_normalize_phone')) {
        $phone = mp_site_normalize_phone($raw_phone);
    } else {
        $phone = (string) preg_replace('/\D+/', '', $raw_phone);
    }

    if (function_exists('mp_site_format_phone')) {
        $phone_formatted = mp_site_format_phone($phone);
    } else {
        $phone_formatted = $phone !== '' ? $phone : null;
    }

    $trim_or_null = function ($value) {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }
        $clean = trim((string) $value);
        return $clean !== '' ? $clean : null;
    };

    $url_or_null = function ($value) use ($trim_or_null) {
        $clean = $trim_or_null($value);
        if ($clean === null) {
            return null;
        }
        $url = esc_url_raw($clean);
        return $url !== '' ? $url : null;
    };

    $age_raw    = mp_providers_get_acf($fields['age'], $user_key);
    $height_raw = mp_providers_get_acf($fields['height'], $user_key);

    $payload = array(
        'id'             => (int) $user->ID,
        'slug'           => $slug,
        'name'           => $full_name,
        'title'          => $config['default_title'],
        'location'       => $district_label !== '' ? $district_label : $district_value,
        'phone'          => $phone,
        'phoneFormatted' => $phone_formatted,
        'availability'   => mp_providers_normalize_availability(mp_providers_get_acf($fields['availability'], $user_key)),
        'services'       => array(),
        'priceFrom'      => $price,
        'image'          => $image_url,
        'categories'     => $categories,
        'featured'       => $featured,
        'rank'           => $rank,
        'description'    => trim((string) mp_providers_get_acf($fields['description'], $user_key)),
        'profile'        => array(
            'age'      => is_numeric($age_raw) ? (int) $age_raw : null,
            'country'  => $country_label !== '' ? $country_label : null,
            'schedule' => $schedule,
            'height'   => is_numeric($height_raw) ? (int) $height_raw : null,
            'measures' => $trim_or_null(mp_providers_get_acf($fields['measures'], $user_key)),
            'hair'     => $trim_or_null(mp_providers_get_acf($fields['hair'], $user_key)),
            'breast'   => $trim_or_null(mp_providers_get_acf($fields['breast'], $user_key)),
            'back'     => $trim_or_null(mp_providers_get_acf($fields['back'], $user_key)),
            'extra'    => $trim_or_null(mp_providers_get_acf($fields['extra_attr'], $user_key)),
            'social'   => array(
                'twitter'   => $url_or_null(mp_providers_get_acf($fields['twitter'], $user_key)),
                'instagram' => $url_or_null(mp_providers_get_acf($fields['instagram'], $user_key)),
                'facebook'  => $url_or_null(mp_providers_get_acf($fields['facebook'], $user_key)),
                'youtube'   => $url_or_null(mp_providers_get_acf($fields['youtube'], $user_key)),
            ),
        ),
    );

    if ($lat !== null && $lng !== null) {
        $payload['lat'] = $lat;
        $payload['lng'] = $lng;
    }

    return $payload;
}

/**
 * Lista todos los proveedores válidos con filtros opcionales (location, slug).
 */
function mp_providers_get_all($filters = array()) {
    $users      = mp_providers_get_vendor_users();
    $providers  = array();
    $loc_filter = isset($filters['location']) ? sanitize_title((string) $filters['location']) : '';
    $slug_exact = isset($filters['slug']) ? sanitize_title((string) $filters['slug']) : '';

    foreach ($users as $user) {
        $item = mp_providers_format_provider($user);
        if ($item === null) {
            continue;
        }

        if ($slug_exact !== '' && $item['slug'] !== $slug_exact) {
            continue;
        }

        if ($loc_filter !== '' && sanitize_title($item['location']) !== $loc_filter) {
            continue;
        }

        $providers[] = $item;
    }

    return $providers;
}

/**
 * Construye el payload de media para un proveedor dividido en public y private.
 */
function mp_providers_format_media($user) {
    if (!$user instanceof WP_User) {
        return null;
    }

    $config   = mp_providers_get_config();
    $fields   = $config['field_map'];
    $user_key = 'user_' . $user->ID;
    $slug     = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);

    $gallery = mp_providers_get_acf($fields['gallery'], $user_key);
    $public  = array();

    if (is_array($gallery)) {
        $index = 1;
        foreach ($gallery as $item) {
            if (!is_array($item)) {
                continue;
            }

            $type = isset($item['type']) ? strtolower((string) $item['type']) : 'image';
            if ($type === 'video') {
                $video_src = !empty($item['video']) ? esc_url_raw((string) $item['video']) : null;
                if (!$video_src) {
                    continue;
                }

                $thumb = !empty($item['image'])
                    ? mp_providers_extract_image_url($item['image'], $config['thumb_size'])
                    : null;

                $public[] = array(
                    'src'   => $video_src,
                    'thumb' => $thumb,
                    'type'  => 'video',
                    'title' => $slug . '_' . $index,
                );
            } else {
                $image_field = isset($item['image']) ? $item['image'] : null;
                $full_src    = mp_providers_extract_image_url($image_field, 'full');
                if (!$full_src) {
                    continue;
                }

                $thumb = mp_providers_extract_image_url($image_field, $config['thumb_size']);

                $public[] = array(
                    'src'   => $full_src,
                    'thumb' => $thumb,
                    'type'  => 'image',
                    'title' => $slug . '_' . $index,
                );
            }

            $index++;
        }
    }

    $products_data = mp_providers_get_user_products($slug);

    return array(
        'providerId'   => (int) $user->ID,
        'providerSlug' => $slug,
        'media'        => array(
            'public'  => $public,
            'private' => $products_data['private_media'],
        ),
    );
}

/**
 * Obtiene la media (public/private) de todos los proveedores.
 */
function mp_providers_get_all_media() {
    $users = mp_providers_get_vendor_users();
    $items = array();

    foreach ($users as $user) {
        $media = mp_providers_format_media($user);
        if ($media !== null) {
            $items[] = $media;
        }
    }

    return $items;
}
