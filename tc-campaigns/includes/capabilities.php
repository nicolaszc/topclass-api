<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MP_CAMPAIGNS_CAPS_VERSION')) {
    define('MP_CAMPAIGNS_CAPS_VERSION', '1.0.0');
}

/**
 * Ensures the campaigns management capability exists on the administrator role.
 * Version-gated so rsync deployments apply capabilities without manual reactivation.
 */
function mp_campaigns_ensure_capabilities($force = false) {
    if (!$force && get_option('mp_campaigns_caps_version') === MP_CAMPAIGNS_CAPS_VERSION) {
        return;
    }

    $admin_role = get_role('administrator');
    if ($admin_role instanceof WP_Role && !$admin_role->has_cap(MP_CAMPAIGNS_CAP)) {
        $admin_role->add_cap(MP_CAMPAIGNS_CAP);
    }

    update_option('mp_campaigns_caps_version', MP_CAMPAIGNS_CAPS_VERSION, false);
}
add_action('admin_init', 'mp_campaigns_ensure_capabilities', 5);

/**
 * Checks whether the current user can manage campaigns, outreach, and promo settings.
 */
function mp_campaigns_current_user_can() {
    return current_user_can(MP_CAMPAIGNS_CAP) || current_user_can('manage_options');
}
