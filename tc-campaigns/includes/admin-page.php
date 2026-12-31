<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the top-level "Campañas" admin menu using granular mp_manage_campaigns capability.
 */
function mp_campaigns_register_admin_page() {
    add_menu_page(
        'Campañas',
        'Campañas',
        MP_CAMPAIGNS_CAP,
        'mp-campaigns',
        'mp_campaigns_render_admin_page',
        'dashicons-megaphone',
        60
    );
}
add_action('admin_menu', 'mp_campaigns_register_admin_page', 22);

/**
 * Redirect helper back to the campaigns admin screen.
 */
function mp_campaigns_admin_redirect($notice, $tab = 'campaigns', $msg = '', $extra = array()) {
    $args = array_merge(array(
        'page'      => 'mp-campaigns',
        'tab'       => sanitize_key((string) $tab),
        'mp_notice' => sanitize_key((string) $notice),
    ), $extra);
    if ($msg !== '') {
        $args['mp_msg'] = rawurlencode($msg);
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
}

/**
 * Handles creating or updating a campaign.
 */
function mp_campaigns_handle_save() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_save', 'mp_campaigns_nonce');

    $campaign_id = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
    $raw_ch      = isset($_POST['channels']) && is_array($_POST['channels']) ? $_POST['channels'] : array('x');
    $channels    = array_values(array_unique(array_map('sanitize_key', $raw_ch)));
    if (empty($channels)) {
        $channels = array('x');
    }

    $raw_times = isset($_POST['schedule_times']) && is_array($_POST['schedule_times']) ? $_POST['schedule_times'] : array();
    $times     = array();
    foreach ($raw_times as $t) {
        $t = trim((string) wp_unslash($t));
        if (preg_match('/^\d{2}:\d{2}$/', $t)) {
            $times[] = $t;
        }
    }
    if (empty($times)) {
        $times = array('09:00');
    }

    $seq_tpl  = isset($_POST['seq_template_id']) && is_array($_POST['seq_template_id']) ? $_POST['seq_template_id'] : array();
    $seq_kind = isset($_POST['seq_kind']) && is_array($_POST['seq_kind']) ? $_POST['seq_kind'] : array();
    $sequence = array();
    for ($i = 0; $i < count($seq_tpl); $i++) {
        $tid = absint($seq_tpl[$i]);
        if ($tid < 1) {
            continue;
        }
        $k = isset($seq_kind[$i]) && $seq_kind[$i] === 'generic' ? 'generic' : 'vendor';
        $sequence[] = array('template_id' => $tid, 'kind' => $k);
    }

    $saved_id = mp_campaigns_db_save(array(
        'name'                => isset($_POST['name']) ? (string) wp_unslash($_POST['name']) : '',
        'code'                => isset($_POST['code']) ? (string) wp_unslash($_POST['code']) : '',
        'campaign_type'       => isset($_POST['campaign_type']) ? (string) wp_unslash($_POST['campaign_type']) : 'broadcast_post',
        'channels_json'       => wp_json_encode($channels),
        'status'              => isset($_POST['status']) ? (string) wp_unslash($_POST['status']) : 'draft',
        'periodicity'         => isset($_POST['periodicity']) ? (string) wp_unslash($_POST['periodicity']) : 'daily',
        'interval_days'       => isset($_POST['interval_days']) ? absint($_POST['interval_days']) : 1,
        'posts_per_period'    => count($times),
        'schedule_times_json' => wp_json_encode($times),
        'sequence_json'       => wp_json_encode($sequence),
        'cycles_total'        => isset($_POST['cycles_total']) ? absint($_POST['cycles_total']) : 1,
        'utm_enabled'         => !empty($_POST['utm_enabled']),
        'is_paid'             => !empty($_POST['is_paid']),
        'price_clp'           => isset($_POST['price_clp']) ? (int) preg_replace('/\D+/', '', (string) wp_unslash($_POST['price_clp'])) : 0,
        'auto_bill_on_accept' => !empty($_POST['auto_bill_on_accept']),
        'optin_template_id'   => isset($_POST['optin_template_id']) ? absint($_POST['optin_template_id']) : 0,
    ), $campaign_id);

    mp_campaigns_admin_redirect('saved', 'campaigns', $saved_id > 0 ? 'Campaña guardada correctamente.' : 'No se pudo guardar la campaña.');
}
add_action('admin_post_mp_campaigns_save', 'mp_campaigns_handle_save');

/**
 * Handles campaign quick actions: activate, pause, run_now, delete.
 */
function mp_campaigns_handle_action() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    $campaign_id = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
    $op          = isset($_POST['camp_op']) ? sanitize_key((string) $_POST['camp_op']) : '';
    check_admin_referer('mp_campaigns_action_' . $campaign_id, 'mp_camp_action_nonce');

    if ($op === 'activate') {
        mp_campaigns_db_update($campaign_id, array('status' => 'active'));
        mp_campaigns_admin_redirect('updated', 'campaigns', 'Campaña activada.');
    } elseif ($op === 'pause') {
        mp_campaigns_db_update($campaign_id, array('status' => 'paused'));
        mp_campaigns_admin_redirect('updated', 'campaigns', 'Campaña pausada.');
    } elseif ($op === 'run_now') {
        $res = mp_campaigns_dispatch_slot($campaign_id, 'manual-' . current_time('Ymd-His'));
        mp_campaigns_admin_redirect($res['ok'] ? 'updated' : 'error', 'campaigns', $res['message']);
    } elseif ($op === 'delete') {
        mp_campaigns_db_delete($campaign_id);
        mp_campaigns_admin_redirect('updated', 'campaigns', 'Campaña eliminada.');
    }

    mp_campaigns_admin_redirect('error', 'campaigns', 'Acción inválida.');
}
add_action('admin_post_mp_campaigns_action', 'mp_campaigns_handle_action');

