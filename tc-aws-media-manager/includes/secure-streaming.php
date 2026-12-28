<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reserved module for the paid content phase:
 * - CloudFront signed cookies
 * - Virtual HLS manifests (master, video, audio, captions)
 * - WooCommerce order access validation
 *
 * Loaded only when MP_ENABLE_SECURE_STREAMING is set to true.
 */
