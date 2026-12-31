<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns decoupled AWS media manager configuration.
 */
function mp_media_get_config() {
    if (function_exists('mp_site_get_brand_slug')) {
        $site_slug = mp_site_get_brand_slug();
    } else {
        $site_slug = defined('MP_SITE_SLUG') ? sanitize_title((string) MP_SITE_SLUG) : 'default';
    }

    if (function_exists('mp_site_get_s3_env_prefix')) {
        $s3_env_prefix = mp_site_get_s3_env_prefix();
    } else {
        $raw_env       = defined('MP_S3_ENV_PREFIX') ? trim((string) MP_S3_ENV_PREFIX, '/') : '';
        $s3_env_prefix = $raw_env !== '' ? $raw_env . '/' : '';
    }

    if (function_exists('mp_site_get_api_namespace')) {
        $api_namespace = mp_site_get_api_namespace();
    } else {
        $api_namespace = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    }

    $cloudfront_domain = defined('MP_CLOUDFRONT_DOMAIN')
        ? rtrim((string) MP_CLOUDFRONT_DOMAIN, '/')
        : 'https://cdn.topclassclub.com';

    $preview_token = '';
    if (defined('MP_PREVIEW_API_TOKEN')) {
        $preview_token = (string) MP_PREVIEW_API_TOKEN;
    } elseif (defined('TOPCLASS_PREVIEW_API_TOKEN')) {
        $preview_token = (string) TOPCLASS_PREVIEW_API_TOKEN;
    }

    if (defined('MP_PROVIDER_TAXONOMY')) {
        $provider_taxonomy = (string) MP_PROVIDER_TAXONOMY;
    } elseif (defined('MP_VENDOR_TAXONOMY')) {
        $provider_taxonomy = (string) MP_VENDOR_TAXONOMY;
    } else {
        $provider_taxonomy = 'wcpv_product_vendors';
    }

    return array(
        'site_slug'               => $site_slug !== '' ? $site_slug : 'default',
        's3_env_prefix'           => $s3_env_prefix,
        'cloudfront_domain'       => $cloudfront_domain,
        'cf_key_pair_id'          => defined('MP_CF_KEY_PAIR_ID') ? trim((string) MP_CF_KEY_PAIR_ID) : '',
        'cf_private_key_path'     => defined('MP_CF_PRIVATE_KEY_PATH') ? trim((string) MP_CF_PRIVATE_KEY_PATH) : '',
        'segment_duration'        => 6,
        'api_namespace'           => $api_namespace !== '' ? $api_namespace : 'mp/v1',
        'enable_secure_streaming' => defined('MP_ENABLE_SECURE_STREAMING') && MP_ENABLE_SECURE_STREAMING,
        'preview_api_token'       => $preview_token,
        'thumb_size_name'         => 'card-thumb',
        'thumb_width'             => 300,
        'thumb_height'            => 400,
        'banner_size_name'        => 'hero-banner',
        'banner_width'            => 1280,
        'banner_height'           => 320,
        'max_landscape_width'     => 1280,
        'max_landscape_height'    => 720,
        'max_portrait_width'      => 720,
        'max_portrait_height'     => 1280,
        'provider_taxonomy'       => $provider_taxonomy,
    );
}
