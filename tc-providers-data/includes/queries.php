<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fetches provider users ordered deterministically by ID ASC.
 */
function mp_providers_get_provider_users($include_hidden = false) {
    $config = mp_providers_get_config();
    $query  = new WP_User_Query(array(
        'role'    => $config['provider_role'],
        'orderby' => 'ID',
        'order'   => 'ASC',
    ));

    $results = $query->get_results();
    if (!is_array($results)) {
        return array();
    }

    if (!$include_hidden && function_exists('mp_site_is_provider_hidden')) {
        $results = array_values(array_filter($results, function ($user) {
            return !mp_site_is_provider_hidden($user);
        }));
    }

    return $results;
}

/**
 * Finds a provider user by numeric ID or slug (user_login / user_nicename).
 */
function mp_providers_find_user($identifier, $include_hidden = false) {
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

    if (!$include_hidden && function_exists('mp_site_is_provider_hidden') && mp_site_is_provider_hidden($user)) {
        return null;
    }

    return $user;
}

/**
 * Normalizes height into integer centimeters.
 * Values < 3 (e.g. "1.70") are treated as meters and converted to cm (170).
 */
function mp_providers_normalize_height($raw) {
    if (!is_numeric($raw)) {
        return null;
    }

    $value = (float) $raw;
    if ($value <= 0) {
        return null;
    }

    if ($value < 3) {
        return (int) round($value * 100);
    }

    return (int) round($value);
}

/**
 * Builds a normalized provider payload matching the frontend Provider interface.
 * When $summary is true, returns only lightweight card fields (skipping description
 * and full profile ACF reads) for fast Home rendering.
 * Returns null if required fields (name, slug, priceFrom, location) are missing.
 */
