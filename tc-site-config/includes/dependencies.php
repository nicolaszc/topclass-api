<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Declarative list of required third-party plugins for full functionality.
 * Evaluated and surfaced by includes/health-monitor.php.
 */
function mp_site_required_plugins() {
    return array(
        'advanced-custom-fields-pro/acf.php'                          => 'Advanced Custom Fields PRO',
        'woocommerce/woocommerce.php'                                 => 'WooCommerce',
        'woocommerce-product-vendors/woocommerce-product-vendors.php' => 'WooCommerce Product Vendors',
        'amazon-s3-and-cloudfront/wordpress-s3.php'                   => 'WP Offload Media',
    );
}
