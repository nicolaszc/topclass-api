<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the Vendor Billing admin screen:
 * - For full admins when Site Config ("Plataforma") is active: submenu under Plataforma.
 * - Otherwise (e.g. future collaborator role with mp_manage_billing): standalone top-level menu.
 */
function mp_billing_register_admin_page() {
    $has_platform_menu = current_user_can('manage_options') && menu_page_url('mp-site-config', false) !== '';

    if ($has_platform_menu) {
        add_submenu_page(
            'mp-site-config',
            'Cobros Vendors',
            'Cobros Vendors',
            MP_BILLING_CAP,
            'mp-vendor-billing',
            'mp_billing_render_admin_page'
        );
    } else {
        add_menu_page(
            'Cobros Vendors',
            'Cobros Vendors',
            MP_BILLING_CAP,
            'mp-vendor-billing',
            'mp_billing_render_admin_page',
            'dashicons-money-alt',
            58
        );
    }
}
add_action('admin_menu', 'mp_billing_register_admin_page', 20);

/**
 * Helper to redirect back to the billing admin page with a notice flag.
 */
function mp_billing_admin_redirect($notice, $vendor_id = 0, $extra_msg = '') {
    $args = array(
        'page'      => 'mp-vendor-billing',
        'mp_notice' => sanitize_key((string) $notice),
    );
    if ($vendor_id > 0) {
        $args['vendor_id'] = absint($vendor_id);
    }
    if ($extra_msg !== '') {
        $args['mp_msg'] = rawurlencode($extra_msg);
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
}

/**
 * Handles saving global billing settings.
 */
function mp_billing_handle_save_settings() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para modificar esta configuración.', 403);
    }
    check_admin_referer('mp_billing_save_settings', 'mp_billing_settings_nonce');

    $raw       = isset($_POST['mp_billing']) && is_array($_POST['mp_billing']) ? $_POST['mp_billing'] : array();
    $sanitized = mp_billing_sanitize_settings($raw);
    update_option(MP_BILLING_OPTION_KEY, $sanitized, false);

    mp_billing_admin_redirect('settings_saved');
}
add_action('admin_post_mp_billing_save_settings', 'mp_billing_handle_save_settings');

/**
 * Handles saving individual vendor billing settings.
 */
function mp_billing_handle_save_vendor_profile() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para realizar esta acción.', 403);
    }
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_billing_vendor_profile_' . $vendor_id, 'mp_billing_vendor_nonce');

    if ($vendor_id < 1) {
        mp_billing_admin_redirect('error', 0, 'Vendor inválida.');
    }

    mp_billing_save_vendor_profile($vendor_id, array(
        'enabled'    => !empty($_POST['billing_enabled']),
        'start_date' => isset($_POST['start_date']) ? (string) wp_unslash($_POST['start_date']) : '',
        'custom_fee' => isset($_POST['custom_fee']) ? (string) wp_unslash($_POST['custom_fee']) : '',
    ));

    mp_billing_admin_redirect('vendor_saved', $vendor_id);
}
add_action('admin_post_mp_billing_save_vendor_profile', 'mp_billing_handle_save_vendor_profile');

/**
 * Handles updating the current cycle's base fee, late fee, and dynamic extras repeater.
 */
function mp_billing_handle_save_cycle_extras() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para realizar esta acción.', 403);
    }
    $cycle_id  = isset($_POST['cycle_id']) ? absint($_POST['cycle_id']) : 0;
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_billing_save_cycle_' . $cycle_id, 'mp_billing_cycle_nonce');

    $cycle = mp_billing_db_get_cycle($cycle_id);
    if (!$cycle) {
        mp_billing_admin_redirect('error', $vendor_id, 'Ciclo no encontrado.');
    }

    $cats      = mp_billing_get_extra_categories();
    $raw_cats  = isset($_POST['extra_category']) && is_array($_POST['extra_category']) ? $_POST['extra_category'] : array();
    $raw_lbls  = isset($_POST['extra_label']) && is_array($_POST['extra_label']) ? $_POST['extra_label'] : array();
    $raw_amts  = isset($_POST['extra_amount']) && is_array($_POST['extra_amount']) ? $_POST['extra_amount'] : array();
    $raw_rids  = isset($_POST['extra_recurring_id']) && is_array($_POST['extra_recurring_id']) ? $_POST['extra_recurring_id'] : array();
    $raw_insts = isset($_POST['extra_installment']) && is_array($_POST['extra_installment']) ? $_POST['extra_installment'] : array();

    $extras = array();
    $count  = max(count($raw_cats), count($raw_lbls), count($raw_amts));
    for ($i = 0; $i < $count; $i++) {
        $cat   = isset($raw_cats[$i]) ? sanitize_key((string) wp_unslash($raw_cats[$i])) : 'otro';
        $label = isset($raw_lbls[$i]) ? trim(sanitize_text_field((string) wp_unslash($raw_lbls[$i]))) : '';
        $amt   = isset($raw_amts[$i]) ? max(0, (int) preg_replace('/\D+/', '', (string) wp_unslash($raw_amts[$i]))) : 0;

        if (!isset($cats[$cat])) {
            $cat = 'otro';
        }
        if ($label === '' && $amt <= 0) {
            continue;
        }
        $item = array(
            'category' => $cat,
            'label'    => $label !== '' ? $label : $cats[$cat],
            'amount'   => $amt,
        );
        if (!empty($raw_rids[$i])) {
            $item['recurring_id'] = absint($raw_rids[$i]);
        }
        if (!empty($raw_insts[$i])) {
            $item['installment'] = sanitize_text_field((string) wp_unslash($raw_insts[$i]));
        }
        $extras[] = $item;
    }

    $fields = array(
        'extras_json' => wp_json_encode($extras),
    );
    if (isset($_POST['base_fee'])) {
        $fields['base_fee'] = max(0, (int) preg_replace('/\D+/', '', (string) wp_unslash($_POST['base_fee'])));
    }
    if (!empty($_POST['waive_late_fee'])) {
        $fields['late_fee'] = 0;
    }

    mp_billing_db_update_cycle($cycle_id, $fields);
    mp_billing_recalculate_cycle($cycle_id);

    mp_billing_admin_redirect('cycle_saved', $vendor_id);
}
add_action('admin_post_mp_billing_save_cycle_extras', 'mp_billing_handle_save_cycle_extras');