function mp_providers_format_provider($user, $summary = false) {
    if (!$user instanceof WP_User) {
        return null;
    }

    $config  = mp_providers_get_config();
    $user_id = (int) $user->ID;

    $full_name = trim($user->first_name . ' ' . $user->last_name);
    if ($full_name === '') {
        $full_name = trim((string) $user->display_name);
    }

    $slug = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);

    $district_field = mp_providers_get_field('district', $user_id);
    $district_value = is_array($district_field) ? (string) ($district_field['value'] ?? '') : '';
    $district_label = is_array($district_field) ? (string) ($district_field['label'] ?? '') : (string) $district_field;

    $price_acf = mp_providers_get_field('price', $user_id);
    $price     = is_numeric($price_acf) ? (int) round((float) $price_acf) : 0;

    $products_data = mp_providers_get_user_products($slug);
    if (!empty($products_data['service']['price'])) {
        $price = (int) $products_data['service']['price'];
    }

    if ($full_name === '' || $slug === '' || $price <= 0 || ($district_value === '' && $district_label === '')) {
        return null;
    }

    $sale_price = function_exists('mp_providers_normalize_sale_price')
        ? mp_providers_normalize_sale_price(mp_providers_get_field('sale_price', $user_id), $price)
        : null;

    $image_field = mp_providers_get_field('image', $user_id, false);
    $image_url   = mp_providers_extract_image_url($image_field, $config['thumb_size']);

    $shows_map = (bool) mp_providers_get_field('shows_map', $user_id);
    $map_field = $shows_map ? mp_providers_get_field('google_map', $user_id) : null;
    $lat       = ($shows_map && is_array($map_field) && isset($map_field['lat']) && is_numeric($map_field['lat'])) ? (float) $map_field['lat'] : null;
    $lng       = ($shows_map && is_array($map_field) && isset($map_field['lng']) && is_numeric($map_field['lng'])) ? (float) $map_field['lng'] : null;

    $rank_raw = mp_providers_get_field('rank', $user_id);
    $rank     = is_numeric($rank_raw) ? max(0, min(3, (int) $rank_raw)) : 0;

    $featured_raw = mp_providers_get_field('featured', $user_id);
    $featured     = $featured_raw !== null ? (bool) $featured_raw : false;

    $online_payment_raw = mp_providers_get_field('online_payment', $user_id);
    $online_payment     = ($online_payment_raw !== null)
        ? (bool) $online_payment_raw
        : ($products_data['service'] !== null);

    $has_offer = function_exists('mp_providers_has_any_offer')
        ? mp_providers_has_any_offer($user_id, $price, $sale_price, $online_payment)
        : ($sale_price !== null);

    $categories = array();
    $saved_cats = get_user_meta($user_id, 'provider_categories', true);
    if (is_array($saved_cats) && !empty($saved_cats)) {
        $allowed_map = function_exists('mp_providers_get_allowed_category_map')
            ? mp_providers_get_allowed_category_map()
            : null;
        foreach ($saved_cats as $cat_slug) {
            if (!is_string($cat_slug)) {
                continue;
            }
            $clean_cat = sanitize_title($cat_slug);
            if ($clean_cat === '') {
                continue;
            }
            if ($allowed_map === null || isset($allowed_map[$clean_cat])) {
                $categories[] = $clean_cat;
            }
        }
    }

    if ($online_payment) {
        $categories[] = $config['service_category_slug'];
    }
    if ($has_offer) {
        $categories[] = 'sale';
    }
    if (!empty($products_data['content'])) {
        $categories[] = 'contenido';
    }
    $categories = array_values(array_unique($categories));

    $raw_phone = (string) mp_providers_get_field('phone', $user_id);
    if (function_exists('mp_site_normalize_phone')) {
        $phone = mp_site_normalize_phone($raw_phone);
    } else {
        $phone = (string) preg_replace('/\D+/', '', $raw_phone);
    }

    $payload = array(
        'id'            => $user_id,
        'slug'          => $slug,
        'name'          => $full_name,
        'title'         => $config['default_title'],
        'location'      => $district_label !== '' ? $district_label : $district_value,
        'phone'         => $phone,
        'availability'  => mp_providers_normalize_availability(mp_providers_get_field('availability', $user_id)),
        'services'      => array(),
        'priceFrom'     => $price,
        'salePrice'     => $sale_price,
        'hasOffer'      => $has_offer,
        'onlinePayment' => $online_payment,
        'image'         => $image_url,
        'categories'    => $categories,
        'featured'        => $featured,
        'relatedPriority' => (get_user_meta($user_id, '_mp_related_priority', true) === '1'),
        'rank'            => $rank,
        'description'     => '',
    );

    if ($lat !== null && $lng !== null) {
        $payload['lat'] = $lat;
        $payload['lng'] = $lng;
    }

    if ($summary) {
        return $payload;
    }

    if (function_exists('mp_site_format_phone')) {
        $phone_formatted = mp_site_format_phone($phone);
    } else {
        $phone_formatted = $phone !== '' ? $phone : null;
    }

    $schedule_full = mp_providers_get_field('schedule', $user_id);
    if ($schedule_full) {
        $schedule = 'Full-time';
    } else {
        $from     = trim((string) mp_providers_get_field('schedule_from', $user_id));
        $to       = trim((string) mp_providers_get_field('schedule_to', $user_id));
        $schedule = ($from !== '' && $to !== '') ? ('de ' . $from . ' a ' . $to) : null;
    }

    $country_field   = mp_providers_get_field('country', $user_id);
    $country_label   = is_array($country_field) ? (string) ($country_field['label'] ?? '') : (string) $country_field;
    $residence_field = mp_providers_get_field('residence', $user_id);
    $residence_label = is_array($residence_field) ? (string) ($residence_field['label'] ?? '') : (string) $residence_field;
    $state_raw       = mp_providers_get_field('state', $user_id);
    $state_label     = is_array($state_raw) ? (string) ($state_raw['label'] ?? $state_raw['value'] ?? '') : (string) $state_raw;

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

    $age_raw    = mp_providers_get_field('age', $user_id);
    $height_raw = mp_providers_get_field('height', $user_id);

    $service_options = function_exists('mp_providers_build_service_options')
        ? mp_providers_build_service_options($user_id, $price, $online_payment, $sale_price)
        : array();

    $payload['phoneFormatted']   = $phone_formatted;
    $payload['serviceProductId'] = !empty($service_options[0]['productId'])
        ? (int) $service_options[0]['productId']
        : (!empty($products_data['service']['productId']) ? (int) $products_data['service']['productId'] : null);
    $payload['serviceOptions']   = $service_options;
    $payload['description']      = mp_providers_sanitize_description(mp_providers_get_field('description', $user_id));
    $payload['profile']        = array(
        'age'       => is_numeric($age_raw) ? (int) $age_raw : null,
        'country'   => $country_label !== '' ? $country_label : null,
        'residence' => $residence_label !== '' ? $residence_label : null,
        'state'     => $trim_or_null($state_label),
        'schedule'  => $schedule,
        'height'    => mp_providers_normalize_height($height_raw),
        'measures'  => $trim_or_null(mp_providers_get_field('measures', $user_id)),
        'hair'      => $trim_or_null(mp_providers_get_field('hair', $user_id)),
        'breast'    => $trim_or_null(mp_providers_get_field('breast', $user_id)),
        'back'      => $trim_or_null(mp_providers_get_field('back', $user_id)),
        'extra'     => $trim_or_null(mp_providers_get_field('extra_attr', $user_id)),
        'social'    => array(
            'twitter'   => $url_or_null(mp_providers_get_field('twitter', $user_id)),
            'instagram' => $url_or_null(mp_providers_get_field('instagram', $user_id)),
            'facebook'  => $url_or_null(mp_providers_get_field('facebook', $user_id)),
            'youtube'   => $url_or_null(mp_providers_get_field('youtube', $user_id)),
        ),
    );

    $seo_title = trim((string) get_user_meta($user_id, '_mp_seo_title', true));
    $seo_desc  = trim((string) get_user_meta($user_id, '_mp_seo_description', true));
    $payload['seoTitle']       = $seo_title !== '' ? $seo_title : null;
    $payload['seoDescription'] = $seo_desc !== '' ? $seo_desc : null;

    return $payload;
}

