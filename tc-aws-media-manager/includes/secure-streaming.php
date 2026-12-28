<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Módulo reservado para la fase de contenido pago:
 * - Signed Cookies de CloudFront
 * - Manifiestos virtuales HLS (master, video, audio, captions)
 * - Validación de acceso por compra en WooCommerce
 *
 * Se carga únicamente cuando MP_ENABLE_SECURE_STREAMING está en true.
 */
