<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Foundation for flat JSON snapshot export (local/S3) via cron or webhook.
 * Currently builds snapshot payloads in memory reusing queries.php.
 */
function mp_providers_build_snapshot_payloads() {
    return array(
        'generatedAt' => gmdate('c'),
        'providers'   => mp_providers_get_all(),
        'media'       => mp_providers_get_all_media(),
    );
}
