<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MP_BILLING_CAPS_VERSION')) {
    define('MP_BILLING_CAPS_VERSION', '1.0.0');
}

/**
 * Ensures the billing management capability exists on the administrator role.
 * Version-gated so rsync deployments apply capabilities without manual reactivation.
 */
function mp_billing_ensure_capabilities($force = false) {
    if (!$force && get_option('mp_billing_caps_version') === MP_BILLING_CAPS_VERSION) {
        return;
    }

    $admin_role = get_role('administrator');
    if ($admin_role instanceof WP_Role && !$admin_role->has_cap(MP_BILLING_CAP)) {
        $admin_role->add_cap(MP_BILLING_CAP);
    }

    update_option('mp_billing_caps_version', MP_BILLING_CAPS_VERSION, false);
}
add_action('admin_init', 'mp_billing_ensure_capabilities', 5);

/**
 * Checks whether the current user can manage vendor billing.
 */
function mp_billing_current_user_can() {
    return current_user_can(MP_BILLING_CAP) || current_user_can('manage_options');
}
