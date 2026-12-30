<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns HTML badge markup for a V°B° status.
 */
function mp_commerce_vb_badge_html($label, $status) {
    $status = $status !== '' ? $status : 'pending';
    if ($status === 'confirmed') {
        $text  = 'OK';
        $style = 'background:#dcfce7;color:#166534;border:1px solid #86efac;';
    } elseif ($status === 'disputed') {
        $text  = 'Reclamo';
        $style = 'background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;';
    } else {
        $text  = 'Pendiente';
        $style = 'background:#fef3c7;color:#92400e;border:1px solid #fcd34d;';
    }

    return sprintf(
        '<span style="display:inline-block;padding:2px 7px;margin:1px 0;border-radius:999px;font-size:11px;font-weight:600;%s">%s: %s</span>',
        $style,
        esc_html($label),
        esc_html($text)
    );
}

/**
 * Adds the "V°B° Servicio" column to classic and HPOS order lists.
 */
function mp_commerce_add_order_vb_column($columns) {
    $new_columns = array();
    $inserted    = false;

    foreach ($columns as $key => $label) {
        $new_columns[$key] = $label;
        if ($key === 'order_status') {
            $new_columns['mp_service_vb'] = 'V°B° Servicio';
            $inserted                     = true;
        }
    }

    if (!$inserted) {
        $new_columns['mp_service_vb'] = 'V°B° Servicio';
    }

    return $new_columns;
}
add_filter('manage_edit-shop_order_columns', 'mp_commerce_add_order_vb_column', 20);
add_filter('manage_woocommerce_page_wc-orders_columns', 'mp_commerce_add_order_vb_column', 20);

/**
 * Renders the "V°B° Servicio" column contents (privacy-scoped for non-admins).
 */
function mp_commerce_render_order_vb_column($column, $order_or_id) {
    if ($column !== 'mp_service_vb') {
        return;
    }

    $order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order(absint($order_or_id));
    if (!$order instanceof WC_Order) {
        return;
    }

    if ($order->get_meta('_mp_has_service', true) !== '1') {
        echo '<span style="color:#888;font-size:11px;">Solo contenido</span>';
        return;
    }

    $vendor_status   = (string) $order->get_meta('_mp_vb_vendor_status', true);
    $customer_status = (string) $order->get_meta('_mp_vb_customer_status', true);

    echo '<div style="display:flex;flex-direction:column;align-items:flex-start;gap:2px;">';
    echo mp_commerce_vb_badge_html('Modelo', $vendor_status);
    if (current_user_can('manage_options')) {
        echo mp_commerce_vb_badge_html('Cliente', $customer_status);
    }
    echo '</div>';
}
add_action('manage_shop_order_posts_custom_column', 'mp_commerce_render_order_vb_column', 20, 2);
add_action('manage_woocommerce_page_wc-orders_custom_column', 'mp_commerce_render_order_vb_column', 20, 2);

/**
 * Registers the order detail V°B° metabox on both classic and HPOS order edit screens.
 */
function mp_commerce_register_vb_metabox() {
    $screens = array('shop_order');
    if (function_exists('wc_get_page_screen_id')) {
        $hpos_screen = wc_get_page_screen_id('shop-order');
        if ($hpos_screen && !in_array($hpos_screen, $screens, true)) {
            $screens[] = $hpos_screen;
        }
    }

    foreach ($screens as $screen) {
        add_meta_box(
            'mp_service_vb_metabox',
            'V°B° y Confirmación de Servicio',
            'mp_commerce_render_vb_metabox',
            $screen,
            'side',
            'high'
        );
    }
}
add_action('add_meta_boxes', 'mp_commerce_register_vb_metabox');

/**
 * Renders one participant panel inside the metabox.
 */
