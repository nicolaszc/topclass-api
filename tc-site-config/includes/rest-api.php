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
 * Counts published content-only products (excluding auto-synced managed service products).
 */
function mp_site_count_published_content_products() {
    global $wpdb;
    if (!$wpdb) {
        return 0;
    }

    $sql = "
        SELECT COUNT(DISTINCT p.ID)
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} pm
            ON pm.post_id = p.ID
           AND pm.meta_key = '_mp_managed_service_product'
        WHERE p.post_type = 'product'
          AND p.post_status = 'publish'
          AND pm.meta_id IS NULL
    ";

    return (int) $wpdb->get_var($sql);
}

/**
 * Returns the unified site configuration payload from wp-config constants and native admin options.
 */
function mp_site_rest_get_config() {
    $config  = mp_site_get_config();
    $options = mp_site_get_saved_options();

    $brand_text = $options['branding']['brandText'] !== ''
        ? $options['branding']['brandText']
        : $config['brand_name'];
    $sub_brand_text = $options['branding']['subBrandText'] !== ''
        ? $options['branding']['subBrandText']
        : $config['site_label'];

    $payload = array(
        'site'       => array(
            'slug'        => $config['site_slug'],
            'brandName'   => $config['brand_name'],
            'label'       => $config['site_label'],
            'namespace'   => $config['api_namespace'],
            'url'         => home_url('/'),
            'cdnDomain'   => $config['cloudfront_domain'] !== '' ? $config['cloudfront_domain'] : null,
            'analyticsId' => $options['integrations']['gtagId'] !== '' ? $options['integrations']['gtagId'] : null,
        ),
        'branding'   => array(
            'brandText'    => $brand_text,
            'subBrandText' => $sub_brand_text,
            'iso'          => $options['branding']['iso'],
            'copyright'    => (bool) $options['branding']['copyright'],
        ),
        'typography' => $options['typography'],
        'animations' => $options['animations'],
        'theme'      => $options['theme'],
        'contact'      => array(
            'formId' => $options['contact']['formId'],
        ),
        'categories'   => $options['categories'],
        'customCss'    => $options['customCss'],
        'customJs'     => $options['customJs'],
        'integrations' => array(
            'gtagId'           => $options['integrations']['gtagId'],
            'metaPixelId'      => $options['integrations']['metaPixelId'],
            'googleMapsApiKey' => mp_site_get_google_maps_api_key(),
        ),
        'visibility'   => array(
            'hiddenSlugs' => $options['visibility']['hiddenSlugs'],
        ),
        'seo'          => $options['seo'],
        'layout'       => array(
            'homeTabsMinContent' => (int) $options['layout']['homeTabsMinContent'],
        ),
        'stats'        => array(
            'contentCount' => mp_site_count_published_content_products(),
        ),
        'failover'     => array(
            'readMode'        => (string) $options['failover']['readMode'],
            'snapshotBaseUrl' => (string) $options['failover']['snapshotBaseUrl'],
        ),
    );

    $response = rest_ensure_response($payload);
    if ($response instanceof WP_REST_Response) {
        $response->header('Cache-Control', 'public, max-age=300');
    }

    return $response;
}