/**
 * Handles adding a new recurring / installment extra charge plan for a vendor.
 */
function mp_billing_handle_add_recurring() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para realizar esta acción.', 403);
    }
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    $cycle_id  = isset($_POST['cycle_id']) ? absint($_POST['cycle_id']) : 0;
    check_admin_referer('mp_billing_add_recurring_' . $vendor_id, 'mp_billing_recurring_nonce');

    $cats   = mp_billing_get_extra_categories();
    $cat    = isset($_POST['rec_category']) ? sanitize_key((string) wp_unslash($_POST['rec_category'])) : 'otro';
    $label  = isset($_POST['rec_label']) ? trim(sanitize_text_field((string) wp_unslash($_POST['rec_label']))) : '';
    $amount = isset($_POST['rec_amount']) ? max(0, (int) preg_replace('/\D+/', '', (string) wp_unslash($_POST['rec_amount']))) : 0;
    $total  = isset($_POST['rec_installments']) ? max(1, min(120, absint($_POST['rec_installments']))) : 1;
    $apply  = !empty($_POST['rec_apply_now']);

    if (!isset($cats[$cat])) {
        $cat = 'otro';
    }
    if ($label === '' || $amount <= 0) {
        mp_billing_admin_redirect('error', $vendor_id, 'Indica un concepto y un monto mayor a cero.');
    }

    $billed = 0;
    $active = 1;
    $rec_id = mp_billing_db_insert_recurring(array(
        'vendor_id'           => $vendor_id,
        'category'            => $cat,
        'label'               => $label,
        'amount'              => $amount,
        'installments_total'  => $total,
        'installments_billed' => $billed,
        'active'              => $active,
    ));

    if ($rec_id > 0 && $apply && $cycle_id > 0) {
        $cycle = mp_billing_db_get_cycle($cycle_id);
        if ($cycle && absint($cycle->vendor_id) === $vendor_id && !in_array($cycle->status, array('paid', 'waived'), true)) {
            $extras   = mp_billing_decode_extras($cycle->extras_json);
            $extras[] = array(
                'category'     => $cat,
                'label'        => $total > 1 ? sprintf('%s (Cuota 1/%d)', $label, $total) : $label,
                'amount'       => $amount,
                'recurring_id' => $rec_id,
                'installment'  => sprintf('1/%d', $total),
            );
            mp_billing_db_update_cycle($cycle->id, array('extras_json' => wp_json_encode($extras)));
            mp_billing_recalculate_cycle($cycle->id);

            mp_billing_db_update_recurring($rec_id, array(
                'installments_billed' => 1,
                'active'              => $total > 1 ? 1 : 0,
            ));
        }
    }

    mp_billing_admin_redirect('recurring_added', $vendor_id);
}
add_action('admin_post_mp_billing_add_recurring', 'mp_billing_handle_add_recurring');

/**
 * Handles deleting/deactivating a recurring extra charge plan.
 */
function mp_billing_handle_delete_recurring() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para realizar esta acción.', 403);
    }
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    $rec_id    = isset($_POST['recurring_id']) ? absint($_POST['recurring_id']) : 0;
    check_admin_referer('mp_billing_del_recurring_' . $rec_id, 'mp_billing_del_rec_nonce');

    mp_billing_db_delete_recurring($rec_id, $vendor_id);
    mp_billing_admin_redirect('recurring_deleted', $vendor_id);
}
add_action('admin_post_mp_billing_delete_recurring', 'mp_billing_handle_delete_recurring');

/**
 * Handles marking a cycle as paid/waived manually, or reopening it.
 */
function mp_billing_handle_cycle_action() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para realizar esta acción.', 403);
    }
    $cycle_id  = isset($_POST['cycle_id']) ? absint($_POST['cycle_id']) : 0;
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    $return_to = isset($_POST['return_to']) ? sanitize_key((string) $_POST['return_to']) : 'detail';
    $op        = isset($_POST['cycle_op']) ? sanitize_key((string) $_POST['cycle_op']) : '';
    check_admin_referer('mp_billing_cycle_action_' . $cycle_id, 'mp_billing_action_nonce');

    $redirect_vendor = ($return_to === 'overview') ? 0 : $vendor_id;

    if ($op === 'mark_paid') {
        $method = isset($_POST['payment_method']) ? sanitize_key((string) wp_unslash($_POST['payment_method'])) : 'transferencia';
        $notes  = isset($_POST['notes']) ? (string) wp_unslash($_POST['notes']) : '';
        $res    = mp_billing_mark_cycle_paid($cycle_id, $method, '', $notes, $method === 'condonado');
        if (is_wp_error($res)) {
            mp_billing_admin_redirect('error', $redirect_vendor, $res->get_error_message());
        }
        mp_billing_admin_redirect('marked_paid', $redirect_vendor);
    } elseif ($op === 'reopen') {
        mp_billing_reopen_cycle($cycle_id);
        mp_billing_admin_redirect('reopened', $redirect_vendor);
    } elseif ($op === 'defer') {
        $res = mp_billing_request_deferral($cycle_id, $vendor_id, 'admin');
        if (is_wp_error($res)) {
            mp_billing_admin_redirect('error', $redirect_vendor, $res->get_error_message());
        }
        mp_billing_admin_redirect('deferred', $redirect_vendor);
    }

    mp_billing_admin_redirect('error', $redirect_vendor, 'Acción inválida.');
}
add_action('admin_post_mp_billing_cycle_action', 'mp_billing_handle_cycle_action');

/**
 * Handles sending a message (Email) or opening a logged pre-filled WhatsApp link.
 */