function mp_commerce_render_vb_panel($order, $role, $title, $show_download) {
    $order_id    = (int) $order->get_id();
    $status      = (string) $order->get_meta('_mp_vb_' . $role . '_status', true);
    $resolved_at = (string) $order->get_meta('_mp_vb_' . $role . '_at', true);
    $note        = (string) $order->get_meta('_mp_vb_' . $role . '_note', true);
    $evidence    = $order->get_meta('_mp_vb_' . $role . '_evidence', true);

    echo '<div style="border:1px solid #dcdcde;border-radius:6px;padding:10px;margin-bottom:10px;background:#fff;">';
    echo '<div style="margin-bottom:6px;">' . mp_commerce_vb_badge_html($title, $status) . '</div>';

    if ($resolved_at !== '') {
        echo '<p style="margin:4px 0;font-size:11px;color:#555;">Fecha: ' . esc_html(wp_date('d/m/Y H:i', strtotime($resolved_at))) . '</p>';
    }

    if ($note !== '') {
        echo '<p style="margin:6px 0;padding:6px 8px;background:#fef2f2;border-left:3px solid #dc2626;font-size:12px;">' . esc_html($note) . '</p>';
    }

    if ($show_download && is_array($evidence) && !empty($evidence['file'])) {
        $download_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action'   => 'mp_commerce_download_evidence',
                    'order_id' => $order_id,
                    'role'     => $role,
                ),
                admin_url('admin-post.php')
            ),
            'mp_download_evidence_' . $order_id . '_' . $role
        );
        $file_label = !empty($evidence['originalName']) ? (string) $evidence['originalName'] : 'evidencia';
        echo '<p style="margin:6px 0 0;"><a class="button button-small" href="' . esc_url($download_url) . '">Descargar evidencia (' . esc_html($file_label) . ')</a></p>';
    }

    echo '</div>';
}

/**
 * Renders the V°B° metabox respecting cross-party privacy:
 * - Admins see both panels + private evidence download links + vendor confirm action.
 * - Providers see ONLY their own panel + confirm/report form.
 */
function mp_commerce_render_vb_metabox($post_or_order) {
    $order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order($post_or_order->ID);
    if (!$order instanceof WC_Order) {
        return;
    }

    if ($order->get_meta('_mp_has_service', true) !== '1') {
        echo '<p style="color:#666;font-size:12px;margin:0;">Esta orden no incluye un servicio presencial.</p>';
        return;
    }

    $order_id     = (int) $order->get_id();
    $provider_id  = absint($order->get_meta('_mp_service_provider_id', true));
    $is_admin     = current_user_can('manage_options');
    $is_provider  = ($provider_id > 0 && get_current_user_id() === $provider_id);

    if (!$is_admin && !$is_provider) {
        echo '<p style="color:#666;font-size:12px;margin:0;">Sin permisos para gestionar el V°B° de esta orden.</p>';
        return;
    }

    $service_label = (string) $order->get_meta('_mp_service_label', true);
    $provider_name = (string) $order->get_meta('_mp_service_provider_name', true);
    echo '<p style="margin:0 0 10px;font-size:12px;color:#444;"><strong>' . esc_html($provider_name !== '' ? $provider_name : 'Modelo') . '</strong> — ' . esc_html($service_label !== '' ? $service_label : 'Servicio') . '</p>';

    if ($is_admin) {
        mp_commerce_render_vb_panel($order, 'vendor', 'Modelo', true);
        mp_commerce_render_vb_panel($order, 'customer', 'Cliente', true);
    } else {
        mp_commerce_render_vb_panel($order, 'vendor', 'Tu estado', false);
    }

    $vendor_status = (string) $order->get_meta('_mp_vb_vendor_status', true);
    if ($vendor_status === '' || $vendor_status === 'pending') {
        $action_url = admin_url('admin-post.php');
        echo '<form method="post" action="' . esc_url($action_url) . '" enctype="multipart/form-data" style="margin-top:8px;">';
        echo '<input type="hidden" name="action" value="mp_commerce_vendor_vb" />';
        echo '<input type="hidden" name="order_id" value="' . esc_attr($order_id) . '" />';
        wp_nonce_field('mp_vendor_vb_' . $order_id, 'mp_vendor_vb_nonce');

        echo '<button type="submit" name="vb_decision" value="confirm" class="button button-primary" style="width:100%;margin-bottom:8px;">Confirmar servicio realizado</button>';

        echo '<details style="border-top:1px solid #dcdcde;padding-top:8px;">';
        echo '<summary style="cursor:pointer;font-size:12px;font-weight:600;color:#b91c1c;">Reportar incidencia</summary>';
        echo '<p style="margin:6px 0 4px;font-size:11px;color:#555;">Describe lo ocurrido (mín. 10 caracteres). Solo el administrador verá este reporte.</p>';
        echo '<textarea name="vb_note" rows="3" style="width:100%;font-size:12px;" placeholder="Ej: Cliente no se presentó..."></textarea>';
        echo '<p style="margin:6px 0 8px;font-size:11px;"><label>Evidencia opcional (máx. 10 MB):<br/><input type="file" name="vb_evidence" accept="image/*,audio/*,.pdf" style="max-width:100%;" /></label></p>';
        echo '<button type="submit" name="vb_decision" value="dispute" class="button" style="width:100%;color:#991b1b;border-color:#fca5a5;">Enviar reporte privado</button>';
        echo '</details>';
        echo '</form>';
    }

    if (isset($_GET['mp_vb_notice'])) {
        $notice = sanitize_key((string) $_GET['mp_vb_notice']);
        if ($notice === 'saved') {
            echo '<p style="margin:8px 0 0;color:#166534;font-size:12px;font-weight:600;">Estado guardado correctamente.</p>';
        } elseif ($notice === 'error') {
            $msg = isset($_GET['mp_vb_msg']) ? sanitize_text_field(rawurldecode((string) $_GET['mp_vb_msg'])) : 'No se pudo guardar el estado.';
            echo '<p style="margin:8px 0 0;color:#991b1b;font-size:12px;font-weight:600;">' . esc_html($msg) . '</p>';
        }
    }
}

