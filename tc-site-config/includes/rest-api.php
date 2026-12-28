<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $namespace = mp_site_get_api_namespace();

    register_rest_route($namespace, '/site-config', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_site_rest_get_config',
        'permission_callback' => '__return_true',
    ));
});

/**
 * Payload base de configuración del sitio (listo para conectar con ACF Options).
 */
function mp_site_rest_get_config() {
    $config   = mp_site_get_config();
    $branding = mp_site_read_acf_branding();

    $payload = array(
        'site'     => array(
            'slug'        => $config['site_slug'],
            'brandName'   => $config['brand_name'],
            'label'       => $config['site_label'],
            'namespace'   => $config['api_namespace'],
            'url'         => home_url('/'),
            'cdnDomain'   => $config['cloudfront_domain'] !== '' ? $config['cloudfront_domain'] : null,
            'analyticsId' => $config['analytics_id'] !== '' ? $config['analytics_id'] : null,
        ),
        'branding' => array(
            'brandText'    => $config['brand_name'],
            'subBrandText' => $config['site_label'],
            'iso'          => $branding['iso'],
            'isoLoading'   => $branding['isoLoading'],
            'sparkle'      => $branding['sparkle'],
            'copyright'    => true,
        ),
        'theme'    => mp_site_read_acf_theme(),
        'contact'  => new stdClass(),
    );

    $response = rest_ensure_response($payload);
    if ($response instanceof WP_REST_Response) {
        $response->header('Cache-Control', 'public, max-age=300');
    }

    return $response;
}
