<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Allows SVG uploads in admin exclusively for administrators
 * (without enabling global ALLOW_UNFILTERED_UPLOADS).
 */
add_filter('upload_mimes', function ($mimes) {
    if (current_user_can('manage_options')) {
        $mimes['svg'] = 'image/svg+xml';
    }
    return $mimes;
});

add_filter('wp_check_filetype_and_ext', function ($data, $file, $filename, $mimes) {
    if (!current_user_can('manage_options')) {
        return $data;
    }

    $ext = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
    if ($ext === 'svg') {
        $data['ext']  = 'svg';
        $data['type'] = 'image/svg+xml';
    }

    return $data;
}, 10, 4);

/**
 * Injects the ACF Google Maps API key from Site Config options or wp-config.php (never hardcoded).
 */
add_filter('acf/fields/google_map/api', function ($api) {
    $key = function_exists('mp_site_get_google_maps_api_key')
        ? mp_site_get_google_maps_api_key()
        : mp_site_get_config()['google_maps_api_key'];
    if ($key !== '') {
        $api['key'] = $key;
    }
    return $api;
});

/**
 * Restricts WordPress Application Passwords strictly to administrators.
 */
add_filter('wp_is_application_passwords_available_for_user', function ($available, $user) {
    if (!user_can($user, 'manage_options')) {
        return false;
    }
    return $available;
}, 10, 2);

/**
 * Basic core cleanup for headless WordPress installations.
 */
add_action('init', function () {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('admin_print_scripts', 'print_emoji_detection_script');
    remove_action('admin_print_styles', 'print_emoji_styles');
    remove_action('wp_head', 'wp_generator');
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'rsd_link');
});

add_action('after_setup_theme', function () {
    remove_theme_support('widgets-block-editor');
});
