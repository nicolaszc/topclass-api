<?php
/**
 * Plugin Name: Providers Data
 * Description: Expone endpoints REST de proveedores y su media (pública y privada) con base modular para exportación a JSON plano.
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
require_once MP_PROVIDERS_PATH . 'includes/rest-api.php';
require_once MP_PROVIDERS_PATH . 'includes/exporter.php';
