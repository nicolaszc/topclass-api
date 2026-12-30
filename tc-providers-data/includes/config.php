<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generic configuration for reading and exposing providers and their media.
 */
function mp_providers_get_config() {
    if (function_exists('mp_site_get_api_namespace')) {
        $api_namespace = mp_site_get_api_namespace();
    } else {
        $api_namespace = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    }

    if (defined('MP_PROVIDER_TAXONOMY')) {
        $provider_taxonomy = (string) MP_PROVIDER_TAXONOMY;
    } elseif (defined('MP_VENDOR_TAXONOMY')) {
        $provider_taxonomy = (string) MP_VENDOR_TAXONOMY;
    } else {
        $provider_taxonomy = 'wcpv_product_vendors';
    }

    return array(
        'api_namespace'         => $api_namespace !== '' ? $api_namespace : 'mp/v1',
        'provider_role'         => defined('MP_PROVIDER_ROLE') ? (string) MP_PROVIDER_ROLE : 'wc_product_vendors_admin_vendor',
        'provider_taxonomy'     => $provider_taxonomy,
        'service_category_slug' => defined('MP_SERVICE_CATEGORY_SLUG') ? (string) MP_SERVICE_CATEGORY_SLUG : 'servicio',
        'default_title'         => defined('MP_PROVIDER_DEFAULT_TITLE') ? (string) MP_PROVIDER_DEFAULT_TITLE : '',
        'thumb_size'            => 'card-thumb',
        'field_map'             => array(
            'image'         => 'provider_image',
            'residence'     => 'provider_residence',
            'state'         => 'provider_state',
            'district'      => 'provider_district',
            'price'         => 'provider_price',
            'sale_price'    => 'provider_sale_price',
            'online_payment'=> 'provider_online_payment',
            'service_rates' => 'provider_service_rates',
            'phone'         => 'provider_phone',
            'availability'  => 'provider_availability',
            'shows_map'     => 'provider_shows_map',
            'google_map'    => 'provider_google_map',
            'description'   => 'provider_description',
            'gallery'       => 'provider_gallery',
            'age'           => 'provider_age',
            'country'       => 'provider_nationality',
            'schedule'      => 'provider_schedule',
            'schedule_from' => 'provider_schedule_from',
            'schedule_to'   => 'provider_schedule_to',
            'height'        => 'provider_height',
            'measures'      => 'provider_measures',
            'hair'          => 'provider_hair',
            'breast'        => 'provider_breast',
            'back'          => 'provider_back',
            'extra_attr'    => 'provider_extra',
            'twitter'       => 'provider_twitter',
            'instagram'     => 'provider_instagram',
            'facebook'      => 'provider_facebook',
            'youtube'       => 'provider_youtube',
            'rank'          => 'provider_rank',
            'featured'      => 'provider_featured',
            'categories'    => 'provider_categories',
        ),
        'legacy_field_map'      => array(
            'image'         => 'vendor_image',
            'residence'     => 'vendor_residence',
            'state'         => 'vendor_state',
            'district'      => 'vendor_districts',
            'price'         => 'vendor_price',
            'sale_price'    => 'vendor_sale_price',
            'online_payment'=> 'vendor_online_payment',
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
