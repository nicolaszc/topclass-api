<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $config    = mp_comments_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/providers/(?P<identifier>[a-zA-Z0-9_-]+)/comments', array(
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'mp_comments_rest_list',
            'permission_callback' => '__return_true',
        ),
        array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'mp_comments_rest_create',
            'permission_callback' => '__return_true',
        ),
    ));
});

/**
 * GET /wp-json/mp/v1/providers/{id_or_slug}/comments
 */
function mp_comments_rest_list($request) {
    $identifier = (string) $request->get_param('identifier');
    $provider   = mp_comments_find_provider($identifier);

    if (!$provider) {
        return new WP_Error('provider_not_found', 'Provider not found.', array('status' => 404));
    }

    $config   = mp_comments_get_config();
    $comments = get_comments(array(
        'type'       => $config['comment_type'],
        'status'     => 'approve',
        'orderby'    => 'comment_date_gmt',
        'order'      => 'ASC',
        'meta_query' => array(
            array(
                'key'     => 'provider_id',
                'value'   => (int) $provider->ID,
                'compare' => '=',
                'type'    => 'NUMERIC',
            ),
        ),
    ));

    $tree = mp_comments_build_tree(is_array($comments) ? $comments : array(), (int) $provider->ID, (int) $config['max_depth']);

    $response = new WP_REST_Response(array(
        'providerId'   => (int) $provider->ID,
        'providerSlug' => mp_comments_provider_slug($provider),
        'totalCount'   => $tree['totalCount'],
        'maxDepth'     => (int) $config['max_depth'],
        'comments'     => $tree['comments'],
    ), 200);
    $response->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=60');

    return $response;
}

/**
 * POST /wp-json/mp/v1/providers/{id_or_slug}/comments
 */
function mp_comments_rest_create($request) {
    $identifier = (string) $request->get_param('identifier');
    $provider   = mp_comments_find_provider($identifier);

    if (!$provider) {
        return new WP_Error('provider_not_found', 'Provider not found.', array('status' => 404));
    }

    $config = mp_comments_get_config();
    $params = $request->get_json_params();
    if (!is_array($params) || empty($params)) {
        $params = $request->get_body_params();
    }

    // Honeypot anti-spam check
    $honeypot = isset($params['website']) ? trim((string) $params['website']) : '';
    if ($honeypot !== '') {
        return new WP_Error('invalid_submission', 'Invalid submission.', array('status' => 400));
    }

    $author_name  = isset($params['authorName']) ? sanitize_text_field(wp_strip_all_tags((string) $params['authorName'])) : '';
    $author_email = isset($params['authorEmail']) ? sanitize_email((string) $params['authorEmail']) : '';
    $content      = isset($params['content']) ? sanitize_textarea_field(wp_strip_all_tags((string) $params['content'])) : '';
    $parent_id    = isset($params['parentId']) ? absint($params['parentId']) : 0;

    $name_len    = function_exists('mb_strlen') ? mb_strlen($author_name) : strlen($author_name);
    $content_len = function_exists('mb_strlen') ? mb_strlen($content) : strlen($content);

    if ($name_len < 2 || $name_len > 60) {
        return new WP_Error('invalid_author_name', 'El nombre debe tener entre 2 y 60 caracteres.', array('status' => 400));
    }

    if (!is_email($author_email)) {
        return new WP_Error('invalid_author_email', 'Ingresa un correo electrónico válido.', array('status' => 400));
    }

    if ($content_len < 3 || $content_len > 1500) {
        return new WP_Error('invalid_content', 'El comentario debe tener entre 3 y 1500 caracteres.', array('status' => 400));
    }

    $depth = 0;
    if ($parent_id > 0) {
        $parent = get_comment($parent_id);
        if (
            !$parent
            || $parent->comment_type !== $config['comment_type']
            || (string) $parent->comment_approved !== '1'
        ) {
            return new WP_Error('invalid_parent', 'El comentario padre no es válido o no está aprobado.', array('status' => 400));
        }

        $parent_provider_id = (int) get_comment_meta($parent_id, 'provider_id', true);
        if ($parent_provider_id !== (int) $provider->ID) {
            return new WP_Error('invalid_parent_provider', 'El comentario padre no pertenece a este perfil.', array('status' => 400));
        }

        $parent_depth = mp_comments_get_depth($parent_id);
        if ($parent_depth >= ((int) $config['max_depth'] - 1)) {
            return new WP_Error('max_depth_reached', 'Se alcanzó el límite máximo de respuestas anidadas.', array('status' => 400));
        }

        $depth = $parent_depth + 1;
    }

    $client_ip = mp_comments_client_ip();
    if (!mp_comments_check_rate_limit($client_ip)) {
        return new WP_Error('rate_limited', 'Has enviado demasiados comentarios en poco tiempo. Intenta más tarde.', array('status' => 429));
    }

    $now_local = current_time('mysql');
    $now_gmt   = current_time('mysql', 1);

    $comment_id = wp_insert_comment(array(
        'comment_post_ID'      => 0,
        'comment_author'       => $author_name,
        'comment_author_email' => $author_email,
        'comment_content'      => $content,
        'comment_type'         => $config['comment_type'],
        'comment_parent'       => $parent_id,
        'user_id'              => 0,
        'comment_author_IP'    => $client_ip,
        'comment_date'         => $now_local,
        'comment_date_gmt'     => $now_gmt,
        'comment_approved'     => '0',
    ));

    if (!$comment_id) {
        return new WP_Error('comment_insert_failed', 'No se pudo guardar el comentario.', array('status' => 500));
    }

    $provider_slug = mp_comments_provider_slug($provider);
    add_comment_meta($comment_id, 'provider_id', (int) $provider->ID, true);
    add_comment_meta($comment_id, 'provider_slug', $provider_slug, true);

    $inserted = get_comment($comment_id);
    $item     = $inserted
        ? mp_comments_format_item($inserted, (int) $provider->ID, $depth)
        : array(
            'id'         => (int) $comment_id,
            'parentId'   => $parent_id,
            'depth'      => $depth,
            'authorName' => $author_name,
            'isProvider' => false,
            'content'    => $content,
            'createdAt'  => gmdate('c'),
            'replies'    => array(),
        );

    return new WP_REST_Response(array(
        'ok'      => true,
        'status'  => 'pending',
        'message' => 'Tu comentario fue enviado y quedará visible cuando sea aprobado.',
        'comment' => $item,
    ), 201);
}
