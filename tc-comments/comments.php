<?php
/**
 * Plugin Name: Provider Comments
 * Description: Modular provider comments system with 4-level nested replies, REST endpoints, and provider/admin moderation in WP Admin.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_COMMENTS_PATH', plugin_dir_path(__FILE__));

require_once MP_COMMENTS_PATH . 'includes/config.php';
require_once MP_COMMENTS_PATH . 'includes/helpers.php';
require_once MP_COMMENTS_PATH . 'includes/rest-api.php';
require_once MP_COMMENTS_PATH . 'includes/admin-moderation.php';
