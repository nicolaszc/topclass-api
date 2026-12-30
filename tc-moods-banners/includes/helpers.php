<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fetches provider users ordered deterministically by ID ASC.
 */
function mp_moods_get_provider_users() {
    if (function_exists('mp_providers_get_provider_users')) {
        return mp_providers_get_provider_users();
    }

    $config = mp_moods_banners_get_config();
    $query  = new WP_User_Query(array(
        'role'    => $config['provider_role'],
        'orderby' => 'ID',
        'order'   => 'ASC',
    ));

    $results = $query->get_results();
    if (!is_array($results)) {
        return array();
    }

    if (function_exists('mp_site_is_provider_hidden')) {
        $results = array_values(array_filter($results, function ($user) {
            return !mp_site_is_provider_hidden($user);
        }));
    }

    return $results;
}

/**
 * Resolves an image URL from an attachment ID, ACF array, or URL string.
 * Rejects bare numeric strings so invalid values like "315" never leak out.
 */
function mp_moods_resolve_image_url($raw, $size = 'full') {
    if (is_numeric($raw)) {
        $att_id = absint($raw);
        if ($att_id < 1) {
            return '';
        }

        if ($size !== 'full') {
            $sized = wp_get_attachment_image_url($att_id, $size);
            if ($sized) {
                return (string) $sized;
            }
        }

        $full = wp_get_attachment_url($att_id);
        return $full ? (string) $full : '';
    }

    if (is_array($raw)) {
        if ($size !== 'full' && !empty($raw['sizes'][$size]) && is_string($raw['sizes'][$size])) {
            return trim($raw['sizes'][$size]);
        }
        if (!empty($raw['url']) && is_string($raw['url'])) {
            return trim($raw['url']);
        }
        if (!empty($raw['ID']) && is_numeric($raw['ID'])) {
            return mp_moods_resolve_image_url((int) $raw['ID'], $size);
        }
        return '';
    }

    if (is_string($raw)) {
        $trimmed = trim($raw);
        if ($trimmed === '' || is_numeric($trimmed)) {
            return '';
        }
        return $trimmed;
    }

    return '';
}

/**
 * Resolves a video URL from an attachment ID, ACF array, or URL string.
 */
function mp_moods_resolve_video_url($raw) {
    if (is_numeric($raw)) {
        $att_id = absint($raw);
        if ($att_id < 1) {
            return '';
        }
        $url = wp_get_attachment_url($att_id);
        return $url ? (string) $url : '';
    }

    if (is_array($raw)) {
        if (!empty($raw['url']) && is_string($raw['url'])) {
            return trim($raw['url']);
        }
        if (!empty($raw['ID']) && is_numeric($raw['ID'])) {
            return mp_moods_resolve_video_url((int) $raw['ID']);
        }
        return '';
    }

    if (is_string($raw)) {
        $trimmed = trim($raw);
        if ($trimmed === '' || is_numeric($trimmed)) {
            return '';
        }
        return $trimmed;
    }

    return '';
}

/**
 * Reads a provider's basic identity fields without triggering expensive ACF formatting.
 */
function mp_moods_get_provider_meta_summary($user) {
    $config  = mp_moods_banners_get_config();
    $user_id = (int) $user->ID;

    $full_name = trim($user->first_name . ' ' . $user->last_name);
    if ($full_name === '') {
        $full_name = trim((string) $user->display_name);
    }
    $slug = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);

    $meta = get_user_meta($user_id);
    if (!is_array($meta)) {
        $meta = array();
    }

    // Cover image (provider_image -> vendor_image)
    $raw_image = '';
    foreach (array('provider_image', 'vendor_image') as $key) {
        if (isset($meta[$key][0]) && $meta[$key][0] !== '') {
            $raw_image = $meta[$key][0];
            break;
        }
    }
    $cover_url = mp_moods_resolve_image_url($raw_image, $config['thumb_size']);

    // District label
    $location = '';
    if (function_exists('mp_providers_get_field')) {
        $district_field = mp_providers_get_field('district', $user_id);
        if (is_array($district_field)) {
            $location = (string) ($district_field['label'] ?? $district_field['value'] ?? '');
        } elseif (is_string($district_field)) {
            $location = $district_field;
        }
    }
    if ($location === '') {
        foreach (array('provider_district', 'vendor_district') as $key) {
            if (!empty($meta[$key][0]) && is_string($meta[$key][0])) {
                $location = trim($meta[$key][0]);
                break;
            }
        }
    }

    // Availability
    $availability = 'green';
    foreach (array('provider_availability', 'vendor_availability') as $key) {
        if (!empty($meta[$key][0]) && is_string($meta[$key][0])) {
            $candidate = strtolower(trim($meta[$key][0]));
            if (in_array($candidate, array('green', 'orange', 'red'), true)) {
                $availability = $candidate;
                break;
            }
        }
    }

    return array(
        'providerId'   => $user_id,
        'slug'         => $slug,
        'name'         => $full_name !== '' ? $full_name : $slug,
        'image'        => $cover_url !== '' ? $cover_url : null,
        'location'     => $location,
        'availability' => $availability,
        'meta'         => $meta,
    );
}