function mp_billing_handle_send_message() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para realizar esta acción.', 403);
    }
    $vendor_id = isset($_REQUEST['vendor_id']) ? absint($_REQUEST['vendor_id']) : 0;
    $cycle_id  = isset($_REQUEST['cycle_id']) ? absint($_REQUEST['cycle_id']) : 0;
    $channel   = isset($_REQUEST['channel']) ? sanitize_key((string) $_REQUEST['channel']) : 'email';
    $tpl_id    = isset($_REQUEST['template_id']) ? absint($_REQUEST['template_id']) : 0;
    $return_to = isset($_REQUEST['return_to']) ? sanitize_key((string) $_REQUEST['return_to']) : 'detail';

    if (!isset($_REQUEST['mp_billing_msg_nonce']) || !wp_verify_nonce((string) $_REQUEST['mp_billing_msg_nonce'], 'mp_billing_send_msg_' . $vendor_id)) {
        wp_die('Nonce inválido.', 403);
    }

    $redirect_vendor = ($return_to === 'overview') ? 0 : $vendor_id;

    if (!function_exists('mp_messaging_send')) {
        mp_billing_admin_redirect('error', $redirect_vendor, 'El plugin Messaging & Templates no está activo.');
    }

    $cycle = $cycle_id > 0 ? mp_billing_db_get_cycle($cycle_id) : mp_billing_ensure_current_cycle($vendor_id);
    if (!$cycle) {
        mp_billing_admin_redirect('error', $redirect_vendor, 'Ciclo de cobro no encontrado.');
    }

    if ($tpl_id < 1) {
        $trigger = ($cycle->status === 'overdue') ? 'payment_overdue' : (($cycle->status === 'paid') ? 'payment_confirmed' : 'payment_reminder');
        $tpl_id  = mp_billing_resolve_template_id($trigger);
    }
    if ($tpl_id < 1) {
        mp_billing_admin_redirect('error', $redirect_vendor, 'No hay plantilla configurada para este mensaje.');
    }

    $vars    = mp_billing_build_template_vars($vendor_id, $cycle);
    $context = array(
        'context_module' => 'billing',
        'context_ref'    => 'cycle_' . (int) $cycle->id . '_manual_' . $channel,
        'manual_logged'  => ($channel === 'whatsapp' || $channel === 'telegram'),
    );

    $res = mp_messaging_send($tpl_id, $vendor_id, $channel, $vars, $context);
    if (!$res['ok']) {
        mp_billing_admin_redirect('error', $redirect_vendor, $res['error']);
    }

    if ($channel === 'whatsapp' && !empty($res['wa_url'])) {
        wp_redirect($res['wa_url']);
        exit;
    }

    mp_billing_admin_redirect('msg_sent', $redirect_vendor);
}
add_action('admin_post_mp_billing_send_message', 'mp_billing_handle_send_message');

/**
 * Renders status badge HTML for billing cycles.
 */
function mp_billing_render_status_badge($status) {
    $meta = mp_billing_get_status_meta($status);
    return sprintf(
        '<span style="display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:%s;color:%s;border:1px solid %s;">%s %s</span>',
        esc_attr($meta['bg']),
        esc_attr($meta['color']),
        esc_attr($meta['border']),
        esc_html($meta['icon']),
        esc_html($meta['label'])
    );
}

/**
 * Prints admin notice banner based on query param.
 */
function mp_billing_render_notice() {
    if (empty($_GET['mp_notice'])) {
        return;
    }
    $code = sanitize_key((string) $_GET['mp_notice']);
    $msg  = isset($_GET['mp_msg']) ? sanitize_text_field(rawurldecode((string) $_GET['mp_msg'])) : '';

    $messages = array(
        'settings_saved'    => array('success', 'Configuración global de cobros guardada.'),
        'vendor_saved'      => array('success', 'Configuración individual de la vendor guardada.'),
        'cycle_saved'       => array('success', 'Ciclo y costos adicionales actualizados.'),
        'recurring_added'   => array('success', 'Costo en cuotas registrado correctamente.'),
        'recurring_deleted' => array('success', 'Plan en cuotas eliminado.'),
        'marked_paid'       => array('success', 'Ciclo marcado como pagado/condonado.'),
        'reopened'          => array('success', 'Ciclo reabierto correctamente.'),
        'deferred'          => array('success', 'Aplazamiento aplicado con la multa correspondiente.'),
        'msg_sent'          => array('success', 'Mensaje enviado y registrado en el historial.'),
        'error'             => array('error', $msg !== '' ? $msg : 'Ocurrió un error al procesar la acción.'),
    );

    if (!isset($messages[$code])) {
        return;
    }
    list($type, $text) = $messages[$code];
    $class             = $type === 'error' ? 'notice-error' : 'notice-success';
    echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
}

/**
 * Main router for the Vendor Billing admin page.
 */
function mp_billing_render_admin_page() {
    if (!mp_billing_current_user_can()) {
        wp_die('No tienes permisos para acceder a esta sección.', 403);
    }

    $vendor_id = isset($_GET['vendor_id']) ? absint($_GET['vendor_id']) : 0;
    echo '<div class="wrap">';
    mp_billing_render_notice();

    if ($vendor_id > 0) {
        mp_billing_render_vendor_detail($vendor_id);
    } else {
        mp_billing_render_overview();
    }

    echo '</div>';
}

/**
 * Renders a <select> dropdown of tc-messaging templates.
 */
function mp_billing_render_template_select($name, $selected_id, $empty_label = '— Automático según uso —') {
    $templates = function_exists('mp_messaging_get_templates') ? mp_messaging_get_templates(array('limit' => 200)) : array();
    echo '<select name="' . esc_attr($name) . '" style="min-width:220px;">';
    echo '<option value="0">' . esc_html($empty_label) . '</option>';
    foreach ($templates as $tpl) {
        printf(
            '<option value="%d" %s>%s</option>',
            (int) $tpl->ID,
            selected((int) $selected_id, (int) $tpl->ID, false),
            esc_html($tpl->post_title)
        );
    }
    echo '</select>';
}

/**
 * Renders the overview screen: global settings, KPIs, filters, and active vendors table.
 */
