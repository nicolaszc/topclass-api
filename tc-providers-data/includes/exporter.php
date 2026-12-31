<?php

if (!defined('ABSPATH')) {
    exit;
}

define('MP_SNAPSHOTS_MANIFEST_OPTION', 'mp_snapshots_last_manifest');
define('MP_SNAPSHOTS_CRON_HOOK', 'mp_snapshots_generate_cron');

/**
 * Registers a 15-minute WP-Cron schedule for static JSON snapshots.
 */
add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['mp_every_15_min'])) {
        $schedules['mp_every_15_min'] = array(
            'interval' => 900,
            'display'  => 'Every 15 Minutes (MP Snapshots)',
        );
    }
    return $schedules;
});

/**
 * Schedules the recurring snapshot generator cron if missing.
 */
function mp_snapshots_ensure_cron() {
    if (!wp_next_scheduled(MP_SNAPSHOTS_CRON_HOOK)) {
        wp_schedule_event(time() + 120, 'mp_every_15_min', MP_SNAPSHOTS_CRON_HOOK);
    }
}
add_action('init', 'mp_snapshots_ensure_cron', 20);

/**
 * Resolves the local filesystem directory and public base URL for static snapshots.
 *
 * @return array{dir: string, url: string}
 */
function mp_snapshots_get_storage() {
    $uploads = wp_upload_dir();
    $dir     = trailingslashit($uploads['basedir']) . 'mp-snapshots';
    $url     = trailingslashit($uploads['baseurl']) . 'mp-snapshots';

    return array(
        'dir' => $dir,
        'url' => rtrim($url, '/'),
    );
}

/**
 * Atomically writes a JSON file via temp-file rename so Nginx never serves partial JSON.
 */
function mp_snapshots_write_json_atomic($path, $data) {
    $dir = dirname($path);
    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        return false;
    }

    $json = wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }

    $tmp = $path . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) {
        return false;
    }

    return @rename($tmp, $path);
}

/**
 * Deletes stale .json files in a snapshot subdirectory no longer present in active slugs.
 */
function mp_snapshots_prune_dir($dir, $valid_filenames) {
    if (!is_dir($dir)) {
        return;
    }

    $files = glob(trailingslashit($dir) . '*.json');
    if (!is_array($files)) {
        return;
    }

    $valid_map = array_flip($valid_filenames);
    foreach ($files as $file) {
        $base = basename($file);
        if (!isset($valid_map[$base])) {
            @unlink($file);
        }
    }
}

/**
 * Backwards-compatible in-memory payload builder.
 */
function mp_providers_build_snapshot_payloads() {
    return array(
        'generatedAt' => gmdate('c'),
        'providers'   => mp_providers_get_all(),
        'media'       => mp_providers_get_all_media(),
    );
}

/**
 * Generates all static failover/performance JSON snapshots atomically.
 *
 * @return array{ok: bool, manifest?: array<string, mixed>, error?: string}
 */
function mp_snapshots_generate_all() {
    $storage   = mp_snapshots_get_storage();
    $base_dir  = $storage['dir'];
    $prov_dir  = $base_dir . '/providers';
    $media_dir = $base_dir . '/providers-media';

    if (!wp_mkdir_p($prov_dir) || !wp_mkdir_p($media_dir)) {
        return array(
            'ok'    => false,
            'error' => 'No se pudo crear la carpeta de snapshots en uploads/mp-snapshots.',
        );
    }

    // 1. Site Config
    $site_config_data = array();
    if (function_exists('mp_site_rest_get_config')) {
        $resp = mp_site_rest_get_config();
        $site_config_data = ($resp instanceof WP_REST_Response) ? $resp->get_data() : $resp;
    }
    mp_snapshots_write_json_atomic($base_dir . '/site-config.json', $site_config_data);

    // 2. Providers Card & Full Profiles
    $cards    = mp_providers_get_all(array('view' => 'card'));
    $profiles = mp_providers_get_all(array('view' => 'full'));
    mp_snapshots_write_json_atomic($base_dir . '/providers-card.json', $cards);

    $valid_profile_files = array();
    foreach ($profiles as $profile) {
        if (empty($profile['slug'])) {
            continue;
        }
        $fname = sanitize_file_name($profile['slug']) . '.json';
        $valid_profile_files[] = $fname;
        mp_snapshots_write_json_atomic($prov_dir . '/' . $fname, $profile);
    }
    mp_snapshots_prune_dir($prov_dir, $valid_profile_files);

    // 3. Providers Media
    $media_list = mp_providers_get_all_media();
    $valid_media_files = array();
    foreach ($media_list as $media_item) {
        if (empty($media_item['providerSlug'])) {
            continue;
        }
        $fname = sanitize_file_name($media_item['providerSlug']) . '.json';
        $valid_media_files[] = $fname;
        mp_snapshots_write_json_atomic($media_dir . '/' . $fname, $media_item);
    }
    mp_snapshots_prune_dir($media_dir, $valid_media_files);

    // 4. Moods & Hero Banners
    $moods_data = function_exists('mp_moods_get_all')
        ? mp_moods_get_all()
        : array('providers' => array(), 'imageDurationSec' => 7, 'videoMaxDurationSec' => 15);
    mp_snapshots_write_json_atomic($base_dir . '/moods.json', $moods_data);

    $banners_data = function_exists('mp_banners_get_hero_payload')
        ? mp_banners_get_hero_payload()
        : array('siteBanners' => array(), 'providerBanners' => array());
    mp_snapshots_write_json_atomic($base_dir . '/hero-banners.json', $banners_data);

    // 5. Manifest
    $content_count = function_exists('mp_site_count_published_content_products')
        ? mp_site_count_published_content_products()
        : 0;

    $manifest = array(
        'generatedAt' => gmdate('c'),
        'baseUrl'     => $storage['url'],
        'counts'      => array(
            'providers' => count($cards),
            'media'     => count($media_list),
            'content'   => $content_count,
        ),
    );
    mp_snapshots_write_json_atomic($base_dir . '/manifest.json', $manifest);
    update_option(MP_SNAPSHOTS_MANIFEST_OPTION, $manifest, false);

    return array(
        'ok'       => true,
        'manifest' => $manifest,
    );
}
add_action(MP_SNAPSHOTS_CRON_HOOK, 'mp_snapshots_generate_all');

/**
 * Schedules a debounced async snapshot rebuild 15s after content/config saves.
 */
function mp_snapshots_schedule_async_regen() {
    if (function_exists('mp_site_get_saved_options')) {
        $opts = mp_site_get_saved_options();
        if (isset($opts['failover']['autoRegenOnSave']) && !$opts['failover']['autoRegenOnSave']) {
            return;
        }
    }

    if (!wp_next_scheduled('mp_snapshots_async_regen_event')) {
        wp_schedule_single_event(time() + 15, 'mp_snapshots_async_regen_event');
    }
}
add_action('mp_snapshots_async_regen_event', 'mp_snapshots_generate_all');

add_action('update_option_mp_site_theme_config', 'mp_snapshots_schedule_async_regen', 30);
add_action('acf/save_post', 'mp_snapshots_schedule_async_regen', 30);
add_action('save_post_product', 'mp_snapshots_schedule_async_regen', 30);
add_action('profile_update', 'mp_snapshots_schedule_async_regen', 30);
