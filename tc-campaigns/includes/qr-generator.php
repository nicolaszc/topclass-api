<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Generates (and caches locally in uploads) a QR PNG pointing to the vendor's public profile URL.
 *
 * @return array{path: string, url: string}|null
 */
function mp_campaigns_get_vendor_qr($vendor_id) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return null;
    }

    $target_url = mp_campaigns_get_vendor_public_url($vendor_id, 'qr-profile', 'qr');
    $uploads    = wp_upload_dir();
    if (!empty($uploads['error'])) {
        return null;
    }

    $dir = trailingslashit($uploads['basedir']) . 'mp-campaign-qr';
    $url = trailingslashit($uploads['baseurl']) . 'mp-campaign-qr';
    if (!file_exists($dir)) {
        wp_mkdir_p($dir);
    }

    $hash     = substr(md5($target_url), 0, 8);
    $filename = sprintf('vendor-%d-%s.png', $vendor_id, $hash);
    $path     = trailingslashit($dir) . $filename;
    $pub_url  = trailingslashit($url) . $filename;

    if (file_exists($path) && filesize($path) > 100) {
        return array('path' => $path, 'url' => $pub_url);
    }

    $qr_api = add_query_arg(array(
        'size'   => '600x600',
        'margin' => 20,
        'format' => 'png',
        'data'   => $target_url,
    ), 'https://api.qrserver.com/v1/create-qr-code/');

    $response = wp_remote_get($qr_api, array('timeout' => 15));
    if (is_wp_error($response)) {
        return null;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = (string) wp_remote_retrieve_body($response);
    if ($code < 200 || $code >= 300 || strlen($body) < 100) {
        return null;
    }

    $written = @file_put_contents($path, $body);
    if ($written === false) {
        return null;
    }

    return array('path' => $path, 'url' => $pub_url);
}
