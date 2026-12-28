<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Base para la fase de exportación a JSON plano (local/S3) vía cron o webhook.
 * Por ahora únicamente arma los payloads en memoria reutilizando queries.php.
 */
function mp_providers_build_snapshot_payloads() {
    return array(
        'generatedAt' => gmdate('c'),
        'providers'   => mp_providers_get_all(),
        'media'       => mp_providers_get_all_media(),
    );
}
