<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Counts pending provider comments visible to the current user.
 */
function mp_comments_count_pending_for_user() {
    $config   = mp_comments_get_config();
    $is_admin = current_user_can('manage_options');
    $args     = array(
        'type'   => $config['comment_type'],
        'status' => 'hold',
        'count'  => true,
    );

    if (!$is_admin) {
        $user_id = get_current_user_id();
        if ($user_id < 1) {
            return 0;
        }
        $args['meta_query'] = array(
            array(
                'key'     => 'provider_id',
                'value'   => (int) $user_id,
                'compare' => '=',
                'type'    => 'NUMERIC',
            ),
        );
    }

    return (int) get_comments($args);
}

/**
 * Registers the "Comentarios" moderation page for admins and providers (native `read` cap).
 */
add_action('admin_menu', function () {
    $user = wp_get_current_user();
    if (!$user || $user->ID < 1) {
        return;
    }

    $config   = mp_comments_get_config();
    $is_admin = current_user_can('manage_options');
    $is_prov  = in_array($config['provider_role'], (array) $user->roles, true);

    if (!$is_admin && !$is_prov) {
        return;
    }

    $pending = mp_comments_count_pending_for_user();
    $label   = 'Comentarios';
    if ($pending > 0) {
        $label .= ' <span class="awaiting-mod count-' . (int) $pending . '"><span class="pending-count">' . (int) $pending . '</span></span>';
    }

    add_menu_page(
        'Comentarios de Perfil',
        $label,
        'read',
        'mp-provider-comments',
        'mp_comments_render_admin_page',
        'dashicons-admin-comments',
        26
    );
});

/**
 * Handles approve / hold / delete / reply moderation actions with strict ownership checks.
 */
function mp_comments_handle_admin_actions() {
    if (empty($_POST['mp_comments_action'])) {
        return null;
    }

    check_admin_referer('mp_comments_moderate');

    $config     = mp_comments_get_config();
    $action     = sanitize_key((string) $_POST['mp_comments_action']);
    $comment_id = isset($_POST['comment_id']) ? absint($_POST['comment_id']) : 0;

    if ($comment_id < 1) {
        return array('type' => 'error', 'text' => 'Comentario inválido.');
    }

    $comment = get_comment($comment_id);
    if (!$comment || $comment->comment_type !== $config['comment_type']) {
        return array('type' => 'error', 'text' => 'No se encontró el comentario.');
    }

    $provider_id = (int) get_comment_meta($comment_id, 'provider_id', true);
    if (!mp_comments_user_can_moderate($provider_id)) {
        return array('type' => 'error', 'text' => 'No tienes permisos para moderar este comentario.');
    }

    switch ($action) {
        case 'approve':
            wp_set_comment_status($comment_id, 'approve');
            return array('type' => 'success', 'text' => 'Comentario aprobado y visible en el perfil.');

        case 'hold':
            wp_set_comment_status($comment_id, 'hold');
            return array('type' => 'success', 'text' => 'Comentario movido a pendientes.');

        case 'delete':
            wp_delete_comment($comment_id, true);
            return array('type' => 'success', 'text' => 'Comentario eliminado definitivamente.');

        case 'reply':
            $reply_text = isset($_POST['reply_content'])
                ? sanitize_textarea_field(wp_strip_all_tags((string) wp_unslash($_POST['reply_content'])))
                : '';

            if (strlen($reply_text) < 2) {
                return array('type' => 'error', 'text' => 'La respuesta no puede estar vacía.');
            }

            $parent_depth = mp_comments_get_depth($comment_id);
            if ($parent_depth >= ((int) $config['max_depth'] - 1)) {
                return array('type' => 'error', 'text' => 'Este comentario ya está en el nivel máximo de respuestas (4 niveles).');
            }

            $provider = get_user_by('id', $provider_id);
            if (!$provider) {
                return array('type' => 'error', 'text' => 'No se encontró el perfil asociado.');
            }

            // Ensure parent comment is approved if provider replies to it
            if ((string) $comment->comment_approved !== '1') {
                wp_set_comment_status($comment_id, 'approve');
            }

            $reply_name = trim($provider->first_name . ' ' . $provider->last_name);
            if ($reply_name === '') {
                $reply_name = (string) $provider->display_name;
            }

            $reply_id = wp_insert_comment(array(
                'comment_post_ID'      => 0,
                'comment_author'       => $reply_name,
                'comment_author_email' => (string) $provider->user_email,
                'comment_content'      => $reply_text,
                'comment_type'         => $config['comment_type'],
                'comment_parent'       => $comment_id,
                'user_id'              => $provider_id,
                'comment_date'         => current_time('mysql'),
                'comment_date_gmt'     => current_time('mysql', 1),
                'comment_approved'     => '1',
            ));

            if (!$reply_id) {
                return array('type' => 'error', 'text' => 'No se pudo guardar la respuesta.');
            }

            add_comment_meta($reply_id, 'provider_id', $provider_id, true);
            add_comment_meta($reply_id, 'provider_slug', mp_comments_provider_slug($provider), true);

            return array('type' => 'success', 'text' => 'Respuesta publicada como la modelo.');

        default:
            return array('type' => 'error', 'text' => 'Acción desconocida.');
    }
}

