<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns X (Twitter) OAuth 2.0 & legacy OAuth 1.0a credentials strictly from wp-config.php.
 */
function mp_campaigns_get_x_config() {
    return array(
        // OAuth 2.0 User Context (PKCE — required for X apps created after Dec 1, 2026)
        'client_id'            => defined('MP_X_CLIENT_ID') ? trim((string) MP_X_CLIENT_ID) : '',
        'client_secret'        => defined('MP_X_CLIENT_SECRET') ? trim((string) MP_X_CLIENT_SECRET) : '',
        'oauth2_access_token'  => defined('MP_X_OAUTH2_ACCESS_TOKEN') ? trim((string) MP_X_OAUTH2_ACCESS_TOKEN) : '',
        'oauth2_refresh_token' => defined('MP_X_OAUTH2_REFRESH_TOKEN') ? trim((string) MP_X_OAUTH2_REFRESH_TOKEN) : '',
        // Legacy OAuth 1.0a (backwards compatibility)
        'api_key'              => defined('MP_X_API_KEY') ? trim((string) MP_X_API_KEY) : '',
        'api_secret'           => defined('MP_X_API_SECRET') ? trim((string) MP_X_API_SECRET) : '',
        'access_token'         => defined('MP_X_ACCESS_TOKEN') ? trim((string) MP_X_ACCESS_TOKEN) : '',
        'access_secret'        => defined('MP_X_ACCESS_SECRET') ? trim((string) MP_X_ACCESS_SECRET) : '',
    );
}

/**
 * Returns the exact OAuth 2.0 Callback / Redirect URI to register in X Developer Portal.
 */
function mp_campaigns_get_x_oauth2_redirect_uri() {
    return admin_url('admin-post.php?action=mp_campaigns_x_oauth_callback');
}

/**
 * Returns Telegram broadcast channel credentials strictly from wp-config.php.
 */
function mp_campaigns_get_tg_channel_config() {
    return array(
        'bot_token'  => defined('MP_TG_CHANNEL_BOT_TOKEN') ? trim((string) MP_TG_CHANNEL_BOT_TOKEN) : '',
        'channel_id' => defined('MP_TG_CHANNEL_ID') ? trim((string) MP_TG_CHANNEL_ID) : '',
    );
}

/**
 * Returns the configured frontend base URL.
 */
function mp_campaigns_get_frontend_url() {
    $url = defined('MP_FRONTEND_URL') ? rtrim((string) MP_FRONTEND_URL, '/') : '';
    return $url !== '' ? $url : 'https://dev.topclassclub.com';
}

/**
 * Returns the configured REST API namespace.
 */
function mp_campaigns_get_api_namespace() {
    if (function_exists('mp_site_get_api_namespace')) {
        return mp_site_get_api_namespace();
    }
    $ns = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    return $ns !== '' ? $ns : 'mp/v1';
}

/**
 * Verifies the server-to-server shared secret header (fail closed).
 */
function mp_campaigns_verify_secret_permission($request) {
    $expected = defined('MP_COMMERCE_SECRET') ? trim((string) MP_COMMERCE_SECRET) : '';
    if ($expected === '') {
        return new WP_Error(
            'campaigns_not_configured',
            'Shared secret not configured.',
            array('status' => 503)
        );
    }

    $provided = (string) $request->get_header('X-MP-Commerce-Secret');
    if ($provided === '' || !hash_equals($expected, $provided)) {
        return new WP_Error(
            'forbidden',
            'Invalid API credentials.',
            array('status' => 403)
        );
    }

    return true;
}

/**
 * Returns the configured provider role slug.
 */
function mp_campaigns_get_provider_role() {
    if (defined('MP_PROVIDER_ROLE') && (string) MP_PROVIDER_ROLE !== '') {
        return (string) MP_PROVIDER_ROLE;
    }
    return 'wc_product_vendors_admin_vendor';
}

/**
 * Checks whether a WP_User holds the provider/vendor role.
 */