/**
 * Handles bulk vendor actions: set pending/active, assign/unassign to campaign.
 */
function mp_campaigns_handle_bulk_vendors() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_bulk_vendors', 'mp_bulk_nonce');

    $op         = isset($_POST['bulk_op']) ? sanitize_key((string) $_POST['bulk_op']) : '';
    $camp_id    = isset($_POST['target_campaign_id']) ? absint($_POST['target_campaign_id']) : 0;
    $vendor_ids = isset($_POST['vendor_ids']) && is_array($_POST['vendor_ids']) ? array_map('absint', $_POST['vendor_ids']) : array();
    $vendor_ids = array_values(array_filter($vendor_ids));

    if (empty($vendor_ids)) {
        mp_campaigns_admin_redirect('error', 'vendors', 'Selecciona al menos una vendor.');
    }

    if ($op === 'mark_pending') {
        foreach ($vendor_ids as $vid) {
            mp_campaigns_set_vendor_status($vid, 'pending');
        }
        mp_campaigns_admin_redirect('updated', 'vendors', sprintf('%d vendor(s) marcadas como Pendientes/Ocultas.', count($vendor_ids)));
    } elseif ($op === 'mark_active') {
        foreach ($vendor_ids as $vid) {
            mp_campaigns_set_vendor_status($vid, 'active');
        }
        mp_campaigns_admin_redirect('updated', 'vendors', sprintf('%d vendor(s) marcadas como Activas/Visibles.', count($vendor_ids)));
    } elseif ($op === 'assign_campaign') {
        if ($camp_id < 1) {
            mp_campaigns_admin_redirect('error', 'vendors', 'Elige una campaña destino.');
        }
        foreach ($vendor_ids as $vid) {
            mp_campaigns_db_assign_vendor($camp_id, $vid);
        }
        mp_campaigns_admin_redirect('updated', 'vendors', sprintf('%d vendor(s) asignadas a la campaña.', count($vendor_ids)), array('filter_campaign' => $camp_id));
    } elseif ($op === 'unassign_campaign') {
        if ($camp_id < 1) {
            mp_campaigns_admin_redirect('error', 'vendors', 'Elige una campaña para quitar.');
        }
        foreach ($vendor_ids as $vid) {
            mp_campaigns_db_unassign_vendor($camp_id, $vid);
        }
        mp_campaigns_admin_redirect('updated', 'vendors', sprintf('%d vendor(s) removidas de la campaña.', count($vendor_ids)), array('filter_campaign' => $camp_id));
    }

    mp_campaigns_admin_redirect('error', 'vendors', 'Acción masiva inválida.');
}
add_action('admin_post_mp_campaigns_bulk_vendors', 'mp_campaigns_handle_bulk_vendors');

/**
 * Handles charging an accepted paid campaign opt-in to tc-billing manually.
 */
function mp_campaigns_handle_charge_optin() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    $camp_id   = isset($_POST['campaign_id']) ? absint($_POST['campaign_id']) : 0;
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_campaigns_charge_' . $camp_id . '_' . $vendor_id, 'mp_charge_nonce');

    $res = mp_campaigns_charge_optin_to_billing($camp_id, $vendor_id);
    if (is_wp_error($res)) {
        mp_campaigns_admin_redirect('error', 'vendors', $res->get_error_message(), array('filter_campaign' => $camp_id));
    }

    mp_campaigns_admin_redirect('updated', 'vendors', 'Cargo de campaña agregado al ciclo de Cobros Vendors.', array('filter_campaign' => $camp_id));
}
add_action('admin_post_mp_campaigns_charge_optin', 'mp_campaigns_handle_charge_optin');

/**
 * Handles 1-to-1 outreach dispatch (Email real, or logged Telegram / WhatsApp redirect).
 */
function mp_campaigns_handle_outreach_send() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    $vendor_id = isset($_REQUEST['vendor_id']) ? absint($_REQUEST['vendor_id']) : 0;
    $camp_id   = isset($_REQUEST['campaign_id']) ? absint($_REQUEST['campaign_id']) : 0;
    $channel   = isset($_REQUEST['channel']) ? sanitize_key((string) $_REQUEST['channel']) : 'telegram';
    $tpl_id    = isset($_REQUEST['template_id']) ? absint($_REQUEST['template_id']) : 0;

    if (!isset($_REQUEST['mp_out_nonce']) || !wp_verify_nonce((string) $_REQUEST['mp_out_nonce'], 'mp_campaigns_outreach_' . $vendor_id)) {
        wp_die('Nonce inválido.', 403);
    }

    $campaign = $camp_id > 0 ? mp_campaigns_db_get($camp_id) : null;
    $cv_row   = ($camp_id > 0) ? mp_campaigns_db_get_vendor_row($camp_id, $vendor_id) : null;
    if ($camp_id > 0 && !$cv_row) {
        mp_campaigns_db_assign_vendor($camp_id, $vendor_id);
        $cv_row = mp_campaigns_db_get_vendor_row($camp_id, $vendor_id);
    }

    if ($tpl_id < 1 && $campaign && !empty($campaign->optin_template_id)) {
        $tpl_id = (int) $campaign->optin_template_id;
    }
    if ($tpl_id < 1 && function_exists('mp_messaging_get_template_by_trigger')) {
        $trig   = ($campaign && !empty($campaign->is_paid)) ? 'campaign_optin' : 'campaign_invite';
        $tpl_id = mp_messaging_get_template_by_trigger($trig);
    }
    if ($tpl_id < 1 || !function_exists('mp_messaging_send')) {
        mp_campaigns_admin_redirect('error', 'outreach', 'Configura una plantilla de invitación/opt-in en Mensajes primero.', array('campaign_id' => $camp_id));
    }

    $vars = mp_campaigns_build_vendor_vars($vendor_id, $campaign, $cv_row);
    $res  = mp_messaging_send($tpl_id, $vendor_id, $channel, $vars, array(
        'context_module' => 'campaigns',
        'context_ref'    => ($campaign ? $campaign->code : 'direct') . '_outreach_' . $channel,
        'manual_logged'  => ($channel === 'telegram' || $channel === 'whatsapp'),
    ));

    if (!$res['ok']) {
        mp_campaigns_admin_redirect('error', 'outreach', $res['error'], array('campaign_id' => $camp_id));
    }

    if ($cv_row && $cv_row->optin_status === 'none') {
        mp_campaigns_db_update_vendor_row($cv_row->id, array(
            'optin_status'       => 'invited',
            'last_dispatched_at' => current_time('mysql'),
        ));
    }

    if ($channel === 'telegram' && !empty($res['tg_url'])) {
        wp_redirect($res['tg_url']);
        exit;
    }
    if ($channel === 'whatsapp' && !empty($res['wa_url'])) {
        wp_redirect($res['wa_url']);
        exit;
    }

    mp_campaigns_admin_redirect('updated', 'outreach', 'Invitación enviada y registrada.', array('campaign_id' => $camp_id));
}
add_action('admin_post_mp_campaigns_outreach_send', 'mp_campaigns_handle_outreach_send');

