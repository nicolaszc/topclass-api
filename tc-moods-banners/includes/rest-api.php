<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $config    = mp_moods_banners_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/moods', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_moods_rest_get_all',
        'permission_callback' => '__return_true',
    ));

    register_rest_route($namespace, '/hero-banners', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_banners_rest_get_hero',
        'permission_callback' => '__return_true',
    ));
});

function mp_moods_banners_json_response($data, $status = 200) {
    $response = new WP_REST_Response($data, $status);
    $response->header('Cache-Control', 'public, max-age=60');
    return $response;
}

function mp_moods_rest_get_all() {
    return mp_moods_banners_json_response(mp_moods_get_all());
}

function mp_banners_rest_get_hero() {
    return mp_moods_banners_json_response(mp_banners_get_hero_payload());
}
