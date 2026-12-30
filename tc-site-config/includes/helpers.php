<?php

if (!defined('ABSPATH')) {
    exit;
}

function mp_site_get_brand_name() {
    $config = mp_site_get_config();
    return $config['brand_name'];
}

function mp_site_get_brand_slug() {
    $config = mp_site_get_config();
    return $config['site_slug'];
}

function mp_site_get_site_label() {
    $config = mp_site_get_config();
    return $config['site_label'];
}

function mp_site_get_s3_env_prefix() {
    $config = mp_site_get_config();
    return $config['s3_env_prefix'];
}

function mp_site_get_api_namespace() {
    $config = mp_site_get_config();
    return $config['api_namespace'];
}

/**
 * Normalizes a phone number keeping digits only.
 */
function mp_site_normalize_phone($phone) {
    $digits = preg_replace('/\D+/', '', (string) $phone);
    return is_string($digits) ? $digits : '';
}

/**
 * Formats a normalized phone number for display: +(CC) P [AA] XXXX XXXX.
 * Omits area code for Chile (56). Returns raw digits if shorter than 10 characters.
 */
function mp_site_format_phone($phone) {
    $digits = mp_site_normalize_phone($phone);
    $len    = strlen($digits);

    if ($len === 0) {
        return null;
    }

    if ($len < 10) {
        return $digits;
    }

    $local_raw    = substr($digits, -8);
    $local_parts  = str_split($local_raw, 4);
    $local        = implode(' ', $local_parts);
    $country_code = substr($digits, 0, 2);
    $mobile_pref  = substr($digits, 2, 1);

    $prefix_len = $len - 8;
    if ($country_code !== '56' && $prefix_len > 3) {
        $area_code = substr($digits, 3, $prefix_len - 3);
        return sprintf('+(%s) %s %s %s', $country_code, $mobile_pref, $area_code, $local);
    }

    return sprintf('+(%s) %s %s', $country_code, $mobile_pref, $local);
}

/**
 * Converts an ACF image/file field value (URL string, array, or attachment ID) to a clean URL or null.
 */
function mp_site_resolve_acf_asset_url($value) {
    if (empty($value)) {
        return null;
    }

    if (is_string($value)) {
        $url = esc_url_raw(trim($value));
        return $url !== '' ? $url : null;
    }

    if (is_array($value) && !empty($value['url'])) {
        $url = esc_url_raw(trim((string) $value['url']));
        return $url !== '' ? $url : null;
    }

    if (is_numeric($value) && function_exists('wp_get_attachment_url')) {
        $url = wp_get_attachment_url((int) $value);
        return $url ? esc_url_raw($url) : null;
    }

    return null;
}

/**
 * Normalizes optional strings, returning null when empty.
 */
function mp_site_nullable_string($value) {
    if ($value === null || is_array($value) || is_object($value)) {
        return null;
    }

    $trimmed = trim((string) $value);
    return $trimmed !== '' ? $trimmed : null;
}

/**
 * Returns a custom avatar from ACF (custom_avatar, falling back to legacy avatar_personalizado).
 * Preserves the original WordPress avatar URL if none is set.
 */
function mp_site_custom_avatar_from_acf($url, $id_or_email, $args) {
    if (!function_exists('get_field')) {
        return $url;
    }

    $user = false;
    if (is_numeric($id_or_email)) {
        $user = get_user_by('id', (int) $id_or_email);
    } elseif (is_object($id_or_email) && !empty($id_or_email->user_id)) {
        $user = get_user_by('id', (int) $id_or_email->user_id);
    } elseif (is_string($id_or_email)) {
        $user = get_user_by('email', $id_or_email);
    }

    if ($user) {
        $custom_avatar_id = get_field('custom_avatar', 'user_' . $user->ID);
        if (!$custom_avatar_id) {
            $custom_avatar_id = get_field('avatar_personalizado', 'user_' . $user->ID);
        }
        if ($custom_avatar_id) {
            $size       = isset($args['size']) ? $args['size'] : 96;
            $custom_url = wp_get_attachment_image_url($custom_avatar_id, $size);
            if ($custom_url) {
                return $custom_url;
            }
        }
    }

    return $url;
}
add_filter('get_avatar_url', 'mp_site_custom_avatar_from_acf', 10, 3);

/**
 * Sends CORS headers on REST responses belonging to this plugin's namespace.
 */
function mp_site_send_cors_headers($served, $result, $request, $server) {
    $namespace = mp_site_get_api_namespace();
    $route     = method_exists($request, 'get_route') ? (string) $request->get_route() : '';

    if (strpos($route, '/' . $namespace . '/') !== 0 && $route !== '/' . $namespace) {
        return $served;
    }

    $config  = mp_site_get_config();
    $allowed = trim($config['allowed_cors_origins']);
    $origin  = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';

    if ($allowed === '*') {
        header('Access-Control-Allow-Origin: *');
    } elseif ($origin !== '') {
        $origins = array_map('trim', explode(',', $allowed));
        if (in_array($origin, $origins, true)) {
            header('Access-Control-Allow-Origin: ' . esc_url_raw($origin));
            header('Vary: Origin');
        }
    }

    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Media-Preview-Token');

    return $served;
}
add_filter('rest_pre_serve_request', 'mp_site_send_cors_headers', 10, 4);