/**
 * Renders flash admin notice.
 */
function mp_campaigns_render_notice() {
    if (empty($_GET['mp_notice'])) {
        return;
    }
    $code  = sanitize_key((string) $_GET['mp_notice']);
    $msg   = isset($_GET['mp_msg']) ? sanitize_text_field(rawurldecode((string) $_GET['mp_msg'])) : '';
    $class = ($code === 'error') ? 'notice-error' : 'notice-success';
    echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($msg !== '' ? $msg : 'Operación completada.') . '</p></div>';
}

/**
 * Main router for the Campaigns admin screen.
 */
function mp_campaigns_render_admin_page() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos para acceder a esta sección.', 403);
    }

    $tab      = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'campaigns';
    $base_url = admin_url('admin.php?page=mp-campaigns');
    if (!in_array($tab, array('campaigns', 'vendors', 'outreach', 'reports'), true)) {
        $tab = 'campaigns';
    }
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Campañas y Comunicaciones</h1>
        <hr class="wp-header-end" />
        <?php mp_campaigns_render_notice(); ?>

        <h2 class="nav-tab-wrapper" style="margin-bottom:16px;">
            <a href="<?php echo esc_url(add_query_arg('tab', 'campaigns', $base_url)); ?>" class="nav-tab <?php echo $tab === 'campaigns' ? 'nav-tab-active' : ''; ?>">Campañas</a>
            <a href="<?php echo esc_url(add_query_arg('tab', 'vendors', $base_url)); ?>" class="nav-tab <?php echo $tab === 'vendors' ? 'nav-tab-active' : ''; ?>">Audiencia y Vendors</a>
            <a href="<?php echo esc_url(add_query_arg('tab', 'outreach', $base_url)); ?>" class="nav-tab <?php echo $tab === 'outreach' ? 'nav-tab-active' : ''; ?>">Invitaciones (1 a 1)</a>
            <a href="<?php echo esc_url(add_query_arg('tab', 'reports', $base_url)); ?>" class="nav-tab <?php echo $tab === 'reports' ? 'nav-tab-active' : ''; ?>">Reportería</a>
        </h2>

        <?php
        if ($tab === 'vendors') {
            mp_campaigns_render_vendors_tab();
        } elseif ($tab === 'outreach') {
            mp_campaigns_render_outreach_tab();
        } elseif ($tab === 'reports') {
            mp_campaigns_render_reports_tab();
        } else {
            mp_campaigns_render_campaigns_tab();
        }
        ?>
    </div>
    <?php
}

/**
 * Tab 1: Campaign list & create/edit builder with dynamic times and rotation sequence.
 */
