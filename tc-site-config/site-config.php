<?php
/**
 * Plugin Name: Site Config
 * Description: Core site configuration, shared helpers, CORS headers, and dependency checks for headless installations.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_SITE_CONFIG_PATH', plugin_dir_path(__FILE__));
define('MP_SITE_CONFIG_URL', plugin_dir_url(__FILE__));

require_once MP_SITE_CONFIG_PATH . 'includes/config.php';
require_once MP_SITE_CONFIG_PATH . 'includes/helpers.php';
require_once MP_SITE_CONFIG_PATH . 'includes/site-options.php';
require_once MP_SITE_CONFIG_PATH . 'includes/admin-skin.php';
require_once MP_SITE_CONFIG_PATH . 'includes/backlog.php';
require_once MP_SITE_CONFIG_PATH . 'includes/smtp-mailer.php';
require_once MP_SITE_CONFIG_PATH . 'includes/alerts-reminders.php';
require_once MP_SITE_CONFIG_PATH . 'includes/wp-hardening.php';
require_once MP_SITE_CONFIG_PATH . 'includes/rest-api.php';
require_once MP_SITE_CONFIG_PATH . 'includes/dependencies.php';

if (is_admin()) {
    require_once MP_SITE_CONFIG_PATH . 'includes/health-monitor.php';
    require_once MP_SITE_CONFIG_PATH . 'includes/admin-config.php';
}