/**
 * Reads a provider's moods repeater directly from raw user_meta in a single lookup.
 * Checks canonical `provider_moods` first, then falls back to `vendor_moods`.
 *
 * @return array<int, array{type: string, src: string, thumb: string|null, duration: int}>
 */
function mp_moods_get_provider_moods_raw($user_id, $meta = null) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return array();
    }

    $config = mp_moods_banners_get_config();
    $max    = (int) $config['max_mood_items'];

    if (!is_array($meta)) {
        $meta = get_user_meta($user_id);
    }
    if (!is_array($meta) || empty($meta)) {
        return array();
    }

    $prefix = '';
    $count  = 0;
    foreach (array('provider_moods', 'vendor_moods') as $candidate_prefix) {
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
        if (count($items) >= $max) {
            break;
        }

        $type_key  = $prefix . '_' . $i . '_type';
        $image_key = $prefix . '_' . $i . '_image';
        $video_key = $prefix . '_' . $i . '_video';

        $type      = isset($meta[$type_key][0]) ? strtolower(trim((string) $meta[$type_key][0])) : 'image';
        $image_raw = $meta[$image_key][0] ?? '';
        $video_raw = $meta[$video_key][0] ?? '';

        if ($type === 'video') {
            $video_url = mp_moods_resolve_video_url($video_raw);
            if ($video_url === '') {
                continue;
            }
            $thumb_url = mp_moods_resolve_image_url($image_raw, $config['thumb_size']);
            $items[] = array(
                'type'     => 'video',
                'src'      => $video_url,
                'thumb'    => $thumb_url !== '' ? $thumb_url : null,
                'duration' => (int) $config['video_max_duration_sec'],
            );
            continue;
        }

        $image_url = mp_moods_resolve_image_url($image_raw, 'full');
        if ($image_url === '') {
            continue;
        }
        $thumb_url = mp_moods_resolve_image_url($image_raw, $config['thumb_size']);
        $items[] = array(
            'type'     => 'image',
            'src'      => $image_url,
            'thumb'    => $thumb_url !== '' ? $thumb_url : $image_url,
            'duration' => (int) $config['image_duration_sec'],
        );
    }

    return $items;
}

/**
 * Reads up to $limit gallery images as dynamic mood fallback items
 * without writing anything to provider_moods in the database.
 *
 * @return array<int, array{type: string, src: string, thumb: string|null, duration: int}>
 */
function mp_moods_get_gallery_fallback_items($user_id, $meta = null, $limit = 3) {
    $user_id = absint($user_id);
    if ($user_id < 1 || $limit < 1) {
        return array();
    }

    $config = mp_moods_banners_get_config();
    if (!is_array($meta)) {
        $meta = get_user_meta($user_id);
    }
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
        if (count($items) >= $limit) {
            break;
        }

        $type      = isset($meta[$prefix . '_' . $i . '_type'][0]) ? strtolower(trim((string) $meta[$prefix . '_' . $i . '_type'][0])) : 'image';
        $image_raw = $meta[$prefix . '_' . $i . '_image'][0] ?? '';

        if ($type === 'video') {
            continue;
        }

        $image_url = mp_moods_resolve_image_url($image_raw, 'full');
        if ($image_url === '') {
            continue;
        }
        $thumb_url = mp_moods_resolve_image_url($image_raw, $config['thumb_size']);
        $items[] = array(
            'type'     => 'image',
            'src'      => $image_url,
            'thumb'    => $thumb_url !== '' ? $thumb_url : $image_url,
            'duration' => (int) $config['image_duration_sec'],
        );
    }

    return $items;
}

