<?php
/**
 * Plugin Name: Vendor Billing
 * Description: Monthly vendor fee billing, additional charges/installments, deferral with late fee, Mercado Pago checkout/webhook, and automated payment reminders.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_BILLING_PATH', plugin_dir_path(__FILE__));
define('MP_BILLING_URL', plugin_dir_url(__FILE__));
define('MP_BILLING_VERSION', '1.0.0');
define('MP_BILLING_DB_VERSION', '1.0.0');
define('MP_BILLING_CAP', 'mp_manage_billing');
define('MP_BILLING_OPTION_KEY', 'mp_billing_settings');
define('MP_BILLING_CRON_HOOK', 'mp_billing_daily_check');

require_once MP_BILLING_PATH . 'includes/capabilities.php';
require_once MP_BILLING_PATH . 'includes/config.php';
require_once MP_BILLING_PATH . 'includes/db.php';
require_once MP_BILLING_PATH . 'includes/cycles.php';
require_once MP_BILLING_PATH . 'includes/mercadopago.php';
require_once MP_BILLING_PATH . 'includes/cron.php';

if (is_admin()) {
    require_once MP_BILLING_PATH . 'includes/admin-page.php';
    require_once MP_BILLING_PATH . 'includes/vendor-profile.php';
}

/**
 * Plugin activation routine: grants capability, creates tables, and schedules daily cron.
 */
function mp_billing_activate() {
    mp_billing_ensure_capabilities(true);
    mp_billing_upgrade_db();
    mp_billing_schedule_cron();
}
register_activation_hook(__FILE__, 'mp_billing_activate');

/**
 * Plugin deactivation routine: unschedules daily cron cleanly.
 */
function mp_billing_deactivate() {
    $timestamp = wp_next_scheduled(MP_BILLING_CRON_HOOK);
    if ($timestamp) {
        wp_unschedule_event($timestamp, MP_BILLING_CRON_HOOK);
    }
}
register_deactivation_hook(__FILE__, 'mp_billing_deactivate');
