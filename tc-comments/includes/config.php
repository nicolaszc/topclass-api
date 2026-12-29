<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns decoupled configuration for the Provider Comments module.
 */
function mp_comments_get_config() {
    if (function_exists('mp_site_get_api_namespace')) {
        $api_namespace = mp_site_get_api_namespace();
    } else {
        $api_namespace = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    }

    $provider_role = defined('MP_PROVIDER_ROLE')
        ? (string) MP_PROVIDER_ROLE
        : 'wc_product_vendors_admin_vendor';

    return array(
        'api_namespace'     => $api_namespace !== '' ? $api_namespace : 'mp/v1',
        'provider_role'     => $provider_role,
        'comment_type'      => 'provider_comment',
        'max_depth'         => 4,
        'rate_limit_max'    => 5,
        'rate_limit_window' => 600,
    );
}
