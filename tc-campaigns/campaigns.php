<?php
/**
 * Plugin Name: Campaigns & Outreach
 * Description: Campaign engine with vendor onboarding visibility flags, paid opt-in confirmations linked to billing, automated X (Twitter) & Telegram channel posting with rotation/cycles/QR, 1-to-1 outreach queue, and REST endpoints for onboarding landings.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_CAMPAIGNS_PATH', plugin_dir_path(__FILE__));
define('MP_CAMPAIGNS_URL', plugin_dir_url(__FILE__));
define('MP_CAMPAIGNS_VERSION', '1.0.0');
define('MP_CAMPAIGNS_DB_VERSION', '1.0.0');
define('MP_CAMPAIGNS_CAP', 'mp_manage_campaigns');
define('MP_CAMPAIGNS_CRON_HOOK', 'mp_campaigns_tick');

require_once MP_CAMPAIGNS_PATH . 'includes/capabilities.php';
require_once MP_CAMPAIGNS_PATH . 'includes/config.php';
require_once MP_CAMPAIGNS_PATH . 'includes/db.php';
require_once MP_CAMPAIGNS_PATH . 'includes/vendor-meta.php';
require_once MP_CAMPAIGNS_PATH . 'includes/qr-generator.php';
require_once MP_CAMPAIGNS_PATH . 'includes/x-client.php';
require_once MP_CAMPAIGNS_PATH . 'includes/telegram-client.php';
require_once MP_CAMPAIGNS_PATH . 'includes/template-meta.php';
require_once MP_CAMPAIGNS_PATH . 'includes/landing-config.php';
require_once MP_CAMPAIGNS_PATH . 'includes/runner.php';
require_once MP_CAMPAIGNS_PATH . 'includes/rest-api.php';

if (is_admin()) {
    require_once MP_CAMPAIGNS_PATH . 'includes/admin-page.php';
    require_once MP_CAMPAIGNS_PATH . 'includes/vendor-profile.php';
}

/**
 * Plugin activation routine: grants capability, creates tables, and schedules 15-min cron.
 */
function mp_campaigns_activate() {
    mp_campaigns_ensure_capabilities(true);
    mp_campaigns_upgrade_db();
    mp_campaigns_schedule_cron();
}
register_activation_hook(__FILE__, 'mp_campaigns_activate');

/**
 * Plugin deactivation routine: unschedules cron cleanly.
 */
function mp_campaigns_deactivate() {
    $timestamp = wp_next_scheduled(MP_CAMPAIGNS_CRON_HOOK);
    if ($timestamp) {
        wp_unschedule_event($timestamp, MP_CAMPAIGNS_CRON_HOOK);
    }
}
register_deactivation_hook(__FILE__, 'mp_campaigns_deactivate');
