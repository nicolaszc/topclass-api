<?php
/**
 * Plugin Name: Moods & Hero Banners
 * Description: Optional provider moods (stories) and dynamic home hero banners (admin + random providers) for headless frontends.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_MOODS_BANNERS_PATH', plugin_dir_path(__FILE__));
define('MP_MOODS_BANNERS_URL', plugin_dir_url(__FILE__));
define('MP_MOODS_BANNERS_VERSION', '1.0.0');

require_once MP_MOODS_BANNERS_PATH . 'includes/config.php';
require_once MP_MOODS_BANNERS_PATH . 'includes/helpers.php';
require_once MP_MOODS_BANNERS_PATH . 'includes/admin-banners.php';
require_once MP_MOODS_BANNERS_PATH . 'includes/rest-api.php';
