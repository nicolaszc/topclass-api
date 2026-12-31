<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Explicitly overrides upload context (used by CLI migration scripts).
 */
function mp_media_set_upload_context($alias, $context = 'public', $owner_user_id = 0, $vendor_term_id = 0) {
    $GLOBALS['mp_media_forced_alias']          = sanitize_title((string) $alias);
    $GLOBALS['mp_media_forced_context']        = ($context === 'private') ? 'private' : 'public';
    $GLOBALS['mp_media_forced_owner_id']       = absint($owner_user_id);
    $GLOBALS['mp_media_forced_vendor_term_id'] = absint($vendor_term_id);
}

/**
 * Clears the forced upload context after a programmatic import.
 */
function mp_media_clear_upload_context() {
    unset(
        $GLOBALS['mp_media_forced_alias'],
        $GLOBALS['mp_media_forced_context'],
        $GLOBALS['mp_media_forced_owner_id'],
        $GLOBALS['mp_media_upload_owner_id'],
        $GLOBALS['mp_media_forced_vendor_term_id'],
        $GLOBALS['mp_media_upload_vendor_term_id']
    );
}

/**
 * Extracts target user_id from request parameters or HTTP_REFERER (e.g. user-edit.php?user_id=12).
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
 * Extracts target post_id/product_id from request parameters or HTTP_REFERER (e.g. post.php?post=42).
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
 * Resolves the alias (profile/provider folder) for the S3 object path.
 */
function mp_media_resolve_upload_alias($product_id = 0, $user_id = 0) {
    // 1. Programmatic / CLI override
    if (!empty($GLOBALS['mp_media_forced_alias'])) {
        return sanitize_title((string) $GLOBALS['mp_media_forced_alias']);
    }

    $current_user = wp_get_current_user();

    // 2. Non-admin user -> own nicename
    if ($current_user && $current_user->ID > 0 && !current_user_can('manage_options')) {
        if (!empty($current_user->user_nicename)) {
            return sanitize_title($current_user->user_nicename);
        }
    }

    // 3. Administrator editing a user profile
    if ($user_id > 0) {
        $target_user = get_user_by('id', $user_id);
        if ($target_user && !empty($target_user->user_nicename)) {
            return sanitize_title($target_user->user_nicename);
        }
    }

    // 4. Administrator editing a product assigned to a provider
    if ($product_id > 0 && get_post_type($product_id) === 'product') {
        $config         = mp_media_get_config();
        $provider_terms = wp_get_post_terms($product_id, $config['provider_taxonomy']);
        if (!is_wp_error($provider_terms) && !empty($provider_terms) && !empty($provider_terms[0]->slug)) {
            return sanitize_title($provider_terms[0]->slug);
        }
    }

    // 5. Safe fallback
    return 'general';
}

/**
 * Resolves the owning provider user ID for newly uploaded attachments.
 */
function mp_media_resolve_upload_owner_id($product_id = 0, $user_id = 0) {
    // 1. Programmatic / CLI override
    if (!empty($GLOBALS['mp_media_forced_owner_id'])) {
        return absint($GLOBALS['mp_media_forced_owner_id']);
    }

    // 2. Administrator editing a user profile
    if ($user_id > 0) {
        $target_user = get_user_by('id', absint($user_id));
        if ($target_user && !empty($target_user->ID)) {
            return absint($target_user->ID);
        }
    }

    // 3. Administrator editing a product assigned to a provider
    if ($product_id > 0 && get_post_type($product_id) === 'product') {
        $config         = mp_media_get_config();
        $provider_terms = wp_get_post_terms($product_id, $config['provider_taxonomy']);
        if (!is_wp_error($provider_terms) && !empty($provider_terms) && !empty($provider_terms[0]->term_id)) {
            $term    = $provider_terms[0];
            $term_id = (int) $term->term_id;

            $admin_id = get_term_meta($term_id, '_wcpv_admin_id', true);
            if (is_numeric($admin_id) && (int) $admin_id > 0) {
                return absint($admin_id);
            }

            $vendor_data = get_term_meta($term_id, 'vendor_data', true);
            if (is_array($vendor_data) && !empty($vendor_data['admins'][0]) && is_numeric($vendor_data['admins'][0])) {
                return absint($vendor_data['admins'][0]);
            }

            if (!empty($term->slug)) {
                $slug_user = get_user_by('slug', $term->slug);
                if ($slug_user && !empty($slug_user->ID)) {
                    return absint($slug_user->ID);
                }
            }
        }
    }

    return 0;
}