/**
 * Renders the moderation table in WP Admin.
 */
function mp_comments_render_admin_page() {
    $config   = mp_comments_get_config();
    $is_admin = current_user_can('manage_options');
    $notice   = mp_comments_handle_admin_actions();

    $status_tab = isset($_GET['status_tab']) ? sanitize_key((string) $_GET['status_tab']) : 'hold';
    if (!in_array($status_tab, array('hold', 'approve', 'all'), true)) {
        $status_tab = 'hold';
    }

    $query_args = array(
        'type'    => $config['comment_type'],
        'status'  => $status_tab === 'all' ? array('hold', 'approve') : $status_tab,
        'orderby' => 'comment_date_gmt',
        'order'   => 'DESC',
        'number'  => 100,
    );

    if (!$is_admin) {
        $query_args['meta_query'] = array(
            array(
                'key'     => 'provider_id',
                'value'   => get_current_user_id(),
                'compare' => '=',
                'type'    => 'NUMERIC',
            ),
        );
    }

    $comments = get_comments($query_args);
    $base_url = admin_url('admin.php?page=mp-provider-comments');
    ?>
    <div class="wrap">
        <h1>Comentarios del perfil</h1>

        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
                <p><?php echo esc_html($notice['text']); ?></p>
            </div>
        <?php endif; ?>

        <ul class="subsubsub" style="margin-bottom: 12px;">
            <li>
                <a href="<?php echo esc_url(add_query_arg('status_tab', 'hold', $base_url)); ?>" class="<?php echo $status_tab === 'hold' ? 'current' : ''; ?>">Pendientes</a> |
            </li>
            <li>
                <a href="<?php echo esc_url(add_query_arg('status_tab', 'approve', $base_url)); ?>" class="<?php echo $status_tab === 'approve' ? 'current' : ''; ?>">Aprobados</a> |
            </li>
            <li>
                <a href="<?php echo esc_url(add_query_arg('status_tab', 'all', $base_url)); ?>" class="<?php echo $status_tab === 'all' ? 'current' : ''; ?>">Todos</a>
            </li>
        </ul>

        <table class="widefat striped" style="margin-top: 10px;">
            <thead>
                <tr>
                    <th style="width: 160px;">Autor</th>
                    <?php if ($is_admin) : ?>
                        <th style="width: 140px;">Modelo</th>
                    <?php endif; ?>
                    <th>Comentario</th>
                    <th style="width: 100px;">Estado</th>
                    <th style="width: 240px;">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($comments)) : ?>
                    <tr>
                        <td colspan="<?php echo $is_admin ? 5 : 4; ?>" style="padding: 18px; color: #646970;">
                            No hay comentarios en esta pestaña.
                        </td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($comments as $comment) :
                        $cid          = (int) $comment->comment_ID;
                        $pid          = (int) get_comment_meta($cid, 'provider_id', true);
                        $pslug        = (string) get_comment_meta($cid, 'provider_slug', true);
                        $is_approved  = ((string) $comment->comment_approved === '1');
                        $depth        = mp_comments_get_depth($cid);
                        $can_reply    = ($depth < ((int) $config['max_depth'] - 1));
                        $is_prov_post = ((int) $comment->user_id > 0 && (int) $comment->user_id === $pid);
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($comment->comment_author); ?></strong>
                                <?php if ($is_prov_post) : ?>
                                    <span style="display:inline-block;margin-left:4px;padding:1px 6px;border-radius:10px;background:#2271b1;color:#fff;font-size:11px;">Modelo</span>
                                <?php endif; ?>
                                <br>
                                <span style="color:#646970;font-size:12px;"><?php echo esc_html($comment->comment_author_email); ?></span>
                                <br>
                                <span style="color:#8c8f94;font-size:11px;">Nivel <?php echo (int) ($depth + 1); ?> / <?php echo (int) $config['max_depth']; ?></span>
                            </td>
                            <?php if ($is_admin) : ?>
                                <td>
                                    <?php echo esc_html($pslug !== '' ? $pslug : ('ID ' . $pid)); ?>
                                </td>
                            <?php endif; ?>
                            <td>
                                <div style="white-space: pre-wrap; margin-bottom: 6px;"><?php echo esc_html($comment->comment_content); ?></div>
                                <span style="color:#8c8f94;font-size:11px;"><?php echo esc_html($comment->comment_date); ?></span>

                                <?php if ($can_reply) : ?>
                                    <details style="margin-top: 8px;">
                                        <summary style="cursor:pointer;color:#2271b1;font-size:12px;">Responder como modelo</summary>
                                        <form method="post" style="margin-top: 6px;">
                                            <?php wp_nonce_field('mp_comments_moderate'); ?>
                                            <input type="hidden" name="mp_comments_action" value="reply">
                                            <input type="hidden" name="comment_id" value="<?php echo $cid; ?>">
                                            <textarea name="reply_content" rows="2" style="width:100%;max-width:460px;" placeholder="Escribe tu respuesta..."></textarea>
                                            <br>
                                            <button type="submit" class="button button-primary button-small" style="margin-top: 4px;">Publicar respuesta</button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($is_approved) : ?>
                                    <span style="color:#008a20;font-weight:600;">Aprobado</span>
                                <?php else : ?>
                                    <span style="color:#b26200;font-weight:600;">Pendiente</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <?php if (!$is_approved) : ?>
                                        <form method="post">
                                            <?php wp_nonce_field('mp_comments_moderate'); ?>
                                            <input type="hidden" name="mp_comments_action" value="approve">
                                            <input type="hidden" name="comment_id" value="<?php echo $cid; ?>">
                                            <button type="submit" class="button button-primary button-small">Aprobar</button>
                                        </form>
                                    <?php else : ?>
                                        <form method="post">
                                            <?php wp_nonce_field('mp_comments_moderate'); ?>
                                            <input type="hidden" name="mp_comments_action" value="hold">
                                            <input type="hidden" name="comment_id" value="<?php echo $cid; ?>">
                                            <button type="submit" class="button button-small">Ocultar</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" onsubmit="return confirm('¿Eliminar este comentario definitivamente?');">
                                        <?php wp_nonce_field('mp_comments_moderate'); ?>
                                        <input type="hidden" name="mp_comments_action" value="delete">
                                        <input type="hidden" name="comment_id" value="<?php echo $cid; ?>">
                                        <button type="submit" class="button button-link-delete button-small">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