/**
 * Builds the full payload for GET /wp-json/mp/v1/moods.
 * - Providers with explicit moods are always included.
 * - Providers without explicit moods are NOT shown when explicit moods already reach
 *   min_mood_providers (9).
 * - If fewer than 9 providers have explicit moods, fills up to 9 dynamically from
 *   other providers' galleries (max 3 photos each) without saving anything to the DB.
 */
function mp_moods_get_all() {
    $config        = mp_moods_banners_get_config();
    $min_providers = (int) $config['min_mood_providers'];
    $fallback_max  = (int) $config['fallback_gallery_items'];
    $users         = mp_moods_get_provider_users();
    $explicit      = array();
    $candidates    = array();

    foreach ($users as $user) {
        if (!$user instanceof WP_User) {
            continue;
        }

        $summary = mp_moods_get_provider_meta_summary($user);
        $items   = mp_moods_get_provider_moods_raw($summary['providerId'], $summary['meta']);

        if (!empty($items)) {
            $explicit[] = array(
                'providerId'   => $summary['providerId'],
                'slug'         => $summary['slug'],
                'name'         => $summary['name'],
                'image'        => $summary['image'],
                'location'     => $summary['location'],
                'availability' => $summary['availability'],
                'items'        => $items,
            );
        } else {
            $candidates[] = $summary;
        }
    }

    $providers = $explicit;
    if (count($providers) < $min_providers && !empty($candidates)) {
        foreach ($candidates as $summary) {
            if (count($providers) >= $min_providers) {
                break;
            }
            $fallback_items = mp_moods_get_gallery_fallback_items(
                $summary['providerId'],
                $summary['meta'],
                $fallback_max
            );
            if (empty($fallback_items)) {
                continue;
            }
            $providers[] = array(
                'providerId'   => $summary['providerId'],
                'slug'         => $summary['slug'],
                'name'         => $summary['name'],
                'image'        => $summary['image'],
                'location'     => $summary['location'],
                'availability' => $summary['availability'],
                'items'        => $fallback_items,
            );
        }
    }

    return array(
        'maxItemsPerProvider' => (int) $config['max_mood_items'],
        'imageDurationSec'    => (int) $config['image_duration_sec'],
        'videoMaxDurationSec' => (int) $config['video_max_duration_sec'],
        'providers'           => $providers,
    );
}

/**
 * Reads configured maximum number of Hero slides (clamped 1..10, default 5).
 */
function mp_banners_get_max_slides() {
    $config   = mp_moods_banners_get_config();
    $settings = get_option($config['settings_option'], array());
    if (is_array($settings) && isset($settings['max_slides']) && is_numeric($settings['max_slides'])) {
        return max(1, min(10, (int) $settings['max_slides']));
    }
    return (int) $config['max_hero_slides'];
}

/**
 * Reads admin-managed hero banners from wp_options.
 */
