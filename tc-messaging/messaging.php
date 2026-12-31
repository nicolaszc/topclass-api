<?php
/**
 * Plugin Name: Messaging & Templates
 * Description: Centralized message templates (CPT), hierarchical categories, placeholder interpolation, dispatch hooks, and send logs for billing and campaigns.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_MESSAGING_PATH', plugin_dir_path(__FILE__));
define('MP_MESSAGING_URL', plugin_dir_url(__FILE__));
define('MP_MESSAGING_VERSION', '1.0.0');
define('MP_MESSAGING_DB_VERSION', '1.0.0');
define('MP_MESSAGING_CAP', 'mp_manage_messaging');

require_once MP_MESSAGING_PATH . 'includes/capabilities.php';
require_once MP_MESSAGING_PATH . 'includes/db.php';
require_once MP_MESSAGING_PATH . 'includes/cpt.php';
require_once MP_MESSAGING_PATH . 'includes/dispatcher.php';

if (is_admin()) {
    require_once MP_MESSAGING_PATH . 'includes/admin-logs.php';
}

/**
 * Plugin activation routine: grants capabilities, creates tables, registers CPT/taxonomy, and seeds defaults.
 */
function mp_messaging_activate() {
    mp_messaging_ensure_capabilities(true);
    mp_messaging_upgrade_db();
    mp_messaging_register_post_type();
    mp_messaging_register_taxonomy();
    mp_messaging_seed_defaults();
    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'mp_messaging_activate');