/**
 * Lists all valid providers with optional filters (location, slug, view).
 */
function mp_providers_get_all($filters = array()) {
    $users      = mp_providers_get_provider_users();
    $providers  = array();
    $loc_filter = isset($filters['location']) ? sanitize_title((string) $filters['location']) : '';
    $slug_exact = isset($filters['slug']) ? sanitize_title((string) $filters['slug']) : '';
    $view       = isset($filters['view']) ? strtolower(trim((string) $filters['view'])) : 'full';
    $summary    = ($view === 'card' || $view === 'summary');

    foreach ($users as $user) {
        $item = mp_providers_format_provider($user, $summary);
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
 * Builds a provider media payload split into public and private arrays.
 */
function mp_providers_format_media($user) {
    if (!$user instanceof WP_User) {
        return null;
    }

    $config  = mp_providers_get_config();
    $user_id = (int) $user->ID;
    $slug    = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);

    $gallery = mp_providers_get_gallery_raw($user_id);
    $public  = array();

    if (!empty($gallery)) {
        $index = 1;
        foreach ($gallery as $item) {
            $type = isset($item['type']) ? strtolower((string) $item['type']) : 'image';
            if ($type === 'video') {
                $video_src = !empty($item['video_url']) ? esc_url_raw((string) $item['video_url']) : null;
                if (!$video_src) {
                    continue;
                }

                $thumb = !empty($item['image_id'])
                    ? mp_providers_extract_image_url($item['image_id'], $config['thumb_size'])
                    : null;

                $public[] = array(
                    'src'   => $video_src,
                    'thumb' => $thumb,
                    'type'  => 'video',
                    'title' => $slug . '_' . $index,
                );
            } else {
                $image_id = !empty($item['image_id']) ? (int) $item['image_id'] : 0;
                $full_src = $image_id > 0 ? mp_providers_extract_image_url($image_id, 'full') : null;
                if (!$full_src) {
                    continue;
                }

                $thumb = mp_providers_extract_image_url($image_id, $config['thumb_size']);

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
 * Fetches media (public/private) for all providers.
 */
function mp_providers_get_all_media() {
    $users = mp_providers_get_provider_users();
    $items = array();

    foreach ($users as $user) {
        $media = mp_providers_format_media($user);
        if ($media !== null) {
            $items[] = $media;
        }
    }

    return $items;
}