function mp_banners_get_admin_banners($only_active = false) {
    $config = mp_moods_banners_get_config();
    $raw    = get_option($config['admin_banners_option'], array());
    if (!is_array($raw)) {
        return array();
    }

    $banners = array();
    foreach ($raw as $idx => $row) {
        if (!is_array($row)) {
            continue;
        }

        $active   = !empty($row['active']);
        $image_id = isset($row['image_id']) ? absint($row['image_id']) : (isset($row['imageId']) ? absint($row['imageId']) : 0);
        $image    = '';

        if ($image_id > 0) {
            $sized = wp_get_attachment_image_url($image_id, $config['banner_size']);
            if ($sized) {
                $image = (string) $sized;
            } else {
                $resolved = wp_get_attachment_url($image_id);
                if ($resolved) {
                    $image = (string) $resolved;
                }
            }
        }
        if ($image === '' && !empty($row['image']) && is_string($row['image'])) {
            $image = trim($row['image']);
        }

        if ($only_active && (!$active || $image === '')) {
            continue;
        }

        $position = isset($row['position']) && is_numeric($row['position'])
            ? max(0, min(10, (int) $row['position']))
            : 0;

        $id = !empty($row['id']) && is_string($row['id'])
            ? sanitize_key($row['id'])
            : 'admin-' . ($idx + 1);

        $banners[] = array(
            'id'       => $id !== '' ? $id : 'admin-' . ($idx + 1),
            'source'   => 'admin',
            'active'   => $active,
            'position' => $position,
            'imageId'  => $image_id,
            'image'    => $image,
            'eyebrow'  => isset($row['eyebrow']) ? sanitize_text_field((string) $row['eyebrow']) : '',
            'title'    => isset($row['title']) ? sanitize_text_field((string) $row['title']) : '',
            'subtitle' => isset($row['subtitle']) ? sanitize_text_field((string) $row['subtitle']) : '',
            'cta'      => isset($row['cta']) ? sanitize_text_field((string) $row['cta']) : '',
            'ctaUrl'   => isset($row['cta_url'])
                ? (string) $row['cta_url']
                : (isset($row['ctaUrl']) ? (string) $row['ctaUrl'] : ''),
        );
    }

    return $banners;
}

/**
 * Reads a provider's hero banner group directly from raw user_meta.
 * Checks canonical `provider_slider_home_*` first, then falls back to `vendor_slider_home_*`.
 *
 * @return array{image: string, description: string}|null
 */
function mp_banners_get_provider_banner_raw($user_id, $meta = null) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return null;
    }

    if (!is_array($meta)) {
        $meta = get_user_meta($user_id);
    }
    if (!is_array($meta) || empty($meta)) {
        return null;
    }

    $image_raw   = '';
    $description = '';

    foreach (array('provider_slider_home_image', 'vendor_slider_home_image') as $img_key) {
        if (isset($meta[$img_key][0]) && $meta[$img_key][0] !== '') {
            $image_raw = $meta[$img_key][0];
            break;
        }
    }

    $config    = mp_moods_banners_get_config();
    $image_url = mp_moods_resolve_image_url($image_raw, $config['banner_size']);
    if ($image_url === '') {
        return null;
    }

    foreach (array('provider_slider_home_description', 'vendor_slider_home_description') as $desc_key) {
        if (isset($meta[$desc_key][0]) && is_string($meta[$desc_key][0]) && trim($meta[$desc_key][0]) !== '') {
            $description = trim(wp_strip_all_tags($meta[$desc_key][0]));
            break;
        }
    }

    return array(
        'image'       => $image_url,
        'description' => $description,
    );
}

/**
 * Builds the full payload for GET /wp-json/mp/v1/hero-banners.
 * Provider banners are eligible only if the provider has BOTH at least 1 valid mood
 * AND a valid hero slider image.
 */
function mp_banners_get_hero_payload() {
    $max_slides    = mp_banners_get_max_slides();
    $admin_banners = mp_banners_get_admin_banners(true);
    $users         = mp_moods_get_provider_users();
    $provider_list = array();

    foreach ($users as $user) {
        if (!$user instanceof WP_User) {
            continue;
        }

        $summary = mp_moods_get_provider_meta_summary($user);
        $moods   = mp_moods_get_provider_moods_raw($summary['providerId'], $summary['meta']);
        if (empty($moods)) {
            continue;
        }

        $banner = mp_banners_get_provider_banner_raw($summary['providerId'], $summary['meta']);
        if ($banner === null) {
            continue;
        }

        $provider_list[] = array(
            'id'           => 'provider-' . $summary['providerId'],
            'source'       => 'provider',
            'providerId'   => $summary['providerId'],
            'providerSlug' => $summary['slug'],
            'image'        => $banner['image'],
            'eyebrow'      => $summary['location'] !== '' ? $summary['location'] : 'Destacada',
            'title'        => $summary['name'],
            'subtitle'     => $banner['description'] !== '' ? $banner['description'] : $summary['location'],
            'cta'          => 'Ver Perfil',
            'ctaUrl'       => '/modelo/' . $summary['slug'],
        );
    }

    return array(
        'maxSlides'       => $max_slides,
        'adminBanners'    => $admin_banners,
        'providerBanners' => $provider_list,
    );
}
