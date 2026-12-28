<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Devuelve la configuración base resuelta desde constantes en wp-config.php.
 */
function mp_site_get_config() {
    $site_slug  = defined('MP_SITE_SLUG') ? sanitize_title((string) MP_SITE_SLUG) : 'default';
    $site_slug  = $site_slug !== '' ? $site_slug : 'default';
    $brand_name = defined('MP_SITE_BRAND_NAME') ? trim((string) MP_SITE_BRAND_NAME) : (string) get_bloginfo('name');
    $site_label = defined('MP_SITE_LABEL') ? trim((string) MP_SITE_LABEL) : ucfirst($site_slug);
    $raw_env    = defined('MP_S3_ENV_PREFIX') ? (string) MP_S3_ENV_PREFIX : '';
    $env_clean  = trim($raw_env, '/');
    $s3_env     = $env_clean !== '' ? $env_clean . '/' : '';
    $namespace  = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    $cf_domain  = defined('MP_CLOUDFRONT_DOMAIN') ? rtrim((string) MP_CLOUDFRONT_DOMAIN, '/') : '';
    $cors       = defined('MP_ALLOWED_CORS_ORIGINS') ? (string) MP_ALLOWED_CORS_ORIGINS : '*';
    $analytics  = defined('MP_SITE_ANALYTICS_ID') ? trim((string) MP_SITE_ANALYTICS_ID) : '';
    $maps_key   = defined('MP_GOOGLE_MAPS_API_KEY') ? trim((string) MP_GOOGLE_MAPS_API_KEY) : '';

    return array(
        'brand_name'           => $brand_name,
        'site_slug'            => $site_slug,
        'site_label'           => $site_label,
        's3_env_prefix'        => $s3_env,
        'api_namespace'        => $namespace !== '' ? $namespace : 'mp/v1',
        'cloudfront_domain'    => $cf_domain,
        'allowed_cors_origins' => $cors !== '' ? $cors : '*',
        'analytics_id'         => $analytics,
        'google_maps_api_key'  => $maps_key,
    );
}
