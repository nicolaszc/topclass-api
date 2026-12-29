<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $config    = mp_providers_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/providers', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_providers_rest_list',
        'permission_callback' => '__return_true',
    ));

    register_rest_route($namespace, '/providers/(?P<identifier>[a-zA-Z0-9_-]+)', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_providers_rest_single',
        'permission_callback' => '__return_true',
    ));

    register_rest_route($namespace, '/providers-media', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_providers_rest_media_list',
        'permission_callback' => '__return_true',
    ));

    register_rest_route($namespace, '/providers-media/(?P<identifier>[a-zA-Z0-9_-]+)', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_providers_rest_media_single',
        'permission_callback' => '__return_true',
    ));
});

function mp_providers_json_response($data, $status = 200) {
    $response = new WP_REST_Response($data, $status);
    $response->header('Cache-Control', 'public, max-age=60');
    return $response;
}

function mp_providers_rest_list($request) {
    $filters = array(
        'location' => $request->get_param('location'),
        'slug'     => $request->get_param('slug'),
        'view'     => $request->get_param('view'),
    );

    return mp_providers_json_response(mp_providers_get_all($filters));
}

function mp_providers_rest_single($request) {
    $identifier = (string) $request->get_param('identifier');
    $user       = mp_providers_find_user($identifier);

    if (!$user) {
        return new WP_Error('provider_not_found', 'Provider not found.', array('status' => 404));
    }

    $provider = mp_providers_format_provider($user);
    if ($provider === null) {
        return new WP_Error('provider_incomplete', 'Provider is missing required fields.', array('status' => 404));
    }

    return mp_providers_json_response($provider);
}

function mp_providers_rest_media_list() {
    return mp_providers_json_response(mp_providers_get_all_media());
}

function mp_providers_rest_media_single($request) {
    $identifier = (string) $request->get_param('identifier');
    $user       = mp_providers_find_user($identifier);

    if (!$user) {
        return new WP_Error('provider_not_found', 'Provider not found.', array('status' => 404));
    }

    return mp_providers_json_response(mp_providers_format_media($user));
}
