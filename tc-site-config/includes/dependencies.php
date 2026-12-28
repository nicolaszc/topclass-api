<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Declarative list of required plugins for full functionality.
 */
function mp_site_required_plugins() {
    return array(
        'advanced-custom-fields-pro/acf.php'                          => 'Advanced Custom Fields PRO',
        'woocommerce/woocommerce.php'                                 => 'WooCommerce',
        'woocommerce-product-vendors/woocommerce-product-vendors.php' => 'WooCommerce Product Vendors',
        'amazon-s3-and-cloudfront/wordpress-s3.php'                   => 'WP Offload Media',
    );
}

/**
 * Non-blocking wp-admin notice when any required plugin is inactive.
 */
add_action('admin_notices', function () {
    if (!current_user_can('activate_plugins')) {
        return;
    }

    if (!function_exists('is_plugin_active')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $missing = array();
    foreach (mp_site_required_plugins() as $plugin_file => $label) {
        if (!is_plugin_active($plugin_file)) {
            $missing[] = $label;
        }
    }

    if (empty($missing)) {
        return;
    }

    echo '<div class="notice notice-warning"><p>';
    echo '<strong>Site Config:</strong> Inactive required plugins: ' . esc_html(implode(', ', $missing)) . '.';
    echo '</p></div>';
});