function mp_campaigns_is_vendor_user($user) {
    if (!$user instanceof WP_User) {
        return false;
    }
    return in_array(mp_campaigns_get_provider_role(), (array) $user->roles, true);
}

/**
 * Fetches ALL vendors (including pending/hidden) ordered deterministically.
 *
 * @return WP_User[]
 */
function mp_campaigns_get_all_vendors() {
    if (function_exists('mp_providers_get_provider_users')) {
        $users = mp_providers_get_provider_users(true);
        if (is_array($users)) {
            return $users;
        }
    }

    $query = new WP_User_Query(array(
        'role'    => mp_campaigns_get_provider_role(),
        'orderby' => 'ID',
        'order'   => 'ASC',
    ));

    $results = $query->get_results();
    return is_array($results) ? $results : array();
}

/**
 * Returns a clean display name for a vendor user or ID.
 */
function mp_campaigns_get_vendor_display_name($user_or_id) {
    $user = $user_or_id instanceof WP_User ? $user_or_id : get_user_by('id', absint($user_or_id));
    if (!$user instanceof WP_User) {
        return '';
    }

    $full = trim($user->first_name . ' ' . $user->last_name);
    return $full !== '' ? $full : trim((string) $user->display_name);
}

/**
 * Returns the vendor's public profile slug.
 */
function mp_campaigns_get_vendor_slug($user_or_id) {
    $user = $user_or_id instanceof WP_User ? $user_or_id : get_user_by('id', absint($user_or_id));
    if (!$user instanceof WP_User) {
        return '';
    }
    return sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);
}

/**
 * Returns the public frontend URL for the main site with optional UTM parameters.
 */
function mp_campaigns_get_site_public_url($utm_campaign = '', $utm_source = 'social') {
    $url = mp_campaigns_get_frontend_url() . '/';
    if ($utm_campaign !== '') {
        $url = add_query_arg(array(
            'utm_source'   => sanitize_key($utm_source),
            'utm_medium'   => 'campaign',
            'utm_campaign' => sanitize_title($utm_campaign),
        ), $url);
    }
    return $url;
}

/**
 * Returns the public frontend URL for a vendor profile with optional UTM parameters.
 */
function mp_campaigns_get_vendor_public_url($user_or_id, $utm_campaign = '', $utm_source = 'social') {
    $slug = mp_campaigns_get_vendor_slug($user_or_id);
    if ($slug === '') {
        return mp_campaigns_get_site_public_url($utm_campaign, $utm_source);
    }

    $url = mp_campaigns_get_frontend_url() . '/modelo/' . rawurlencode($slug);
    if ($utm_campaign !== '') {
        $url = add_query_arg(array(
            'utm_source'   => sanitize_key($utm_source),
            'utm_medium'   => 'campaign',
            'utm_campaign' => sanitize_title($utm_campaign),
        ), $url);
    }
    return $url;
}

/**
 * Formats an integer amount in CLP style.
 */
function mp_campaigns_format_clp($amount) {
    return 'CLP$ ' . number_format((int) round((float) $amount), 0, ',', '.');
}

/**
 * Returns campaign types map.
 */
function mp_campaigns_get_types() {
    return array(
        'broadcast_post'  => 'Publicación en Redes (X / Canal TG)',
        'direct_outreach' => 'Invitación / Onboarding directo (1 a 1)',
        'paid_optin'      => 'Campaña Pagada con Confirmación (Sí/No)',
    );
}

/**
 * Returns supported media modes for campaign/post templates.
 */
function mp_campaigns_get_media_modes() {
    return array(
        'none'         => 'Solo texto',
        'main_photo'   => 'Foto principal (perfil / promo)',
        'gallery'      => 'Galería (hasta 4 fotos tipo carrusel)',
        'video'        => 'Video promo (solo video)',
        'qr_only'      => 'Solo QR del perfil',
        'photo_qr'     => 'Foto principal + QR',
        'gallery_qr'   => 'Galería (hasta 3 fotos) + QR',
        'custom_media' => 'Medios propios (post genérico del sitio)',
    );
}
