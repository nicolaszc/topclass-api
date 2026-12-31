<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MP_MESSAGING_CAPS_VERSION')) {
    define('MP_MESSAGING_CAPS_VERSION', '1.0.0');
}

/**
 * Ensures platform messaging and reserved collaborator capabilities exist on the administrator role.
 * Version-gated so rsync deployments apply capabilities without requiring manual reactivation.
 */
function mp_messaging_ensure_capabilities($force = false) {
    if (!$force && get_option('mp_messaging_caps_version') === MP_MESSAGING_CAPS_VERSION) {
        return;
    }

    $admin_role = get_role('administrator');
    if ($admin_role instanceof WP_Role) {
        $caps = array(
            MP_MESSAGING_CAP,
            'mp_manage_campaigns',
            'mp_view_platform_readonly',
        );
        foreach ($caps as $cap) {
            if (!$admin_role->has_cap($cap)) {
                $admin_role->add_cap($cap);
            }
        }
    }

    update_option('mp_messaging_caps_version', MP_MESSAGING_CAPS_VERSION, false);
}
add_action('admin_init', 'mp_messaging_ensure_capabilities', 5);

/**
 * Checks whether the current user can manage message templates and logs.
 */
function mp_messaging_current_user_can() {
    return current_user_can(MP_MESSAGING_CAP) || current_user_can('manage_options');
}