/**
 * Assigns post_author to the resolved provider on newly created attachments
 * when uploaded by an administrator or via CLI.
 */
function mp_media_assign_attachment_author($data, $postarr) {
    if (!empty($postarr['ID'])) {
        return $data;
    }

    $owner_id = !empty($GLOBALS['mp_media_upload_owner_id']) ? absint($GLOBALS['mp_media_upload_owner_id']) : 0;
    if ($owner_id < 1) {
        return $data;
    }

    if (PHP_SAPI !== 'cli' && !current_user_can('manage_options')) {
        return $data;
    }

    $data['post_author'] = $owner_id;

    return $data;
}
add_filter('wp_insert_attachment_data', 'mp_media_assign_attachment_author', 10, 2);

/**
 * Resolves the WooCommerce Product Vendors term ID (stored in `_wcpv_vendor` post meta)
 * so uploaded media appears in the provider's Media Library.
 */
function mp_media_resolve_upload_vendor_term_id($product_id = 0, $user_id = 0, $owner_user_id = 0) {
    // 1. Programmatic / CLI override
    if (!empty($GLOBALS['mp_media_forced_vendor_term_id'])) {
        return absint($GLOBALS['mp_media_forced_vendor_term_id']);
    }

    $config   = mp_media_get_config();
    $taxonomy = $config['provider_taxonomy'];

    // 2. Administrator editing a product assigned to a provider
    if ($product_id > 0 && get_post_type($product_id) === 'product' && taxonomy_exists($taxonomy)) {
        $provider_terms = wp_get_post_terms($product_id, $taxonomy);
        if (!is_wp_error($provider_terms) && !empty($provider_terms) && !empty($provider_terms[0]->term_id)) {
            return absint($provider_terms[0]->term_id);
        }
    }

    // 3. Target owner / edited user
    $target_uid = $owner_user_id > 0 ? absint($owner_user_id) : absint($user_id);
    if ($target_uid > 0) {
        $active_vendor = get_user_meta($target_uid, '_wcpv_active_vendor', true);
        if (is_numeric($active_vendor) && (int) $active_vendor > 0) {
            return absint($active_vendor);
        }

        if (taxonomy_exists($taxonomy)) {
            $target_user = get_user_by('id', $target_uid);
            if ($target_user) {
                $user_slug = !empty($target_user->user_nicename) ? $target_user->user_nicename : $target_user->user_login;
                if ($user_slug !== '') {
                    $term = get_term_by('slug', sanitize_title($user_slug), $taxonomy);
                    if ($term && !is_wp_error($term) && !empty($term->term_id)) {
                        return absint($term->term_id);
                    }
                }
            }
        }
    }

    // 4. Fallback from resolved upload alias
    if (!empty($GLOBALS['mp_media_alias']) && $GLOBALS['mp_media_alias'] !== 'general' && taxonomy_exists($taxonomy)) {
        $term = get_term_by('slug', sanitize_title((string) $GLOBALS['mp_media_alias']), $taxonomy);
        if ($term && !is_wp_error($term) && !empty($term->term_id)) {
            return absint($term->term_id);
        }
    }

    return 0;
}

/**
 * Assigns `_wcpv_vendor` post meta on newly created attachments when uploaded
 * by an administrator or via CLI so the provider sees the file in Media Library.
 */
