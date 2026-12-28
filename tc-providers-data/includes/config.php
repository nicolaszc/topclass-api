<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Configuración genérica para lectura y exposición de proveedores y media.
 */
function mp_providers_get_config() {
    if (function_exists('mp_site_get_api_namespace')) {
        $api_namespace = mp_site_get_api_namespace();
    } else {
        $api_namespace = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    }

    return array(
        'api_namespace'         => $api_namespace !== '' ? $api_namespace : 'mp/v1',
        'provider_role'         => defined('MP_PROVIDER_ROLE') ? (string) MP_PROVIDER_ROLE : 'wc_product_vendors_admin_vendor',
        'vendor_taxonomy'       => defined('MP_VENDOR_TAXONOMY') ? (string) MP_VENDOR_TAXONOMY : 'wcpv_product_vendors',
        'service_category_slug' => defined('MP_SERVICE_CATEGORY_SLUG') ? (string) MP_SERVICE_CATEGORY_SLUG : 'servicio',
        'default_title'         => defined('MP_PROVIDER_DEFAULT_TITLE') ? (string) MP_PROVIDER_DEFAULT_TITLE : '',
        'thumb_size'            => 'card-thumb',
        'field_map'             => array(
            'image'         => 'vendor_image',
            'district'      => 'vendor_districts',
            'price'         => 'vendor_price',
            'phone'         => 'vendor_phone',
            'availability'  => 'vendor_availability',
            'shows_map'     => 'vendor_shows_map',
            'google_map'    => 'vendor_google_map',
            'description'   => 'vendor_description',
            'gallery'       => 'vendor_gallery',
            'age'           => 'vendor_age',
            'country'       => 'vendor_country',
            'schedule'      => 'vendor_schedule',
            'schedule_from' => 'vendor_schedule_from',
            'schedule_to'   => 'vendor_schedule_to',
            'height'        => 'vendor_height',
            'measures'      => 'vendor_measures',
            'hair'          => 'vendor_hair',
            'breast'        => 'vendor_breast',
            'back'          => 'vendor_back',
            'extra_attr'    => 'vendor_dotation',
            'twitter'       => 'vendor_twitter',
            'instagram'     => 'vendor_instagram',
            'facebook'      => 'vendor_facebook',
            'youtube'       => 'vendor_youtube',
            'rank'          => 'vendor_rank',
            'featured'      => 'vendor_featured',
        ),
    );
}
