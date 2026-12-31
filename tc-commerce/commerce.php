<?php
/**
 * Plugin Name: Commerce & Checkout
 * Description: Headless WooCommerce checkout, Mercado Pago payment confirmation, symmetrical service V°B°/dispute verification with private evidence storage, and admin order controls.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_COMMERCE_PATH', plugin_dir_path(__FILE__));

require_once MP_COMMERCE_PATH . 'includes/config.php';
require_once MP_COMMERCE_PATH . 'includes/checkout-api.php';
require_once MP_COMMERCE_PATH . 'includes/auth-api.php';
require_once MP_COMMERCE_PATH . 'includes/service-confirm.php';
require_once MP_COMMERCE_PATH . 'includes/admin-orders.php';