function mp_media_assign_attachment_vendor_meta($attachment_id) {
    $vendor_term_id = !empty($GLOBALS['mp_media_upload_vendor_term_id'])
        ? absint($GLOBALS['mp_media_upload_vendor_term_id'])
        : 0;
    if ($vendor_term_id < 1) {
        return;
    }

    if (PHP_SAPI !== 'cli' && !current_user_can('manage_options')) {
        return;
    }

    if (!get_post_meta($attachment_id, '_wcpv_vendor', true)) {
        update_post_meta($attachment_id, '_wcpv_vendor', $vendor_term_id);
    }
}
add_action('add_attachment', 'mp_media_assign_attachment_vendor_meta', 10, 1);

/**
 * Returns the next sequential media number for a given alias (1, 2, 3, ...).
 * Stored in a non-autoloaded option to keep SEO filenames unique and ordered.
 */
function mp_media_next_sequence($alias) {
    $alias    = sanitize_title((string) $alias);
    $key      = $alias !== '' ? $alias : 'general';
    $counters = get_option('mp_media_counters', array());
    if (!is_array($counters)) {
        $counters = array();
    }

    $next           = isset($counters[$key]) ? ((int) $counters[$key]) + 1 : 1;
    $counters[$key] = $next;
    update_option('mp_media_counters', $counters, false);

    return $next;
}

/**
 * Detects context (public/private), alias, and product_id before uploading.
 * Assigns a clean sequential SEO filename ({alias}-{N}.{ext}) without touching tmp_name.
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

    $GLOBALS['mp_media_context']               = $context;
    $GLOBALS['mp_media_alias']                 = $alias;
    $GLOBALS['mp_media_upload_product_id']     = $product_id;
    $GLOBALS['mp_media_upload_owner_id']       = mp_media_resolve_upload_owner_id($product_id, $user_id);
    $GLOBALS['mp_media_upload_vendor_term_id'] = mp_media_resolve_upload_vendor_term_id(
        $product_id,
        $user_id,
        $GLOBALS['mp_media_upload_owner_id']
    );

    $pathinfo = pathinfo(isset($file['name']) ? (string) $file['name'] : '');
    $ext      = isset($pathinfo['extension']) ? strtolower((string) $pathinfo['extension']) : '';
    $seq      = mp_media_next_sequence($alias);
    $base     = $alias . '-' . $seq;

    $file['name'] = $ext !== '' ? ($base . '.' . $ext) : $base;

    return $file;
}
add_filter('wp_handle_upload_prefilter', 'mp_media_prefilter_upload', 1);
add_filter('wp_handle_sideload_prefilter', 'mp_media_prefilter_upload', 1);

/**
 * Computes proportional target dimensions fitting inside the configured modal box
 * (1280x720 landscape / 720x1280 portrait) without cropping or upscaling smaller images.
 *
 * @return array{width: int, height: int, resized: bool}
 */
function mp_media_compute_modal_dimensions($width, $height) {
    $width  = (int) $width;
    $height = (int) $height;

    if ($width < 1 || $height < 1) {
        return array(
            'width'   => $width,
            'height'  => $height,
            'resized' => false,
        );
    }

    $config = mp_media_get_config();
    if ($height > $width) {
        $max_w = isset($config['max_portrait_width']) ? (int) $config['max_portrait_width'] : 720;
        $max_h = isset($config['max_portrait_height']) ? (int) $config['max_portrait_height'] : 1280;
    } else {
        $max_w = isset($config['max_landscape_width']) ? (int) $config['max_landscape_width'] : 1280;
        $max_h = isset($config['max_landscape_height']) ? (int) $config['max_landscape_height'] : 720;
    }

    if ($width <= $max_w && $height <= $max_h) {
        return array(
            'width'   => $width,
            'height'  => $height,
            'resized' => false,
        );
    }

    $scale = min($max_w / $width, $max_h / $height);

    return array(
        'width'   => max(1, (int) round($width * $scale)),
        'height'  => max(1, (int) round($height * $scale)),
        'resized' => true,
    );
}

