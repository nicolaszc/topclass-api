<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Permite fijar explícitamente el contexto de subida (útil para migraciones CLI).
 */
function mp_media_set_upload_context($alias, $context = 'public') {
    $GLOBALS['mp_media_forced_alias']   = sanitize_title((string) $alias);
    $GLOBALS['mp_media_forced_context'] = ($context === 'private') ? 'private' : 'public';
}

/**
 * Limpia el contexto forzado después de una importación programática.
 */
function mp_media_clear_upload_context() {
    unset($GLOBALS['mp_media_forced_alias'], $GLOBALS['mp_media_forced_context']);
}

/**
 * Extrae el user_id objetivo desde la petición o el HTTP_REFERER (ej: user-edit.php?user_id=12).
 */
function mp_media_extract_target_user_id($referer_url = '') {
    if (!empty($_REQUEST['user_id'])) {
        return absint($_REQUEST['user_id']);
    }

    if ($referer_url !== '' && preg_match('/[?&]user_id=(\d+)/', $referer_url, $matches)) {
        return absint($matches[1]);
    }

    return 0;
}

/**
 * Extrae el post_id/product_id objetivo desde la petición o el HTTP_REFERER (ej: post.php?post=42).
 */
function mp_media_extract_target_product_id($referer_url = '') {
    if (!empty($_REQUEST['post_id'])) {
        return absint($_REQUEST['post_id']);
    }

    if (!empty($_POST['post_id'])) {
        return absint($_POST['post_id']);
    }

    if ($referer_url !== '' && preg_match('/[?&]post=(\d+)/', $referer_url, $matches)) {
        return absint($matches[1]);
    }

    return 0;
}

/**
 * Resuelve el alias (carpeta de perfil/vendor) para la ruta S3.
 */
function mp_media_resolve_upload_alias($product_id = 0, $user_id = 0) {
    // 1. Override programático / CLI
    if (!empty($GLOBALS['mp_media_forced_alias'])) {
        return sanitize_title((string) $GLOBALS['mp_media_forced_alias']);
    }

    $current_user = wp_get_current_user();

    // 2. Usuario no administrador -> su propio nicename
    if ($current_user && $current_user->ID > 0 && !current_user_can('manage_options')) {
        if (!empty($current_user->user_nicename)) {
            return sanitize_title($current_user->user_nicename);
        }
    }

    // 3. Administrador editando un perfil de usuario
    if ($user_id > 0) {
        $target_user = get_user_by('id', $user_id);
        if ($target_user && !empty($target_user->user_nicename)) {
            return sanitize_title($target_user->user_nicename);
        }
    }

    // 4. Administrador editando un producto asignado a un vendor
    if ($product_id > 0 && get_post_type($product_id) === 'product') {
        $config  = mp_media_get_config();
        $vendors = wp_get_post_terms($product_id, $config['vendor_taxonomy']);
        if (!is_wp_error($vendors) && !empty($vendors) && !empty($vendors[0]->slug)) {
            return sanitize_title($vendors[0]->slug);
        }
    }

    // 5. Respaldo seguro
    return 'general';
}

/**
 * Detecta contexto (public/private), alias y product_id antes de subir el archivo.
 */
function mp_media_prefilter_upload($file) {
    $request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $referer_url = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';

    if (!empty($GLOBALS['mp_media_forced_context'])) {
        $context = $GLOBALS['mp_media_forced_context'];
    } else {
        $is_private = (
            strpos($request_uri, 'is_private_content=1') !== false
            || strpos($referer_url, 'is_private_content=1') !== false
            || strpos($request_uri, 'is_woo_download=1') !== false
            || strpos($referer_url, 'is_woo_download=1') !== false
        );
        $context = $is_private ? 'private' : 'public';
    }

    $product_id = mp_media_extract_target_product_id($referer_url);
    $user_id    = mp_media_extract_target_user_id($referer_url);
    $alias      = mp_media_resolve_upload_alias($product_id, $user_id);

    $GLOBALS['mp_media_context']           = $context;
    $GLOBALS['mp_media_alias']             = $alias;
    $GLOBALS['mp_media_upload_product_id'] = $product_id;

    $pathinfo = pathinfo(isset($file['name']) ? (string) $file['name'] : '');
    $ext      = isset($pathinfo['extension']) ? strtolower((string) $pathinfo['extension']) : '';

    $file['name'] = $ext !== '' ? ($alias . '.' . $ext) : $alias;

    return $file;
}
add_filter('wp_handle_upload_prefilter', 'mp_media_prefilter_upload', 1);

/**
 * Define dinámicamente el prefijo S3 en WP Offload Media (AS3CF):
 * {s3_env_prefix}{site_slug}/{context}/{alias}/
 */
function mp_media_filter_s3_prefix($prefix) {
    $config  = mp_media_get_config();
    $env     = trim($config['s3_env_prefix'], '/');
    $site    = sanitize_title($config['site_slug']);
    $context = !empty($GLOBALS['mp_media_context']) ? $GLOBALS['mp_media_context'] : 'public';
    $alias   = !empty($GLOBALS['mp_media_alias']) ? sanitize_title($GLOBALS['mp_media_alias']) : mp_media_resolve_upload_alias();

    $segments = array();
    if ($env !== '') {
        $segments[] = $env;
    }
    $segments[] = $site !== '' ? $site : 'default';
    $segments[] = ($context === 'private') ? 'private' : 'public';
    $segments[] = $alias !== '' ? $alias : 'general';

    return implode('/', $segments) . '/';
}
add_filter('as3cf_setting_object-prefix', 'mp_media_filter_s3_prefix', 10, 1);

/**
 * Inyecta metadata de video (dimensiones, orientación, aspect-ratio y product_id)
 * en los objetos subidos a S3 mediante WP Offload Media.
 */
function mp_media_add_video_s3_meta($args, $post_id) {
    $mime_type = (string) get_post_mime_type($post_id);
    if (strpos($mime_type, 'video/') !== 0) {
        return $args;
    }

    if (!isset($args['Metadata']) || !is_array($args['Metadata'])) {
        $args['Metadata'] = array();
    }

    $product_id = absint(isset($GLOBALS['mp_media_upload_product_id']) ? $GLOBALS['mp_media_upload_product_id'] : 0);
    if (!$product_id) {
        $product_id = absint(wp_get_post_parent_id($post_id));
    }
    if ($product_id && get_post_type($product_id) === 'product') {
        $args['Metadata']['product_id'] = (string) $product_id;
    }

    $meta   = wp_get_attachment_metadata($post_id);
    $width  = isset($meta['width']) ? intval($meta['width']) : 0;
    $height = isset($meta['height']) ? intval($meta['height']) : 0;

    if (empty($width) || empty($height)) {
        $file_path = get_attached_file($post_id);
        if ($file_path && file_exists($file_path) && function_exists('wp_read_video_metadata')) {
            $video_meta = wp_read_video_metadata($file_path);
            $width      = isset($video_meta['width']) ? intval($video_meta['width']) : 0;
            $height     = isset($video_meta['height']) ? intval($video_meta['height']) : 0;
        }
    }

    if (empty($width) || empty($height)) {
        return $args;
    }

    $orientation  = ($width >= $height) ? 'landscape' : 'portrait';
    $aspect_ratio = round($width / $height, 4);

    $args['Metadata']['width']        = (string) $width;
    $args['Metadata']['height']       = (string) $height;
    $args['Metadata']['orientation']  = $orientation;
    $args['Metadata']['aspect-ratio'] = (string) $aspect_ratio;

    return $args;
}
add_filter('as3cf_object_meta', 'mp_media_add_video_s3_meta', 10, 2);
