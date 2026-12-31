<?php

if (!defined('ABSPATH')) {
    exit;
}

define('MP_HUB_SYNC_OPTION', 'mp_hub_sync_settings');
define('MP_HUB_SYNC_LOGS_OPTION', 'mp_hub_sync_logs');
define('MP_HUB_SYNC_CRON_HOOK', 'mp_hub_sync_cron_vendors');

/**
 * Returns default Hub Sync settings.
 *
 * @return array<string, mixed>
 */
function mp_hub_sync_get_defaults() {
    return array(
        'enabled'               => false,
        'dry_run'               => true,
        'sibling_site_url'      => defined('MP_HUB_SIBLING_URL') ? rtrim((string) MP_HUB_SIBLING_URL, '/') : '',
        'buddypress_url'        => defined('MP_HUB_BP_URL') ? rtrim((string) MP_HUB_BP_URL, '/') : '',
        'bp_vendor_group_id'    => defined('MP_HUB_BP_GROUP_ID') ? absint(MP_HUB_BP_GROUP_ID) : 0,
        'bp_vendor_group_slug'  => defined('MP_HUB_BP_GROUP_SLUG') ? sanitize_title((string) MP_HUB_BP_GROUP_SLUG) : '',
        'bp_customer_group_id'  => 0,
        'shared_secret'         => '',
        'cron_enabled'          => false,
        'cron_recurrence'       => 'twicedaily',
    );
}

/**
 * Reads saved Hub Sync settings merged over defaults (and wp-config constants).
 *
 * @return array<string, mixed>
 */
function mp_hub_sync_get_settings() {
    $defaults = mp_hub_sync_get_defaults();
    $saved    = get_option(MP_HUB_SYNC_OPTION, array());
    if (!is_array($saved)) {
        $saved = array();
    }

    $merged = array_merge($defaults, $saved);

    if (defined('MP_HUB_SYNC_SECRET') && trim((string) MP_HUB_SYNC_SECRET) !== '' && empty($merged['shared_secret'])) {
        $merged['shared_secret'] = trim((string) MP_HUB_SYNC_SECRET);
    }

    return $merged;
}

/**
 * Resolves the active shared secret (wp-config constant takes precedence).
 */
function mp_hub_sync_get_secret() {
    if (defined('MP_HUB_SYNC_SECRET') && trim((string) MP_HUB_SYNC_SECRET) !== '') {
        return trim((string) MP_HUB_SYNC_SECRET);
    }
    $settings = mp_hub_sync_get_settings();
    return trim((string) ($settings['shared_secret'] ?? ''));
}

/**
 * Sanitizes Hub Sync settings saved from WP Admin.
 *
 * @param array<string, mixed> $raw Raw POST array.
 * @return array<string, mixed>
 */
function mp_hub_sync_sanitize_settings($raw) {
    $allowed_recurrences = array('hourly', 'twicedaily', 'daily');
    $rec                 = isset($raw['cron_recurrence']) ? sanitize_key((string) $raw['cron_recurrence']) : 'twicedaily';
    if (!in_array($rec, $allowed_recurrences, true)) {
        $rec = 'twicedaily';
    }

    return array(
        'enabled'               => !empty($raw['enabled']),
        'dry_run'               => !empty($raw['dry_run']),
        'sibling_site_url'      => isset($raw['sibling_site_url']) ? rtrim(esc_url_raw(trim((string) wp_unslash($raw['sibling_site_url']))), '/') : '',
        'buddypress_url'        => isset($raw['buddypress_url']) ? rtrim(esc_url_raw(trim((string) wp_unslash($raw['buddypress_url']))), '/') : '',
        'bp_vendor_group_id'    => isset($raw['bp_vendor_group_id']) ? absint($raw['bp_vendor_group_id']) : 0,
        'bp_vendor_group_slug'  => isset($raw['bp_vendor_group_slug']) ? sanitize_title(trim((string) wp_unslash($raw['bp_vendor_group_slug']))) : '',
        'bp_customer_group_id'  => isset($raw['bp_customer_group_id']) ? absint($raw['bp_customer_group_id']) : 0,
        'shared_secret'         => isset($raw['shared_secret']) ? trim(sanitize_text_field((string) wp_unslash($raw['shared_secret']))) : '',
        'cron_enabled'          => !empty($raw['cron_enabled']),
        'cron_recurrence'       => $rec,
    );
}
