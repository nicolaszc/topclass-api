<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns default configuration for the Moods & Hero Banners plugin.
 */
function mp_moods_banners_get_config() {
    $provider_role = 'wc_product_vendors_admin_vendor';
    $thumb_size    = 'card-thumb';
    $banner_size   = 'hero-banner';
    $api_namespace = 'mp/v1';

    if (function_exists('mp_providers_get_config')) {
        $providers_cfg = mp_providers_get_config();
        if (is_array($providers_cfg)) {
            if (!empty($providers_cfg['provider_role'])) {
                $provider_role = (string) $providers_cfg['provider_role'];
            }
            if (!empty($providers_cfg['thumb_size'])) {
                $thumb_size = (string) $providers_cfg['thumb_size'];
            }
            if (!empty($providers_cfg['api_namespace'])) {
                $api_namespace = (string) $providers_cfg['api_namespace'];
            }
        }
    }

    if (function_exists('mp_media_get_config')) {
        $media_cfg = mp_media_get_config();
        if (is_array($media_cfg) && !empty($media_cfg['banner_size_name'])) {
            $banner_size = (string) $media_cfg['banner_size_name'];
        }
    }

    return array(
        'api_namespace'          => $api_namespace,
        'provider_role'          => $provider_role,
        'max_mood_items'         => 4,
        'min_mood_providers'     => 9,
        'fallback_gallery_items' => 3,
        'image_duration_sec'     => 7,
        'video_max_duration_sec' => 15,
        'max_hero_slides'        => 5,
        'admin_banners_option'   => 'mp_home_admin_banners',
        'settings_option'        => 'mp_home_banners_settings',
        'thumb_size'             => $thumb_size,
        'banner_size'            => $banner_size,
    );
}
