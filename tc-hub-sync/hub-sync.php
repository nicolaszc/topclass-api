<?php
/**
 * Plugin Name: Hub & Cross-Site Sync
 * Description: Synchronizes newly registered customers across sibling marketplace sites and BuddyPress, and syncs active vendors into BuddyPress groups (cron + manual).
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_HUB_SYNC_PATH', plugin_dir_path(__FILE__));

require_once MP_HUB_SYNC_PATH . 'includes/config.php';
require_once MP_HUB_SYNC_PATH . 'includes/receiver-api.php';
require_once MP_HUB_SYNC_PATH . 'includes/dispatcher.php';

if (is_admin()) {
    require_once MP_HUB_SYNC_PATH . 'includes/admin-page.php';
}

register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('mp_hub_sync_cron_vendors');
});