function mp_campaigns_render_campaigns_tab() {
    $campaigns = mp_campaigns_db_get_all();
    $edit_id   = isset($_GET['edit_id']) ? absint($_GET['edit_id']) : 0;
    $editing   = $edit_id > 0 ? mp_campaigns_db_get($edit_id) : null;
    $types     = mp_campaigns_get_types();
    $templates = function_exists('mp_messaging_get_templates') ? mp_messaging_get_templates(array('limit' => 200)) : array();

    $x_ok  = mp_campaigns_x_is_configured();
    $tg_ok = mp_campaigns_tg_channel_is_configured();

    $e_channels = $editing ? (json_decode((string) $editing->channels_json, true) ?: array('x')) : array('x');
    $e_times    = $editing ? (json_decode((string) $editing->schedule_times_json, true) ?: array('09:00')) : array('09:00', '18:00');
    $e_seq      = $editing ? (json_decode((string) $editing->sequence_json, true) ?: array()) : array();
    ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
        <span style="padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600;<?php echo $x_ok ? 'background:#dcfce7;color:#166534;' : 'background:#fef3c7;color:#92400e;'; ?>">
            X API v2: <?php echo $x_ok ? 'Conectada' : 'Faltan claves MP_X_* en wp-config.php'; ?>
        </span>
        <span style="padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600;<?php echo $tg_ok ? 'background:#dcfce7;color:#166534;' : 'background:#fef3c7;color:#92400e;'; ?>">
            Canal Telegram: <?php echo $tg_ok ? 'Conectado' : 'Falta MP_TG_CHANNEL_* (opcional)'; ?>
        </span>
    </div>

    <details <?php echo $editing || empty($campaigns) ? 'open' : ''; ?> style="margin-bottom:18px;background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:14px 16px;">
        <summary style="cursor:pointer;font-weight:700;font-size:14px;">
            <?php echo $editing ? ('Editando campaña: ' . esc_html($editing->name)) : '+ Crear nueva campaña'; ?>
        </summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:14px;">
            <input type="hidden" name="action" value="mp_campaigns_save" />
            <input type="hidden" name="campaign_id" value="<?php echo $editing ? (int) $editing->id : 0; ?>" />
            <?php wp_nonce_field('mp_campaigns_save', 'mp_campaigns_nonce'); ?>

            <table class="form-table" style="margin-top:0;">
                <tr>
                    <th scope="row">Nombre e identificador</th>
                    <td>
                        <input type="text" name="name" required value="<?php echo $editing ? esc_attr($editing->name) : ''; ?>" placeholder="Ej: Lanzamiento Enero X" class="regular-text" />
                        <input type="text" name="code" value="<?php echo $editing ? esc_attr($editing->code) : ''; ?>" placeholder="slug-opcional" style="width:160px;margin-left:6px;" />
                    </td>
                </tr>
                <tr>
                    <th scope="row">Tipo y estado</th>
                    <td>
                        <select name="campaign_type">
                            <?php foreach ($types as $tk => $tl) : ?>
                                <option value="<?php echo esc_attr($tk); ?>" <?php selected($editing ? $editing->campaign_type : 'broadcast_post', $tk); ?>><?php echo esc_html($tl); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="status" style="margin-left:8px;">
                            <option value="draft" <?php selected($editing ? $editing->status : 'draft', 'draft'); ?>>Borrador</option>
                            <option value="active" <?php selected($editing ? $editing->status : '', 'active'); ?>>Activa</option>
                            <option value="paused" <?php selected($editing ? $editing->status : '', 'paused'); ?>>Pausada</option>
                            <option value="completed" <?php selected($editing ? $editing->status : '', 'completed'); ?>>Finalizada</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Canales</th>
                    <td>
                        <label style="margin-right:14px;"><input type="checkbox" name="channels[]" value="x" <?php checked(in_array('x', $e_channels, true)); ?> /> X (Twitter)</label>
                        <label style="margin-right:14px;"><input type="checkbox" name="channels[]" value="telegram" <?php checked(in_array('telegram', $e_channels, true)); ?> /> Canal Telegram</label>
                        <label><input type="checkbox" name="utm_enabled" value="1" <?php checked(!$editing || !empty($editing->utm_enabled)); ?> /> Agregar UTM automático a links</label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Periodicidad y ciclos</th>
                    <td>
                        <select name="periodicity">
                            <option value="daily" <?php selected($editing ? $editing->periodicity : 'daily', 'daily'); ?>>Diaria</option>
                            <option value="every_n_days" <?php selected($editing ? $editing->periodicity : '', 'every_n_days'); ?>>Cada N días</option>
                            <option value="weekly" <?php selected($editing ? $editing->periodicity : '', 'weekly'); ?>>Semanal</option>
                        </select>
                        &nbsp; N días: <input type="number" min="1" max="90" name="interval_days" value="<?php echo $editing ? (int) $editing->interval_days : 1; ?>" class="small-text" />
                        &nbsp;|&nbsp; Ciclos totales: <input type="number" min="1" max="365" name="cycles_total" value="<?php echo $editing ? (int) $editing->cycles_total : 1; ?>" class="small-text" />
                    </td>
                </tr>
                <tr>
                    <th scope="row">Envíos por período y horarios</th>
                    <td>
                        <div style="margin-bottom:8px;">
                            Cantidad: <input type="number" min="1" max="12" id="mp_posts_per_period" value="<?php echo count($e_times); ?>" class="small-text" />
                            <small style="color:#666;">(al cambiar el número se generan los campos de hora)</small>
                        </div>
                        <div id="mp_schedule_times_wrap" style="display:flex;gap:8px;flex-wrap:wrap;">
                            <?php foreach ($e_times as $t) : ?>
                                <input type="time" name="schedule_times[]" value="<?php echo esc_attr($t); ?>" />
                            <?php endforeach; ?>
                        </div>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Secuencia rotativa de plantillas</th>
                    <td>
                        <p class="description" style="margin:0 0 8px;">Alterna posts de vendor y posts genéricos del sitio (ej: mañana vendor, tarde genérico).</p>
                        <div id="mp_seq_rows" style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px;">
                            <?php
                            $tpl_opts_html = '';
                            foreach ($templates as $tpl) {
                                $tpl_opts_html .= '<option value="' . (int) $tpl->ID . '">' . esc_html($tpl->post_title) . '</option>';
                            }
                            if (empty($e_seq)) {
                                $e_seq = array(array('template_id' => 0, 'kind' => 'vendor'));
                            }
                            foreach ($e_seq as $row) : ?>
                                <div class="mp-seq-row" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                    <select name="seq_kind[]">
                                        <option value="vendor" <?php selected($row['kind'] ?? 'vendor', 'vendor'); ?>>Post Vendor</option>
                                        <option value="generic" <?php selected($row['kind'] ?? '', 'generic'); ?>>Post Genérico</option>
                                    </select>
                                    <select name="seq_template_id[]" style="min-width:260px;">
                                        <option value="0">— Seleccionar plantilla —</option>
                                        <?php foreach ($templates as $tpl) : ?>
                                            <option value="<?php echo (int) $tpl->ID; ?>" <?php selected((int) ($row['template_id'] ?? 0), (int) $tpl->ID); ?>><?php echo esc_html($tpl->post_title); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="button button-small mp-remove-seq">Quitar</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="button button-small" id="mp_add_seq">+ Agregar paso a la rotación</button>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Campaña pagada (Opt-in Sí/No)</th>
                    <td>
                        <label><input type="checkbox" name="is_paid" value="1" <?php checked($editing && !empty($editing->is_paid)); ?> /> Es campaña pagada (solo publica vendors que aceptaron)</label><br />
                        <div style="margin-top:6px;display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
                            Precio CLP: <input type="number" min="0" step="100" name="price_clp" value="<?php echo $editing ? (int) $editing->price_clp : 0; ?>" style="width:120px;" />
                            <label><input type="checkbox" name="auto_bill_on_accept" value="1" <?php checked($editing && !empty($editing->auto_bill_on_accept)); ?> /> Cargar automático a Cobros Vendors al aceptar</label>
                        </div>
                        <div style="margin-top:6px;">
                            Plantilla de invitación / opt-in:
                            <select name="optin_template_id">
                                <option value="0">— Automática según uso —</option>
                                <?php foreach ($templates as $tpl) : ?>
                                    <option value="<?php echo (int) $tpl->ID; ?>" <?php selected($editing ? (int) $editing->optin_template_id : 0, (int) $tpl->ID); ?>><?php echo esc_html($tpl->post_title); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </td>
                </tr>
            </table>
            <p class="submit" style="margin:0;padding:0;">
                <button type="submit" class="button button-primary"><?php echo $editing ? 'Guardar cambios' : 'Crear campaña'; ?></button>
                <?php if ($editing) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=mp-campaigns')); ?>" class="button">Cancelar</a>
                <?php endif; ?>
            </p>
        </form>
        <script>
        (function(){
            var cntInput = document.getElementById('mp_posts_per_period');
            var wrap = document.getElementById('mp_schedule_times_wrap');
            if (cntInput && wrap) {
                cntInput.addEventListener('change', function(){
                    var n = Math.max(1, Math.min(12, parseInt(cntInput.value || '1', 10)));
                    var existing = Array.from(wrap.querySelectorAll('input[type="time"]')).map(function(i){ return i.value; });
                    wrap.innerHTML = '';
                    for (var i = 0; i < n; i++) {
                        var inp = document.createElement('input');
                        inp.type = 'time';
                        inp.name = 'schedule_times[]';
                        inp.value = existing[i] || (i === 0 ? '09:00' : (i === 1 ? '18:00' : '12:00'));
                        wrap.appendChild(inp);
                    }
                });
            }
            var seqWrap = document.getElementById('mp_seq_rows');
            var addSeq = document.getElementById('mp_add_seq');
            var tplOpts = <?php echo wp_json_encode($tpl_opts_html); ?>;
            if (seqWrap && addSeq) {
                addSeq.addEventListener('click', function(){
                    var div = document.createElement('div');
                    div.className = 'mp-seq-row';
                    div.style.cssText = 'display:flex;gap:8px;align-items:center;flex-wrap:wrap;';
                    div.innerHTML = '<select name="seq_kind[]"><option value="vendor">Post Vendor</option><option value="generic">Post Genérico</option></select>'
                        + '<select name="seq_template_id[]" style="min-width:260px;"><option value="0">— Seleccionar plantilla —</option>' + tplOpts + '</select>'
                        + '<button type="button" class="button button-small mp-remove-seq">Quitar</button>';
                    seqWrap.appendChild(div);
                });
                seqWrap.addEventListener('click', function(e){
                    if (e.target && e.target.classList.contains('mp-remove-seq')) {
                        var r = e.target.closest('.mp-seq-row');
                        if (r && seqWrap.querySelectorAll('.mp-seq-row').length > 1) r.remove();
                    }
                });
            }
        })();
        </script>
    </details>

    <table class="widefat striped">
        <thead>
            <tr>
                <th>Campaña</th>
                <th>Canales</th>
                <th>Estado</th>
                <th>Progreso</th>
                <th>Horarios</th>
                <th style="width:270px;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($campaigns)) : ?>
                <tr><td colspan="6" style="text-align:center;color:#666;padding:20px;">Aún no hay campañas creadas.</td></tr>
            <?php else : ?>
                <?php foreach ($campaigns as $c) :
                    $chs   = json_decode((string) $c->channels_json, true) ?: array();
                    $times = json_decode((string) $c->schedule_times_json, true) ?: array();
                    $v_cnt = count(mp_campaigns_db_get_vendors($c->id, true));
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($c->name); ?></strong> <code><?php echo esc_html($c->code); ?></code>
                            <br /><small style="color:#666;">
                                <?php echo esc_html($types[$c->campaign_type] ?? $c->campaign_type); ?>
                                <?php if (!empty($c->is_paid)) : ?> · <strong><?php echo esc_html(mp_campaigns_format_clp($c->price_clp)); ?></strong><?php endif; ?>
                            </small>
                        </td>
                        <td><?php echo esc_html(strtoupper(implode(', ', $chs))); ?></td>
                        <td><strong><?php echo esc_html(ucfirst($c->status)); ?></strong></td>
                        <td>
                            Ciclo <?php echo (int) $c->cycles_completed; ?>/<?php echo (int) $c->cycles_total; ?>
                            <br /><small style="color:#666;"><?php echo (int) $c->total_dispatches; ?> envío(s) · <?php echo (int) $v_cnt; ?> vendor(s)</small>
                        </td>
                        <td><small><?php echo esc_html(implode(', ', $times)); ?></small></td>
                        <td>
                            <div style="display:flex;gap:4px;flex-wrap:wrap;">
                                <a href="<?php echo esc_url(admin_url('admin.php?page=mp-campaigns&edit_id=' . (int) $c->id)); ?>" class="button button-small">Editar</a>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                    <input type="hidden" name="action" value="mp_campaigns_action" />
                                    <input type="hidden" name="campaign_id" value="<?php echo (int) $c->id; ?>" />
                                    <?php wp_nonce_field('mp_campaigns_action_' . (int) $c->id, 'mp_camp_action_nonce'); ?>
                                    <?php if ($c->status !== 'active') : ?>
                                        <button type="submit" name="camp_op" value="activate" class="button button-small button-primary">Activar</button>
                                    <?php else : ?>
                                        <button type="submit" name="camp_op" value="pause" class="button button-small">Pausar</button>
                                    <?php endif; ?>
                                    <button type="submit" name="camp_op" value="run_now" class="button button-small" onclick="return confirm('¿Publicar ahora el siguiente paso de la secuencia?');">Ejecutar 1</button>
                                    <button type="submit" name="camp_op" value="delete" class="button button-small" onclick="return confirm('¿Eliminar esta campaña?');">Borrar</button>
                                </form>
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
 * Tab 2: Vendor audience table with pre-selected checkboxes, onboarding flags, campaign assignment, and paid opt-in billing.
 */
function mp_campaigns_render_vendors_tab() {
    $campaigns       = mp_campaigns_db_get_all();
    $filter_campaign = isset($_GET['filter_campaign']) ? absint($_GET['filter_campaign']) : 0;
    $filter_status   = isset($_GET['filter_status']) ? sanitize_key((string) $_GET['filter_status']) : 'all';
    $vendors         = mp_campaigns_get_all_vendors();

    $camp_map = array();
    foreach ($campaigns as $c) {
        $camp_map[(int) $c->id] = $c;
    }
    ?>
    <form method="get" style="margin:0 0 12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input type="hidden" name="page" value="mp-campaigns" />
        <input type="hidden" name="tab" value="vendors" />
        <select name="filter_campaign">
            <option value="0">Todas las campañas</option>
            <?php foreach ($campaigns as $c) : ?>
                <option value="<?php echo (int) $c->id; ?>" <?php selected($filter_campaign, (int) $c->id); ?>><?php echo esc_html($c->name); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="filter_status">
            <option value="all" <?php selected($filter_status, 'all'); ?>>Pendientes y Activas</option>
            <option value="pending" <?php selected($filter_status, 'pending'); ?>>Solo Pendientes (ocultas)</option>
            <option value="active" <?php selected($filter_status, 'active'); ?>>Solo Activas (visibles)</option>
        </select>
        <button type="submit" class="button">Filtrar</button>
    </form>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="mp-camp-bulk-form">
        <input type="hidden" name="action" value="mp_campaigns_bulk_vendors" />
        <?php wp_nonce_field('mp_campaigns_bulk_vendors', 'mp_bulk_nonce'); ?>

        <div style="margin:0 0 10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#fff;border:1px solid #c3c4c7;padding:10px;border-radius:6px;">
            <select name="bulk_op">
                <option value="assign_campaign">Asignar a campaña</option>
                <option value="unassign_campaign">Quitar de campaña</option>
                <option value="mark_pending">Marcar como Pendiente (oculta)</option>
                <option value="mark_active">Marcar como Activa (visible)</option>
            </select>
            <select name="target_campaign_id">
                <option value="0">— Elegir campaña —</option>
                <?php foreach ($campaigns as $c) : ?>
                    <option value="<?php echo (int) $c->id; ?>" <?php selected($filter_campaign, (int) $c->id); ?>><?php echo esc_html($c->name); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button button-primary">Aplicar a marcadas</button>
            <span style="margin-left:auto;font-size:12px;color:#555;">
                <a href="#" id="mp-check-all">Marcar todas</a> | <a href="#" id="mp-uncheck-all">Desmarcar todas</a>
            </span>
        </div>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th style="width:32px;"><input type="checkbox" id="mp-toggle-all" checked /></th>
                    <th>Vendor</th>
                    <th style="width:120px;">Visibilidad</th>
                    <th>Campañas / Opt-in</th>
                    <th style="width:120px;">Medios Promo</th>
                    <th style="width:160px;">Link Activación</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($vendors as $user) :
                    $vid         = (int) $user->ID;
                    $status      = mp_campaigns_get_vendor_status($vid);
                    $assignments = mp_campaigns_db_get_assignments_for_vendor($vid);
                    $assigned_ids = array_map(function ($a) { return (int) $a->campaign_id; }, $assignments);

                    if ($filter_status !== 'all' && $status !== $filter_status) {
                        continue;
                    }
                    if ($filter_campaign > 0 && !in_array($filter_campaign, $assigned_ids, true)) {
                        continue;
                    }

                    $promo  = mp_campaigns_get_vendor_promo($vid);
                    $invite = mp_campaigns_ensure_invite_token($vid);
                    ?>
                    <tr>
                        <td><input type="checkbox" class="mp-vendor-cb" name="vendor_ids[]" value="<?php echo $vid; ?>" checked /></td>
                        <td>
                            <strong><?php echo esc_html(mp_campaigns_get_vendor_display_name($user)); ?></strong>
                            <br /><small style="color:#666;"><?php echo esc_html($user->user_email); ?></small>
                        </td>
                        <td>
                            <?php if ($status === 'pending') : ?>
                                <span style="padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#fef3c7;color:#92400e;">Pendiente (oculta)</span>
                            <?php else : ?>
                                <span style="padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#dcfce7;color:#166534;">Activa</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (empty($assignments)) : ?>
                                <span style="color:#888;font-size:12px;">Sin campañas</span>
                            <?php else : ?>
                                <?php foreach ($assignments as $a) :
                                    $c = $camp_map[(int) $a->campaign_id] ?? null;
                                    if (!$c) continue;
                                    ?>
                                    <div style="margin-bottom:4px;font-size:12px;">
                                        <strong><?php echo esc_html($c->name); ?></strong>
                                        <?php if (!empty($c->is_paid)) : ?>
                                            — Opt-in: <strong><?php echo esc_html($a->optin_status); ?></strong>
                                            <?php if ($a->optin_status === 'accepted' && (int) $a->billed_cycle_id < 1) : ?>
                                                <button type="submit" form="mp-charge-<?php echo (int) $c->id . '-' . $vid; ?>" class="button button-small" style="margin-left:4px;">Cargar a Cobros</button>
                                            <?php elseif ((int) $a->billed_cycle_id > 0) : ?>
                                                <span style="color:#166534;">(Cargado)</span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small>
                                <?php echo count($promo['gallery_ids']); ?> foto(s) · <?php echo $promo['video_id'] > 0 ? '1 video' : '0 videos'; ?>
                                <?php if ($promo['x_handle'] !== '') : ?><br /><?php echo esc_html(mp_campaigns_normalize_x_handle($promo['x_handle'])); ?><?php endif; ?>
                            </small>
                        </td>
                        <td>
                            <button type="button" class="button button-small mp-copy-link" data-url="<?php echo esc_attr($invite['url']); ?>">Copiar link activación</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </form>

    <?php
    // Standalone charge forms outside bulk form to avoid nesting.
    foreach ($vendors as $user) {
        $vid = (int) $user->ID;
        foreach (mp_campaigns_db_get_assignments_for_vendor($vid) as $a) {
            $c = $camp_map[(int) $a->campaign_id] ?? null;
            if ($c && !empty($c->is_paid) && $a->optin_status === 'accepted' && (int) $a->billed_cycle_id < 1) : ?>
                <form id="mp-charge-<?php echo (int) $c->id . '-' . $vid; ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
                    <input type="hidden" name="action" value="mp_campaigns_charge_optin" />
                    <input type="hidden" name="campaign_id" value="<?php echo (int) $c->id; ?>" />
                    <input type="hidden" name="vendor_id" value="<?php echo $vid; ?>" />
                    <?php wp_nonce_field('mp_campaigns_charge_' . (int) $c->id . '_' . $vid, 'mp_charge_nonce'); ?>
                </form>
            <?php endif;
        }
    }
    ?>
    <script>
    (function(){
        var cbs = function(){ return Array.from(document.querySelectorAll('.mp-vendor-cb')); };
        var toggle = document.getElementById('mp-toggle-all');
        var checkAll = document.getElementById('mp-check-all');
        var uncheckAll = document.getElementById('mp-uncheck-all');
        if (toggle) toggle.addEventListener('change', function(){ cbs().forEach(function(cb){ cb.checked = toggle.checked; }); });
        if (checkAll) checkAll.addEventListener('click', function(e){ e.preventDefault(); cbs().forEach(function(cb){ cb.checked = true; }); if (toggle) toggle.checked = true; });
        if (uncheckAll) uncheckAll.addEventListener('click', function(e){ e.preventDefault(); cbs().forEach(function(cb){ cb.checked = false; }); if (toggle) toggle.checked = false; });
        document.querySelectorAll('.mp-copy-link').forEach(function(btn){
            btn.addEventListener('click', function(){
                var url = btn.getAttribute('data-url') || '';
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(url).then(function(){
                        var orig = btn.textContent; btn.textContent = '¡Copiado!';
                        setTimeout(function(){ btn.textContent = orig; }, 1500);
                    });
                } else {
                    prompt('Copia el link:', url);
                }
            });
        });
    })();
    </script>
    <?php
}