function mp_billing_render_overview() {
    $settings      = mp_billing_get_settings();
    $mp_configured = mp_billing_get_mp_access_token() !== '';
    $msg_active    = function_exists('mp_messaging_send');
    $filter        = isset($_GET['status_filter']) ? sanitize_key((string) $_GET['status_filter']) : 'all';

    $vendors = mp_billing_get_active_vendors();
    $rows    = array();

    $kpi_expected  = 0;
    $kpi_collected = 0;
    $kpi_pending   = 0;
    $kpi_overdue   = 0;

    foreach ($vendors as $vendor) {
        if (!$vendor instanceof WP_User) {
            continue;
        }
        $profile = mp_billing_get_vendor_profile($vendor->ID);
        $cycle   = $profile['enabled'] ? mp_billing_ensure_current_cycle($vendor->ID) : null;
        $last    = function_exists('mp_messaging_get_last_log_for_user')
            ? mp_messaging_get_last_log_for_user($vendor->ID, 'billing')
            : null;

        if ($cycle) {
            $amt = (int) $cycle->total_amount;
            $kpi_expected += $amt;
            if ($cycle->status === 'paid') {
                $kpi_collected += $amt;
            } elseif ($cycle->status === 'overdue') {
                $kpi_overdue += $amt;
            } elseif ($cycle->status !== 'waived') {
                $kpi_pending += $amt;
            }
        }

        if ($filter !== 'all') {
            if (!$cycle || $cycle->status !== $filter) {
                continue;
            }
        }

        $rows[] = array(
            'user'    => $vendor,
            'profile' => $profile,
            'cycle'   => $cycle,
            'last'    => $last,
        );
    }

    $base_url = admin_url('admin.php?page=mp-vendor-billing');
    ?>
    <h1 class="wp-heading-inline">Cobros Vendors</h1>
    <hr class="wp-header-end" />

    <details style="margin:14px 0;background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:12px 16px;">
        <summary style="cursor:pointer;font-weight:600;font-size:14px;">
            Configuración global
            <span style="margin-left:10px;font-weight:400;color:#555;">Fee base actual: <strong><?php echo esc_html(mp_billing_format_clp($settings['global_fee'])); ?></strong></span>
            <?php if ($mp_configured) : ?>
                <span style="margin-left:8px;padding:2px 8px;border-radius:999px;font-size:11px;background:#dcfce7;color:#166534;">Mercado Pago activo</span>
            <?php else : ?>
                <span style="margin-left:8px;padding:2px 8px;border-radius:999px;font-size:11px;background:#fef3c7;color:#92400e;">Falta MP_BILLING_ACCESS_TOKEN</span>
            <?php endif; ?>
        </summary>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:14px;">
            <input type="hidden" name="action" value="mp_billing_save_settings" />
            <?php wp_nonce_field('mp_billing_save_settings', 'mp_billing_settings_nonce'); ?>

            <table class="form-table" style="margin-top:0;">
                <tr>
                    <th scope="row"><label for="mp_global_fee">Fee mensual global (CLP)</label></th>
                    <td><input type="number" min="0" step="100" id="mp_global_fee" name="mp_billing[global_fee]" value="<?php echo esc_attr($settings['global_fee']); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="mp_reminder_days">Días antes para recordatorio</label></th>
                    <td><input type="number" min="1" max="15" id="mp_reminder_days" name="mp_billing[reminder_days_before]" value="<?php echo esc_attr($settings['reminder_days_before']); ?>" class="small-text" /> días antes del vencimiento</td>
                </tr>
                <tr>
                    <th scope="row">Aplazamiento y multa simbólica</th>
                    <td>
                        <input type="number" min="1" max="15" name="mp_billing[defer_days]" value="<?php echo esc_attr($settings['defer_days']); ?>" class="small-text" /> días extra &nbsp;|&nbsp;
                        Multa: <input type="number" min="0" step="100" name="mp_billing[defer_fee]" value="<?php echo esc_attr($settings['defer_fee']); ?>" class="small-text" style="width:110px;" /> CLP
                    </td>
                </tr>
                <tr>
                    <th scope="row">Emails automáticos (cron diario)</th>
                    <td>
                        <label>
                            <input type="checkbox" name="mp_billing[auto_email_enabled]" value="1" <?php checked(!empty($settings['auto_email_enabled'])); ?> />
                            Enviar recordatorios y avisos de cuenta vencida automáticamente por Email (SMTP)
                        </label>
                    </td>
                </tr>
                <?php if ($msg_active) : ?>
                    <tr>
                        <th scope="row">Plantilla: Recordatorio previo</th>
                        <td><?php mp_billing_render_template_select('mp_billing[reminder_template_id]', $settings['reminder_template_id']); ?></td>
                    </tr>
                    <tr>
                        <th scope="row">Plantilla: Cuenta vencida</th>
                        <td><?php mp_billing_render_template_select('mp_billing[overdue_template_id]', $settings['overdue_template_id']); ?></td>
                    </tr>
                    <tr>
                        <th scope="row">Plantilla: Confirmación de pago</th>
                        <td><?php mp_billing_render_template_select('mp_billing[confirmed_template_id]', $settings['confirmed_template_id']); ?></td>
                    </tr>
                    <tr>
                        <th scope="row">Plantilla: Aplazamiento</th>
                        <td><?php mp_billing_render_template_select('mp_billing[deferred_template_id]', $settings['deferred_template_id']); ?></td>
                    </tr>
                <?php else : ?>
                    <tr>
                        <th scope="row">Plantillas de mensajes</th>
                        <td><span style="color:#92400e;">Activa el plugin <strong>Messaging &amp; Templates</strong> para seleccionar plantillas.</span></td>
                    </tr>
                <?php endif; ?>
            </table>

            <p class="submit" style="margin-bottom:0;padding-bottom:0;">
                <button type="submit" class="button button-primary">Guardar configuración global</button>
            </p>
        </form>
    </details>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:16px 0;">
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Esperado (ciclos activos)</div>
            <div style="font-size:20px;font-weight:700;margin-top:4px;"><?php echo esc_html(mp_billing_format_clp($kpi_expected)); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #16a34a;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Recaudado</div>
            <div style="font-size:20px;font-weight:700;margin-top:4px;color:#166534;"><?php echo esc_html(mp_billing_format_clp($kpi_collected)); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #d97706;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Pendiente / Próximo / Aplazado</div>
            <div style="font-size:20px;font-weight:700;margin-top:4px;color:#92400e;"><?php echo esc_html(mp_billing_format_clp($kpi_pending)); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #dc2626;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Vencido</div>
            <div style="font-size:20px;font-weight:700;margin-top:4px;color:#991b1b;"><?php echo esc_html(mp_billing_format_clp($kpi_overdue)); ?></div>
        </div>
    </div>

    <ul class="subsubsub" style="margin-bottom:10px;">
        <?php
        $filters = array(
            'all'      => 'Todas',
            'paid'     => 'Al día',
            'due'      => 'Próximas',
            'deferred' => 'Aplazadas',
            'overdue'  => 'Vencidas',
            'upcoming' => 'Pendientes',
        );
        $i = 0;
        $total_f = count($filters);
        foreach ($filters as $f_key => $f_label) :
            $i++;
            $url = add_query_arg('status_filter', $f_key, $base_url);
            $cls = $filter === $f_key ? 'current' : '';
            echo '<li><a href="' . esc_url($url) . '" class="' . esc_attr($cls) . '">' . esc_html($f_label) . '</a>' . ($i < $total_f ? ' | ' : '') . '</li>';
        endforeach;
        ?>
    </ul>

    <table class="widefat" style="border-radius:6px;overflow:hidden;">
        <thead>
            <tr>
                <th>Vendor</th>
                <th style="width:110px;">Estado</th>
                <th style="width:130px;">Vencimiento</th>
                <th>Desglose</th>
                <th style="width:120px;">Total</th>
                <th style="width:180px;">Último mensaje</th>
                <th style="width:220px;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)) : ?>
                <tr>
                    <td colspan="7" style="text-align:center;color:#666;padding:20px;">No hay vendors para mostrar con este filtro.</td>
                </tr>
            <?php else : ?>
                <?php foreach ($rows as $entry) :
                    $user       = $entry['user'];
                    $profile    = $entry['profile'];
                    $cycle      = $entry['cycle'];
                    $last       = $entry['last'];
                    $name       = mp_billing_get_vendor_display_name($user);
                    $detail_url = add_query_arg('vendor_id', (int) $user->ID, $base_url);
                    $meta       = $cycle ? mp_billing_get_status_meta($cycle->status) : array('row_bg' => '#f9fafb');
                    ?>
                    <tr style="background:<?php echo esc_attr($meta['row_bg']); ?>;">
                        <td>
                            <strong><a href="<?php echo esc_url($detail_url); ?>"><?php echo esc_html($name); ?></a></strong>
                            <?php if (!$profile['enabled']) : ?>
                                <br /><small style="color:#666;">Cobro desactivado</small>
                            <?php endif; ?>
                            <?php if ($profile['custom_fee'] !== null) : ?>
                                <br /><small style="color:#1d4ed8;">Tarifa especial</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo $cycle ? mp_billing_render_status_badge($cycle->status) : '<span style="color:#888;">Inactivo</span>'; ?>
                        </td>
                        <td>
                            <?php if ($cycle) : ?>
                                <strong><?php echo esc_html(wp_date('d/m/Y', strtotime($cycle->due_date))); ?></strong>
                                <br /><small style="color:#666;">Día <?php echo (int) $profile['billing_day']; ?> · <?php echo esc_html($cycle->period); ?></small>
                            <?php else : ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($cycle) : ?>
                                <small>
                                    Base: <?php echo esc_html(mp_billing_format_clp($cycle->base_fee)); ?>
                                    <?php if ((int) $cycle->extras_total > 0) : ?>
                                        <br />Extras: <?php echo esc_html(mp_billing_format_clp($cycle->extras_total)); ?>
                                    <?php endif; ?>
                                    <?php if ((int) $cycle->late_fee > 0) : ?>
                                        <br /><span style="color:#9a3412;">Multa: <?php echo esc_html(mp_billing_format_clp($cycle->late_fee)); ?></span>
                                    <?php endif; ?>
                                </small>
                            <?php else : ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($cycle) : ?>
                                <strong><?php echo esc_html(mp_billing_format_clp($cycle->total_amount)); ?></strong>
                            <?php else : ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($last) : ?>
                                <small>
                                    <strong><?php echo esc_html(strtoupper($last->channel)); ?></strong> · <?php echo esc_html(wp_date('d/m H:i', strtotime($last->sent_at))); ?>
                                    <br /><span style="color:#555;"><?php echo esc_html($last->template_title); ?></span>
                                </small>
                            <?php else : ?>
                                <small style="color:#888;">Sin envíos</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center;">
                                <a href="<?php echo esc_url($detail_url); ?>" class="button button-small">Gestionar</a>
                                <?php if ($cycle && $msg_active) :
                                    $wa_action = wp_nonce_url(
                                        add_query_arg(array(
                                            'action'    => 'mp_billing_send_message',
                                            'vendor_id' => (int) $user->ID,
                                            'cycle_id'  => (int) $cycle->id,
                                            'channel'   => 'whatsapp',
                                            'return_to' => 'overview',
                                        ), admin_url('admin-post.php')),
                                        'mp_billing_send_msg_' . (int) $user->ID,
                                        'mp_billing_msg_nonce'
                                    );
                                    ?>
                                    <a href="<?php echo esc_url($wa_action); ?>" target="_blank" rel="noopener" class="button button-small" title="Abrir WhatsApp prellenado y registrar envío">WA</a>
                                <?php endif; ?>
                                <?php if ($cycle && !in_array($cycle->status, array('paid', 'waived'), true)) : ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('¿Marcar este ciclo como pagado (transferencia)?');">
                                        <input type="hidden" name="action" value="mp_billing_cycle_action" />
                                        <input type="hidden" name="cycle_id" value="<?php echo (int) $cycle->id; ?>" />
                                        <input type="hidden" name="vendor_id" value="<?php echo (int) $user->ID; ?>" />
                                        <input type="hidden" name="return_to" value="overview" />
                                        <input type="hidden" name="cycle_op" value="mark_paid" />
                                        <input type="hidden" name="payment_method" value="transferencia" />
                                        <?php wp_nonce_field('mp_billing_cycle_action_' . (int) $cycle->id, 'mp_billing_action_nonce'); ?>
                                        <button type="submit" class="button button-small button-primary">✓ Pagado</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <?php
}

