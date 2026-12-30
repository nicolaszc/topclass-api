<?php
/**
 * Plugin Name: Providers Data
 * Description: Exposes REST endpoints for providers and their public/private media, with a modular base for flat JSON export.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_PROVIDERS_PATH', plugin_dir_path(__FILE__));

require_once MP_PROVIDERS_PATH . 'includes/config.php';
require_once MP_PROVIDERS_PATH . 'includes/helpers.php';
require_once MP_PROVIDERS_PATH . 'includes/queries.php';
require_once MP_PROVIDERS_PATH . 'includes/service-sync.php';
require_once MP_PROVIDERS_PATH . 'includes/categories-admin.php';
require_once MP_PROVIDERS_PATH . 'includes/rest-api.php';
require_once MP_PROVIDERS_PATH . 'includes/exporter.php';