/**
 * Optimizes uploaded JPEG/PNG/WebP images right after WordPress moves them into uploads/
 * (before attachment metadata generation and S3 offload):
 * - Applies EXIF orientation when available.
 * - Downscales proportionally to fit 1280x720 (landscape) / 720x1280 (portrait), never upscaling.
 * - Converts JPEG/PNG to WebP when enabled and supported.
 */
function mp_media_optimize_uploaded_image($upload) {
    if (!is_array($upload) || !empty($upload['error']) || empty($upload['file']) || empty($upload['type'])) {
        return $upload;
    }

    $mime = strtolower((string) $upload['type']);
    if ($mime !== 'image/jpeg' && $mime !== 'image/png' && $mime !== 'image/webp') {
        return $upload;
    }

    $source_path = (string) $upload['file'];
    if (!file_exists($source_path)) {
        return $upload;
    }

    $editor = wp_get_image_editor($source_path);
    if (is_wp_error($editor)) {
        return $upload;
    }

    if (method_exists($editor, 'maybe_exif_rotate')) {
        $editor->maybe_exif_rotate();
    }

    $size   = method_exists($editor, 'get_size') ? $editor->get_size() : array();
    $orig_w = isset($size['width']) ? (int) $size['width'] : 0;
    $orig_h = isset($size['height']) ? (int) $size['height'] : 0;
    $target = mp_media_compute_modal_dimensions($orig_w, $orig_h);

    $convert_to_webp = (
        $mime !== 'image/webp'
        && (!defined('MP_CONVERT_IMAGES_TO_WEBP') || MP_CONVERT_IMAGES_TO_WEBP)
        && $editor->supports_mime_type('image/webp')
    );

    if (!$target['resized'] && !$convert_to_webp) {
        return $upload;
    }

    if ($target['resized']) {
        $resized = $editor->resize($target['width'], $target['height'], false);
        if (is_wp_error($resized)) {
            return $upload;
        }
    }

    $editor->set_quality(88);

    if ($convert_to_webp) {
        $save_mime = 'image/webp';
        $save_path = preg_replace('/\.(jpe?g|png)$/i', '.webp', $source_path);
        if (!is_string($save_path) || $save_path === '' || $save_path === $source_path) {
            return $upload;
        }
    } else {
        $save_mime = $mime;
        $save_path = $source_path;
    }

    $saved = $editor->save($save_path, $save_mime);
    if (is_wp_error($saved) || empty($saved['path']) || !file_exists($saved['path'])) {
        return $upload;
    }

    $final_path = (string) $saved['path'];
    if ($final_path !== $source_path) {
        @unlink($source_path);
        $old_name       = basename($source_path);
        $new_name       = basename($final_path);
        $upload['file'] = $final_path;
        if (!empty($upload['url'])) {
            $upload['url'] = str_replace($old_name, $new_name, (string) $upload['url']);
        }
    }

    $upload['type'] = $save_mime;

    return $upload;
}
add_filter('wp_handle_upload', 'mp_media_optimize_uploaded_image', 5);

/**
 * Dynamically sets the S3 object prefix in WP Offload Media (AS3CF):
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
 * Attaches video metadata (dimensions, orientation, aspect-ratio, and product_id)
 * to objects uploaded to S3 via WP Offload Media.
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
        if (!empty($args['Key'])) {
            update_post_meta($product_id, '_mp_video_s3_path', ltrim((string) $args['Key'], '/'));
        }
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

    if ($product_id && get_post_type($product_id) === 'product') {
        update_post_meta($product_id, '_mp_video_width', $width);
        update_post_meta($product_id, '_mp_video_height', $height);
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
