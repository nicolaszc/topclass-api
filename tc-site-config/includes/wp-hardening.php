<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Permite subir SVG en el admin únicamente a usuarios administradores
 * (sin habilitar ALLOW_UNFILTERED_UPLOADS de forma global).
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
 * Inyecta la API Key de Google Maps para ACF desde wp-config.php (sin hardcodear en código).
 */
add_filter('acf/fields/google_map/api', function ($api) {
    $config = mp_site_get_config();
    if ($config['google_maps_api_key'] !== '') {
        $api['key'] = $config['google_maps_api_key'];
    }
    return $api;
});

/**
 * Restringe contraseñas de aplicación de WordPress exclusivamente a administradores.
 */
add_filter('wp_is_application_passwords_available_for_user', function ($available, $user) {
    if (!user_can($user, 'manage_options')) {
        return false;
    }
    return $available;
}, 10, 2);

/**
 * Limpieza básica del core para instalaciones headless.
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
