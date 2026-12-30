<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns plugin configuration for headless commerce & service V°B°.
 */
function mp_commerce_get_config() {
    if (function_exists('mp_site_get_api_namespace')) {
        $api_namespace = mp_site_get_api_namespace();
    } else {
        $api_namespace = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    }

    $shared_secret = defined('MP_COMMERCE_SECRET') ? trim((string) MP_COMMERCE_SECRET) : '';
    $frontend_url  = defined('MP_FRONTEND_URL') ? rtrim((string) MP_FRONTEND_URL, '/') : 'https://dev.topclassclub.com';
    $vb_gate_hours = defined('MP_VB_GATE_HOURS') ? max(1, absint(MP_VB_GATE_HOURS)) : 48;

    $admin_alert_email = defined('MP_ADMIN_ALERT_EMAIL')
        ? sanitize_email((string) MP_ADMIN_ALERT_EMAIL)
        : sanitize_email((string) get_option('admin_email'));

    if (defined('MP_PROVIDER_TAXONOMY')) {
        $provider_taxonomy = (string) MP_PROVIDER_TAXONOMY;
    } elseif (defined('MP_VENDOR_TAXONOMY')) {
        $provider_taxonomy = (string) MP_VENDOR_TAXONOMY;
    } else {
        $provider_taxonomy = 'wcpv_product_vendors';
    }

    return array(
        'api_namespace'          => $api_namespace !== '' ? $api_namespace : 'mp/v1',
        'shared_secret'          => $shared_secret,
        'frontend_url'           => $frontend_url !== '' ? $frontend_url : 'https://dev.topclassclub.com',
        'vb_gate_hours'          => $vb_gate_hours,
        'evidence_max_bytes'     => 10 * 1024 * 1024, // 10 MB
        'evidence_allowed_mimes' => array(
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'mp3'  => 'audio/mpeg',
            'm4a'  => 'audio/mp4',
            'ogg'  => 'audio/ogg',
            'wav'  => 'audio/wav',
            'webm' => 'audio/webm',
            'pdf'  => 'application/pdf',
        ),
        'admin_alert_email'      => $admin_alert_email,
        'provider_taxonomy'      => $provider_taxonomy,
    );
}

/**
 * Verifies the server-to-server shared secret header (fail closed).
 *
 * @param WP_REST_Request $request Incoming REST request.
 * @return true|WP_Error
 */
function mp_commerce_verify_secret_permission($request) {
    $config   = mp_commerce_get_config();
    $expected = $config['shared_secret'];

    if ($expected === '') {
        return new WP_Error(
            'commerce_not_configured',
            'Commerce secret not configured.',
            array('status' => 503)
        );
    }

    $provided = (string) $request->get_header('X-MP-Commerce-Secret');
    if ($provided === '' || !hash_equals($expected, $provided)) {
        return new WP_Error(
            'forbidden',
            'Invalid commerce credentials.',
            array('status' => 403)
        );
    }

    return true;
}

/**
 * Formats an integer amount in CLP style for HTML emails / admin UI.
 */
function mp_commerce_format_clp($amount) {
    return 'CLP$ ' . number_format((int) round((float) $amount), 0, ',', '.');
}

/**
 * Returns the provider display name for a given WP user ID.
 */
function mp_commerce_get_provider_name($provider_id) {
    $provider_id = absint($provider_id);
    if ($provider_id < 1) {
        return '';
    }

    $user = get_user_by('id', $provider_id);
    if (!$user instanceof WP_User) {
        return '';
    }

    $full_name = trim($user->first_name . ' ' . $user->last_name);
    if ($full_name !== '') {
        return $full_name;
    }

    return trim((string) $user->display_name);
}

/**
 * Returns a sanitized frontend origin URL or the configured default.
 */
function mp_commerce_resolve_origin_url($candidate = '') {
    $config = mp_commerce_get_config();
    $raw    = trim((string) $candidate);

    if ($raw !== '' && filter_var($raw, FILTER_VALIDATE_URL)) {
        $scheme = strtolower((string) wp_parse_url($raw, PHP_URL_SCHEME));
        $host   = (string) wp_parse_url($raw, PHP_URL_HOST);
        $port   = wp_parse_url($raw, PHP_URL_PORT);

        if (in_array($scheme, array('http', 'https'), true) && $host !== '') {
            $origin = $scheme . '://' . $host . ($port ? ':' . (int) $port : '');
            return rtrim($origin, '/');
        }
    }

    return $config['frontend_url'];
}