/**
 * Handles the WP Admin vendor/admin V°B° confirmation or dispute submission.
 */
function mp_commerce_handle_vendor_vb_post() {
    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    if ($order_id < 1) {
        wp_die('Orden inválida.', 400);
    }

    if (!isset($_POST['mp_vendor_vb_nonce']) || !wp_verify_nonce((string) $_POST['mp_vendor_vb_nonce'], 'mp_vendor_vb_' . $order_id)) {
        wp_die('Nonce inválido.', 403);
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        wp_die('Orden no encontrada.', 404);
    }

    $provider_id = absint($order->get_meta('_mp_service_provider_id', true));
    $is_admin    = current_user_can('manage_options');
    $is_provider = ($provider_id > 0 && get_current_user_id() === $provider_id);

    if (!$is_admin && !$is_provider) {
        wp_die('No tienes permisos para actualizar esta orden.', 403);
    }

    $decision = isset($_POST['vb_decision']) ? sanitize_key((string) $_POST['vb_decision']) : '';
    $note     = isset($_POST['vb_note']) ? (string) wp_unslash($_POST['vb_note']) : '';
    $file     = isset($_FILES['vb_evidence']) ? $_FILES['vb_evidence'] : null;

    $actor  = $is_admin ? 'WP Admin (admin)' : 'WP Admin (modelo)';
    $result = mp_commerce_record_vb_decision($order, 'vendor', $decision, $note, $file, array(
        'actor' => $actor,
    ));

    $redirect_url = $order->get_edit_order_url();
    if (is_wp_error($result)) {
        $redirect_url = add_query_arg(
            array(
                'mp_vb_notice' => 'error',
                'mp_vb_msg'    => rawurlencode($result->get_error_message()),
            ),
            $redirect_url
        );
    } else {
        $redirect_url = add_query_arg('mp_vb_notice', 'saved', $redirect_url);
    }

    wp_safe_redirect($redirect_url);
    exit;
}
add_action('admin_post_mp_commerce_vendor_vb', 'mp_commerce_handle_vendor_vb_post');
