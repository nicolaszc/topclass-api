<?php
/**
 * Plugin Name: AWS Media Manager
 * Description: Gestión unificada de tamaños de imagen, enrutamiento de subidas a S3, metadata de video, callbacks de preview y streaming seguro.
 * Version: 1.0.0
 * Author: Zervicorp
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MP_MEDIA_PATH', plugin_dir_path(__FILE__));
define('MP_MEDIA_URL', plugin_dir_url(__FILE__));

require_once MP_MEDIA_PATH . 'includes/config.php';
require_once MP_MEDIA_PATH . 'includes/image-sizes.php';
require_once MP_MEDIA_PATH . 'includes/s3-upload-router.php';
require_once MP_MEDIA_PATH . 'includes/video-preview.php';

if (mp_media_get_config()['enable_secure_streaming']) {
    require_once MP_MEDIA_PATH . 'includes/secure-streaming.php';
}

add_action('admin_enqueue_scripts', function () {
    $script_path = MP_MEDIA_PATH . 'assets/js/s3-upload.js';
    if (file_exists($script_path)) {
        wp_enqueue_script(
            'mp-media-s3-upload',
            MP_MEDIA_URL . 'assets/js/s3-upload.js',
            array('jquery'),
            '1.0.0',
            true
        );
    }
});
