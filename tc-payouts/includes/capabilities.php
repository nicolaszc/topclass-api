<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MP_PAYOUTS_CAPS_VERSION')) {
    define('MP_PAYOUTS_CAPS_VERSION', '1.0.0');
}

/**
 * Ensures the payouts management capability exists on the administrator role.
 * Version-gated so rsync deployments apply capabilities without requiring manual reactivation.
 */
function mp_payouts_ensure_capabilities($force = false) {
    if (!$force && get_option('mp_payouts_caps_version') === MP_PAYOUTS_CAPS_VERSION) {
        return;
    }

    $admin_role = get_role('administrator');
    if ($admin_role instanceof WP_Role && !$admin_role->has_cap(MP_PAYOUTS_CAP)) {
        $admin_role->add_cap(MP_PAYOUTS_CAP);
    }

    update_option('mp_payouts_caps_version', MP_PAYOUTS_CAPS_VERSION, false);
}
add_action('admin_init', 'mp_payouts_ensure_capabilities', 5);

/**
 * Checks whether the current user can manage vendor payouts and ledger entries.
 */
function mp_payouts_current_user_can() {
    return current_user_can(MP_PAYOUTS_CAP) || current_user_can('manage_options');
}