/**
 * Renders the vendor detail screen: config, extras repeater, recurring installments, manual actions, history, and logs.
 */
function mp_billing_render_vendor_detail($vendor_id) {
    $user = get_user_by('id', $vendor_id);
    if (!$user instanceof WP_User) {
        echo '<p>Vendor no encontrada. <a href="' . esc_url(admin_url('admin.php?page=mp-vendor-billing')) . '">Volver al listado</a></p>';
        return;
    }

    $name       = mp_billing_get_vendor_display_name($user);
    $profile    = mp_billing_get_vendor_profile($vendor_id);
    $cycle      = mp_billing_ensure_current_cycle($vendor_id);
    $settings   = mp_billing_get_settings();
    $cats       = mp_billing_get_extra_categories();
    $methods    = mp_billing_get_payment_methods();
    $recurring  = mp_billing_db_get_recurring_for_vendor($vendor_id, false);
    $history    = mp_billing_db_get_vendor_cycles($vendor_id, 36);
    $logs       = function_exists('mp_messaging_get_logs') ? mp_messaging_get_logs(array('recipient_user_id' => $vendor_id, 'limit' => 30)) : array();
    $msg_active = function_exists('mp_messaging_send');
    $extras     = $cycle ? mp_billing_decode_extras($cycle->extras_json) : array();
    $phone      = function_exists('mp_messaging_get_user_phone') ? mp_messaging_get_user_phone($vendor_id) : '';
    ?>
    <p style="margin:6px 0 12px;">
        <a href="<?php echo esc_url(admin_url('admin.php?page=mp-vendor-billing')); ?>">&larr; Volver a Cobros Vendors</a>
    </p>

    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
        <h1 style="margin:0;padding:0;"><?php echo esc_html($name); ?></h1>
        <?php if ($cycle) { echo mp_billing_render_status_badge($cycle->status); } ?>
        <span style="color:#666;font-size:13px;">
            <?php echo esc_html($user->user_email); ?>
            <?php if ($phone !== '') : ?> · <?php echo esc_html($phone); ?><?php endif; ?>
        </span>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-bottom:18px;">
        <!-- Individual config -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;">
            <h2 style="margin:0 0 12px;font-size:15px;">Configuración individual</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="mp_billing_save_vendor_profile" />
                <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
                <?php wp_nonce_field('mp_billing_vendor_profile_' . $vendor_id, 'mp_billing_vendor_nonce'); ?>

                <p>
                    <label>
                        <input type="checkbox" name="billing_enabled" value="1" <?php checked($profile['enabled']); ?> />
                        Cobro mensual activo para esta vendor
                    </label>
                </p>
                <p>
                    <label style="font-weight:600;display:block;margin-bottom:4px;">Fecha inicio / primer pago</label>
                    <input type="date" name="start_date" value="<?php echo esc_attr($profile['start_date']); ?>" />
                    <br /><small style="color:#666;">Día de cobro mensual anclado: <strong>día <?php echo (int) $profile['billing_day']; ?></strong></small>
                </p>
                <p>
                    <label style="font-weight:600;display:block;margin-bottom:4px;">Fee personalizado (CLP)</label>
                    <input type="number" min="0" step="100" name="custom_fee" value="<?php echo $profile['custom_fee'] !== null ? esc_attr($profile['custom_fee']) : ''; ?>" placeholder="Vacío = hereda global (<?php echo esc_attr(mp_billing_format_clp($settings['global_fee'])); ?>)" style="width:100%;" />
                </p>
                <button type="submit" class="button button-primary">Guardar configuración</button>
            </form>
        </div>

        <!-- Cycle actions & manual messaging -->
        <?php if ($cycle) : ?>
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;">
            <h2 style="margin:0 0 12px;font-size:15px;">Acciones del ciclo <?php echo esc_html($cycle->period); ?></h2>
            <p style="margin:0 0 10px;font-size:13px;">
                Vencimiento: <strong><?php echo esc_html(wp_date('d/m/Y', strtotime($cycle->due_date))); ?></strong>
                <?php if ($cycle->original_due_date !== $cycle->due_date) : ?>
                    <small style="color:#9a3412;">(Original: <?php echo esc_html(wp_date('d/m/Y', strtotime($cycle->original_due_date))); ?>)</small>
                <?php endif; ?>
                <br />Total vigente: <strong style="font-size:16px;"><?php echo esc_html(mp_billing_format_clp($cycle->total_amount)); ?></strong>
            </p>

            <?php if (!in_array($cycle->status, array('paid', 'waived'), true)) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="border-top:1px solid #eee;padding-top:10px;margin-top:10px;">
                    <input type="hidden" name="action" value="mp_billing_cycle_action" />
                    <input type="hidden" name="cycle_id" value="<?php echo (int) $cycle->id; ?>" />
                    <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
                    <input type="hidden" name="cycle_op" value="mark_paid" />
                    <?php wp_nonce_field('mp_billing_cycle_action_' . (int) $cycle->id, 'mp_billing_action_nonce'); ?>

                    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                        <select name="payment_method">
                            <?php foreach ($methods as $m_key => $m_label) : ?>
                                <option value="<?php echo esc_attr($m_key); ?>" <?php selected($m_key, 'transferencia'); ?>><?php echo esc_html($m_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="notes" placeholder="Nota opcional (ej: comprobante)" style="flex:1;min-width:140px;" />
                    </div>
                    <button type="submit" class="button button-primary">Marcar pagado / registrado</button>
                </form>

                <?php if (empty($cycle->deferred_at)) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:8px;" onsubmit="return confirm('¿Aplicar aplazamiento de +<?php echo (int) $settings['defer_days']; ?> días con multa de <?php echo esc_attr(mp_billing_format_clp($settings['defer_fee'])); ?>?');">
                        <input type="hidden" name="action" value="mp_billing_cycle_action" />
                        <input type="hidden" name="cycle_id" value="<?php echo (int) $cycle->id; ?>" />
                        <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
                        <input type="hidden" name="cycle_op" value="defer" />
                        <?php wp_nonce_field('mp_billing_cycle_action_' . (int) $cycle->id, 'mp_billing_action_nonce'); ?>
                        <button type="submit" class="button">Aplicar aplazamiento (+<?php echo (int) $settings['defer_days']; ?> días)</button>
                    </form>
                <?php endif; ?>
            <?php else : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="border-top:1px solid #eee;padding-top:10px;" onsubmit="return confirm('¿Reabrir este ciclo como pendiente?');">
                    <input type="hidden" name="action" value="mp_billing_cycle_action" />
                    <input type="hidden" name="cycle_id" value="<?php echo (int) $cycle->id; ?>" />
                    <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
                    <input type="hidden" name="cycle_op" value="reopen" />
                    <?php wp_nonce_field('mp_billing_cycle_action_' . (int) $cycle->id, 'mp_billing_action_nonce'); ?>
                    <button type="submit" class="button">Reabrir ciclo</button>
                </form>
            <?php endif; ?>

            <?php if ($msg_active) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="border-top:1px solid #eee;padding-top:10px;margin-top:12px;">
                    <input type="hidden" name="action" value="mp_billing_send_message" />
                    <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
                    <input type="hidden" name="cycle_id" value="<?php echo (int) $cycle->id; ?>" />
                    <?php wp_nonce_field('mp_billing_send_msg_' . $vendor_id, 'mp_billing_msg_nonce'); ?>

                    <label style="font-weight:600;display:block;margin-bottom:6px;">Enviar mensaje a la vendor</label>
                    <div style="margin-bottom:8px;">
                        <?php mp_billing_render_template_select('template_id', 0, '— Plantilla automática según estado —'); ?>
                    </div>
                    <button type="submit" name="channel" value="email" class="button">Enviar Email</button>
                    <button type="submit" name="channel" value="whatsapp" class="button" formtarget="_blank">Abrir WhatsApp</button>
                </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Cycle extras repeater -->
    <?php if ($cycle) : ?>
    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:18px;">
        <h2 style="margin:0 0 12px;font-size:15px;">Costos adicionales del ciclo <?php echo esc_html($cycle->period); ?></h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="mp_billing_save_cycle_extras" />
            <input type="hidden" name="cycle_id" value="<?php echo (int) $cycle->id; ?>" />
            <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
            <?php wp_nonce_field('mp_billing_save_cycle_' . (int) $cycle->id, 'mp_billing_cycle_nonce'); ?>

            <p style="margin-top:0;">
                <label style="font-weight:600;">Fee base de este ciclo (CLP): </label>
                <input type="number" min="0" step="100" name="base_fee" value="<?php echo esc_attr($cycle->base_fee); ?>" style="width:130px;" />
                <?php if ((int) $cycle->late_fee > 0) : ?>
                    &nbsp;|&nbsp; Multa aplicada: <strong style="color:#9a3412;"><?php echo esc_html(mp_billing_format_clp($cycle->late_fee)); ?></strong>
                    &nbsp;<label><input type="checkbox" name="waive_late_fee" value="1" /> Condonar multa</label>
                <?php endif; ?>
            </p>

            <table class="widefat striped" id="mp-extras-table" style="margin-bottom:10px;">
                <thead>
                    <tr>
                        <th style="width:180px;">Categoría</th>
                        <th>Concepto</th>
                        <th style="width:140px;">Monto (CLP)</th>
                        <th style="width:80px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-extras-rows">
                    <?php foreach ($extras as $item) : ?>
                        <tr>
                            <td>
                                <select name="extra_category[]" style="width:100%;">
                                    <?php foreach ($cats as $c_key => $c_label) : ?>
                                        <option value="<?php echo esc_attr($c_key); ?>" <?php selected($item['category'], $c_key); ?>><?php echo esc_html($c_label); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="text" name="extra_label[]" value="<?php echo esc_attr($item['label']); ?>" style="width:100%;" />
                                <input type="hidden" name="extra_recurring_id[]" value="<?php echo isset($item['recurring_id']) ? (int) $item['recurring_id'] : ''; ?>" />
                                <input type="hidden" name="extra_installment[]" value="<?php echo isset($item['installment']) ? esc_attr($item['installment']) : ''; ?>" />
                            </td>
                            <td><input type="number" min="0" step="100" name="extra_amount[]" value="<?php echo esc_attr($item['amount']); ?>" style="width:100%;" /></td>
                            <td style="text-align:center;"><button type="button" class="button button-small mp-remove-extra">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p style="margin:0;display:flex;gap:8px;align-items:center;">
                <button type="button" class="button" id="mp-add-extra">+ Agregar costo</button>
                <button type="submit" class="button button-primary">Guardar cambios del ciclo</button>
            </p>
        </form>
        <script>
        (function(){
            var tbody = document.getElementById('mp-extras-rows');
            var addBtn = document.getElementById('mp-add-extra');
            if (!tbody || !addBtn) return;
            var catsHtml = <?php
                $opts = '';
                foreach ($cats as $c_key => $c_label) {
                    $opts .= '<option value="' . esc_attr($c_key) . '">' . esc_html($c_label) . '</option>';
                }
                echo wp_json_encode($opts);
            ?>;
            addBtn.addEventListener('click', function(){
                var tr = document.createElement('tr');
                tr.innerHTML = '<td><select name="extra_category[]" style="width:100%;">' + catsHtml + '</select></td>'
                    + '<td><input type="text" name="extra_label[]" placeholder="Ej: Sesión de fotos estudio" style="width:100%;" /><input type="hidden" name="extra_recurring_id[]" value="" /><input type="hidden" name="extra_installment[]" value="" /></td>'
                    + '<td><input type="number" min="0" step="100" name="extra_amount[]" value="0" style="width:100%;" /></td>'
                    + '<td style="text-align:center;"><button type="button" class="button button-small mp-remove-extra">Quitar</button></td>';
                tbody.appendChild(tr);
            });
            tbody.addEventListener('click', function(e){
                if (e.target && e.target.classList.contains('mp-remove-extra')) {
                    var row = e.target.closest('tr');
                    if (row) row.remove();
                }
            });
        })();
        </script>
    </div>
    <?php endif; ?>

    <!-- Recurring / installment plans -->
    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:18px;">
        <h2 style="margin:0 0 10px;font-size:15px;">Costos en cuotas / recurrentes</h2>
        <p style="margin:0 0 12px;color:#555;font-size:13px;">Se agregan automáticamente a cada nuevo ciclo mensual hasta completar el total de cuotas.</p>

        <?php if (!empty($recurring)) : ?>
            <table class="widefat striped" style="margin-bottom:14px;">
                <thead>
                    <tr>
                        <th>Categoría</th>
                        <th>Concepto</th>
                        <th>Cuota mensual</th>
                        <th>Progreso</th>
                        <th>Estado</th>
                        <th style="width:90px;"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recurring as $rec) :
                        $cat_lbl = isset($cats[$rec->category]) ? $cats[$rec->category] : $rec->category;
                        ?>
                        <tr>
                            <td><?php echo esc_html($cat_lbl); ?></td>
                            <td><?php echo esc_html($rec->label); ?></td>
                            <td><?php echo esc_html(mp_billing_format_clp($rec->amount)); ?></td>
                            <td><?php echo (int) $rec->installments_billed; ?> / <?php echo (int) $rec->installments_total; ?></td>
                            <td><?php echo $rec->active ? '<span style="color:#166534;font-weight:600;">Activo</span>' : '<span style="color:#666;">Finalizado</span>'; ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('¿Eliminar este plan en cuotas?');">
                                    <input type="hidden" name="action" value="mp_billing_delete_recurring" />
                                    <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
                                    <input type="hidden" name="recurring_id" value="<?php echo (int) $rec->id; ?>" />
                                    <?php wp_nonce_field('mp_billing_del_recurring_' . (int) $rec->id, 'mp_billing_del_rec_nonce'); ?>
                                    <button type="submit" class="button button-small">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <input type="hidden" name="action" value="mp_billing_add_recurring" />
            <input type="hidden" name="vendor_id" value="<?php echo (int) $vendor_id; ?>" />
            <input type="hidden" name="cycle_id" value="<?php echo $cycle ? (int) $cycle->id : 0; ?>" />
            <?php wp_nonce_field('mp_billing_add_recurring_' . $vendor_id, 'mp_billing_recurring_nonce'); ?>

            <select name="rec_category">
                <?php foreach ($cats as $c_key => $c_label) : ?>
                    <option value="<?php echo esc_attr($c_key); ?>"><?php echo esc_html($c_label); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="rec_label" placeholder="Concepto (ej: Crédito cirugía)" required style="min-width:200px;" />
            <input type="number" min="100" step="100" name="rec_amount" placeholder="Monto cuota" required style="width:120px;" />
            <input type="number" min="1" max="120" name="rec_installments" value="6" title="Total de cuotas" style="width:70px;" /> cuotas
            <label><input type="checkbox" name="rec_apply_now" value="1" checked /> Cargar 1ª cuota ahora</label>
            <button type="submit" class="button">+ Crear plan</button>
        </form>
    </div>

    <!-- Payment history -->
    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:18px;">
        <h2 style="margin:0 0 12px;font-size:15px;">Histórico de pagos y ciclos</h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th>Periodo</th>
                    <th>Vencimiento</th>
                    <th>Base</th>
                    <th>Extras</th>
                    <th>Multa</th>
                    <th>Total</th>
                    <th>Estado</th>
                    <th>Pagado / Método</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($history)) : ?>
                    <tr><td colspan="8" style="text-align:center;color:#666;">Sin ciclos registrados.</td></tr>
                <?php else : ?>
                    <?php foreach ($history as $h) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($h->period); ?></strong></td>
                            <td><?php echo esc_html(wp_date('d/m/Y', strtotime($h->due_date))); ?></td>
                            <td><?php echo esc_html(mp_billing_format_clp($h->base_fee)); ?></td>
                            <td><?php echo esc_html(mp_billing_format_clp($h->extras_total)); ?></td>
                            <td><?php echo esc_html(mp_billing_format_clp($h->late_fee)); ?></td>
                            <td><strong><?php echo esc_html(mp_billing_format_clp($h->total_amount)); ?></strong></td>
                            <td><?php echo mp_billing_render_status_badge($h->status); ?></td>
                            <td>
                                <?php if (!empty($h->paid_at)) : ?>
                                    <?php echo esc_html(wp_date('d/m/Y H:i', strtotime($h->paid_at))); ?>
                                    <?php if (!empty($h->payment_method)) : ?>
                                        <br /><small style="color:#555;"><?php echo esc_html(ucfirst($h->payment_method)); ?><?php echo !empty($h->mp_payment_id) ? ' #' . esc_html($h->mp_payment_id) : ''; ?></small>
                                    <?php endif; ?>
                                <?php else : ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Messaging log -->
    <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;">
        <h2 style="margin:0 0 12px;font-size:15px;">Mensajes enviados a <?php echo esc_html($name); ?></h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th style="width:140px;">Fecha</th>
                    <th style="width:90px;">Canal</th>
                    <th>Plantilla</th>
                    <th style="width:130px;">Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)) : ?>
                    <tr><td colspan="4" style="text-align:center;color:#666;">Sin mensajes registrados para esta vendor.</td></tr>
                <?php else : ?>
                    <?php foreach ($logs as $log) : ?>
                        <tr>
                            <td><?php echo esc_html(wp_date('d/m/Y H:i', strtotime($log->sent_at))); ?></td>
                            <td><?php echo esc_html(strtoupper($log->channel)); ?></td>
                            <td><?php echo esc_html($log->template_title); ?></td>
                            <td><?php echo function_exists('mp_messaging_status_badge') ? mp_messaging_status_badge($log->status) : esc_html($log->status); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