/**
 * Tab 3: 1-to-1 outreach queue (Telegram for pending/seeded, plus WA/Email for active vendors).
 */
function mp_campaigns_render_outreach_tab() {
    $campaigns = mp_campaigns_db_get_all();
    $camp_id   = isset($_GET['campaign_id']) ? absint($_GET['campaign_id']) : 0;
    $campaign  = $camp_id > 0 ? mp_campaigns_db_get($camp_id) : null;
    $vendors   = $camp_id > 0
        ? array_filter(array_map(function ($r) { return get_user_by('id', (int) $r->vendor_id); }, mp_campaigns_db_get_vendors($camp_id, true)))
        : mp_campaigns_get_all_vendors();
    ?>
    <form method="get" style="margin:0 0 14px;display:flex;gap:8px;align-items:center;">
        <input type="hidden" name="page" value="mp-campaigns" />
        <input type="hidden" name="tab" value="outreach" />
        <select name="campaign_id">
            <option value="0">Todas las vendors (Invitación / Onboarding)</option>
            <?php foreach ($campaigns as $c) : ?>
                <option value="<?php echo (int) $c->id; ?>" <?php selected($camp_id, (int) $c->id); ?>><?php echo esc_html($c->name); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="button">Filtrar</button>
    </form>

    <p style="color:#555;font-size:13px;margin:0 0 12px;">
        Las vendors <strong>Pendientes</strong> solo reciben mensajería directa (Telegram / Email) para proteger tu número de WhatsApp y nunca aparecen en publicaciones de X ni en el sitio público hasta aceptar.
    </p>

    <table class="widefat striped">
        <thead>
            <tr>
                <th>Vendor</th>
                <th style="width:120px;">Estado</th>
                <th>Contacto</th>
                <th style="width:130px;">Opt-in / Invitación</th>
                <th style="width:270px;">Enviar 1 a 1</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($vendors as $user) :
                if (!$user instanceof WP_User) continue;
                $vid    = (int) $user->ID;
                $status = mp_campaigns_get_vendor_status($vid);
                $promo  = mp_campaigns_get_vendor_promo($vid);
                $phone  = function_exists('mp_messaging_get_user_phone') ? mp_messaging_get_user_phone($vid) : '';
                $cv_row = $camp_id > 0 ? mp_campaigns_db_get_vendor_row($camp_id, $vid) : null;
                $nonce  = wp_create_nonce('mp_campaigns_outreach_' . $vid);
                $tg_url = add_query_arg(array('action' => 'mp_campaigns_outreach_send', 'vendor_id' => $vid, 'campaign_id' => $camp_id, 'channel' => 'telegram', 'mp_out_nonce' => $nonce), admin_url('admin-post.php'));
                $wa_url = add_query_arg(array('action' => 'mp_campaigns_outreach_send', 'vendor_id' => $vid, 'campaign_id' => $camp_id, 'channel' => 'whatsapp', 'mp_out_nonce' => $nonce), admin_url('admin-post.php'));
                $em_url = add_query_arg(array('action' => 'mp_campaigns_outreach_send', 'vendor_id' => $vid, 'campaign_id' => $camp_id, 'channel' => 'email', 'mp_out_nonce' => $nonce), admin_url('admin-post.php'));
                ?>
                <tr>
                    <td><strong><?php echo esc_html(mp_campaigns_get_vendor_display_name($user)); ?></strong></td>
                    <td><?php echo $status === 'pending' ? '<span style="color:#92400e;font-weight:700;">Pendiente</span>' : '<span style="color:#166534;font-weight:700;">Activa</span>'; ?></td>
                    <td><small><?php echo esc_html($promo['telegram'] !== '' ? ('TG: ' . $promo['telegram']) : 'TG: —'); ?> · <?php echo esc_html($phone !== '' ? $phone : '—'); ?></small></td>
                    <td><small><?php echo esc_html($cv_row ? $cv_row->optin_status : '—'); ?></small></td>
                    <td>
                        <div style="display:flex;gap:4px;flex-wrap:wrap;">
                            <a href="<?php echo esc_url($tg_url); ?>" target="_blank" rel="noopener" class="button button-small button-primary">Telegram</a>
                            <?php if ($status === 'active') : ?>
                                <a href="<?php echo esc_url($wa_url); ?>" target="_blank" rel="noopener" class="button button-small">WhatsApp</a>
                            <?php endif; ?>
                            <a href="<?php echo esc_url($em_url); ?>" class="button button-small">Email</a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

/**
 * Tab 4: Reporting of campaign runs & external links.
 */
function mp_campaigns_render_reports_tab() {
    $campaigns = mp_campaigns_db_get_all();
    $camp_id   = isset($_GET['campaign_id']) ? absint($_GET['campaign_id']) : 0;
    $runs      = mp_campaigns_db_get_runs(array('campaign_id' => $camp_id, 'limit' => 100));
    ?>
    <form method="get" style="margin:0 0 14px;display:flex;gap:8px;align-items:center;">
        <input type="hidden" name="page" value="mp-campaigns" />
        <input type="hidden" name="tab" value="reports" />
        <select name="campaign_id">
            <option value="0">Todas las campañas</option>
            <?php foreach ($campaigns as $c) : ?>
                <option value="<?php echo (int) $c->id; ?>" <?php selected($camp_id, (int) $c->id); ?>><?php echo esc_html($c->name); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="button">Filtrar</button>
    </form>

    <table class="widefat striped">
        <thead>
            <tr>
                <th style="width:140px;">Fecha</th>
                <th>Campaña / Slot</th>
                <th>Vendor</th>
                <th style="width:90px;">Canal</th>
                <th style="width:90px;">Estado</th>
                <th>Detalle</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($runs)) : ?>
                <tr><td colspan="6" style="text-align:center;color:#666;padding:20px;">Aún no hay ejecuciones registradas.</td></tr>
            <?php else : ?>
                <?php foreach ($runs as $r) : ?>
                    <tr>
                        <td><?php echo esc_html(wp_date('d/m/Y H:i', strtotime($r->dispatched_at))); ?></td>
                        <td>
                            #<?php echo (int) $r->campaign_id; ?> · Ciclo <?php echo (int) $r->cycle_number; ?>
                            <br /><small style="color:#666;"><?php echo esc_html($r->slot_label); ?></small>
                        </td>
                        <td><?php echo $r->vendor_id > 0 ? esc_html(mp_campaigns_get_vendor_display_name($r->vendor_id)) : '<em>Post Genérico</em>'; ?></td>
                        <td><?php echo esc_html(strtoupper($r->channel)); ?></td>
                        <td>
                            <?php if ($r->status === 'sent') : ?>
                                <span style="padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#dcfce7;color:#166534;">OK</span>
                            <?php else : ?>
                                <span style="padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#fee2e2;color:#991b1b;">Error</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($r->external_url)) : ?>
                                <a href="<?php echo esc_url($r->external_url); ?>" target="_blank" rel="noopener">Ver post</a> ·
                            <?php endif; ?>
                            <?php if (!empty($r->error_message)) : ?>
                                <small style="color:#991b1b;"><?php echo esc_html($r->error_message); ?></small>
                            <?php endif; ?>
                            <details>
                                <summary style="cursor:pointer;font-size:12px;">Ver texto</summary>
                                <pre style="white-space:pre-wrap;font-size:12px;background:#f6f7f7;padding:8px;border-radius:4px;margin:4px 0 0;"><?php echo esc_html($r->payload_preview); ?></pre>
                            </details>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <?php
}
