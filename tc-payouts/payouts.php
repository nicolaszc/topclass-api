<?php
/**
 * Plugin Name: Vendor Payouts
 * Description: Immutable sales ledger, configurable holding period (float), V°B°/dispute escrow control, encrypted multi-country vendor bank accounts, settlement batches with CSV export, and optional billing netting.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_PAYOUTS_PATH', plugin_dir_path(__FILE__));
define('MP_PAYOUTS_URL', plugin_dir_url(__FILE__));
define('MP_PAYOUTS_VERSION', '1.0.0');
define('MP_PAYOUTS_DB_VERSION', '1.0.0');
define('MP_PAYOUTS_CAP', 'mp_manage_payouts');
define('MP_PAYOUTS_OPTION_KEY', 'mp_payouts_settings');
define('MP_PAYOUTS_CRON_HOOK', 'mp_payouts_daily_sync');

require_once MP_PAYOUTS_PATH . 'includes/capabilities.php';
require_once MP_PAYOUTS_PATH . 'includes/config.php';
require_once MP_PAYOUTS_PATH . 'includes/db.php';
require_once MP_PAYOUTS_PATH . 'includes/bank-account.php';
require_once MP_PAYOUTS_PATH . 'includes/ledger.php';
require_once MP_PAYOUTS_PATH . 'includes/batches.php';
require_once MP_PAYOUTS_PATH . 'includes/cron.php';

if (is_admin()) {
    require_once MP_PAYOUTS_PATH . 'includes/admin-page.php';
    require_once MP_PAYOUTS_PATH . 'includes/vendor-profile.php';
}

/**
 * Plugin activation routine: grants capability, creates tables, and schedules daily sync cron.
 */
function mp_payouts_activate() {
    mp_payouts_ensure_capabilities(true);
    mp_payouts_upgrade_db();
    mp_payouts_schedule_cron();
}
register_activation_hook(__FILE__, 'mp_payouts_activate');

/**
 * Plugin deactivation routine: unschedules daily sync cron cleanly.
 */
function mp_payouts_deactivate() {
    $timestamp = wp_next_scheduled(MP_PAYOUTS_CRON_HOOK);
    if ($timestamp) {
        wp_unschedule_event($timestamp, MP_PAYOUTS_CRON_HOOK);
    }
}
register_deactivation_hook(__FILE__, 'mp_payouts_deactivate');
