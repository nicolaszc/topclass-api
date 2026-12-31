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
    } elseif ($op === 'enable_related_priority') {
        $charge_clp = isset($_POST['related_charge_clp']) ? max(0, (int) preg_replace('/\D+/', '', (string) wp_unslash($_POST['related_charge_clp']))) : 0;
        $billed     = 0;
        foreach ($vendor_ids as $vid) {
            update_user_meta($vid, '_mp_related_priority', '1');
            if ($charge_clp > 0 && function_exists('mp_billing_ensure_current_cycle') && function_exists('mp_billing_decode_extras')) {
                $cycle = mp_billing_ensure_current_cycle($vid);
                if ($cycle) {
                    $extras   = mp_billing_decode_extras($cycle->extras_json);
                    $extras[] = array(
                        'category' => 'campana',
                        'label'    => 'Prioridad máxima en Related Profiles',
                        'amount'   => $charge_clp,
                    );
                    mp_billing_db_update_cycle($cycle->id, array('extras_json' => wp_json_encode($extras)));
                    mp_billing_recalculate_cycle($cycle->id);
                    $billed++;
                }
            }
        }
        if (function_exists('mp_snapshots_schedule_async_regen')) {
            mp_snapshots_schedule_async_regen();
        }
        $msg = sprintf('%d vendor(s) con Prioridad Máxima en Related Profiles.', count($vendor_ids));
        if ($billed > 0) {
            $msg .= sprintf(' Se cargó %s en Cobros para %d vendor(s).', mp_campaigns_format_clp($charge_clp), $billed);
        }
        mp_campaigns_admin_redirect('updated', 'vendors', $msg);
    } elseif ($op === 'disable_related_priority') {
        foreach ($vendor_ids as $vid) {
            delete_user_meta($vid, '_mp_related_priority');
        }
        if (function_exists('mp_snapshots_schedule_async_regen')) {
            mp_snapshots_schedule_async_regen();
        }
        mp_campaigns_admin_redirect('updated', 'vendors', sprintf('Se quitó Prioridad Máxima en Related a %d vendor(s).', count($vendor_ids)));
    }

    mp_campaigns_admin_redirect('error', 'vendors', 'Acción masiva inválida.');
}
add_action('admin_post_mp_campaigns_bulk_vendors', 'mp_campaigns_handle_bulk_vendors');

/**
 * Handles 1-click toggle of Related Profiles max priority per vendor (with optional freemium charge).
 */
function mp_campaigns_handle_toggle_related() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_campaigns_toggle_rel_' . $vendor_id, 'mp_rel_nonce');

    $enable     = !empty($_POST['enable']);
    $charge_clp = isset($_POST['charge_clp']) ? max(0, (int) preg_replace('/\D+/', '', (string) wp_unslash($_POST['charge_clp']))) : 0;

    if ($enable) {
        update_user_meta($vendor_id, '_mp_related_priority', '1');
        $msg = 'Prioridad Máxima en Related activada.';
        if ($charge_clp > 0 && function_exists('mp_billing_ensure_current_cycle') && function_exists('mp_billing_decode_extras')) {
            $cycle = mp_billing_ensure_current_cycle($vendor_id);
            if ($cycle) {
                $extras   = mp_billing_decode_extras($cycle->extras_json);
                $extras[] = array(
                    'category' => 'campana',
                    'label'    => 'Prioridad máxima en Related Profiles',
                    'amount'   => $charge_clp,
                );
                mp_billing_db_update_cycle($cycle->id, array('extras_json' => wp_json_encode($extras)));
                mp_billing_recalculate_cycle($cycle->id);
                $msg .= ' Cargo de ' . mp_campaigns_format_clp($charge_clp) . ' agregado a Cobros.';
            }
        }
    } else {
        delete_user_meta($vendor_id, '_mp_related_priority');
        $msg = 'Prioridad Máxima en Related desactivada.';
    }

    if (function_exists('mp_snapshots_schedule_async_regen')) {
        mp_snapshots_schedule_async_regen();
    }

    mp_campaigns_admin_redirect('updated', 'vendors', $msg);
}
add_action('admin_post_mp_campaigns_toggle_related', 'mp_campaigns_handle_toggle_related');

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
    if (!in_array($tab, array('campaigns', 'vendors', 'outreach', 'reports', 'landing'), true)) {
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
            <a href="<?php echo esc_url(add_query_arg('tab', 'landing', $base_url)); ?>" class="nav-tab <?php echo $tab === 'landing' ? 'nav-tab-active' : ''; ?>">Landing Campaña</a>
        </h2>

        <?php
        if ($tab === 'vendors') {
            mp_campaigns_render_vendors_tab();
        } elseif ($tab === 'outreach') {
            mp_campaigns_render_outreach_tab();
        } elseif ($tab === 'reports') {
            mp_campaigns_render_reports_tab();
        } elseif ($tab === 'landing') {
            mp_campaigns_render_landing_tab();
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
 * Handles saving CMS content for the unified activation & campaign landing.
 */
function mp_campaigns_handle_save_landing() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_save_landing', 'mp_landing_nonce');

    $raw   = isset($_POST['mp_landing']) && is_array($_POST['mp_landing']) ? $_POST['mp_landing'] : array();
    $clean = mp_campaigns_sanitize_landing_content($raw);
    update_option(MP_CAMPAIGNS_LANDING_OPTION, $clean, false);

    mp_campaigns_admin_redirect('saved', 'landing', 'Contenido de la landing guardado correctamente.');
}
add_action('admin_post_mp_campaigns_save_landing', 'mp_campaigns_handle_save_landing');

/**
 * Restores default CMS copy for the campaign landing.
 */
function mp_campaigns_handle_reset_landing() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_reset_landing', 'mp_landing_reset_nonce');

    delete_option(MP_CAMPAIGNS_LANDING_OPTION);
    mp_campaigns_admin_redirect('updated', 'landing', 'Landing restaurada a los textos por defecto.');
}
add_action('admin_post_mp_campaigns_reset_landing', 'mp_campaigns_handle_reset_landing');

/**
 * Tab 5: Editable CMS for the unified activation & "Por qué elegirnos" campaign landing.
 */
function mp_campaigns_render_landing_tab() {
    $data        = mp_campaigns_get_landing_content(false);
    $icon_opts   = mp_campaigns_get_landing_icon_choices();
    $preview_url = mp_campaigns_get_frontend_url() . '/activar-perfil';
    $alt_url     = mp_campaigns_get_frontend_url() . '/por-que-nosotros';
    $features    = isset($data['features']) && is_array($data['features']) ? array_values($data['features']) : array();
    $cards       = isset($data['pricingCards']) && is_array($data['pricingCards']) ? array_values($data['pricingCards']) : array();
    $comp_rows   = isset($data['comparisonRows']) && is_array($data['comparisonRows']) ? array_values($data['comparisonRows']) : array();
    ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px;">
        <p class="description" style="margin:0;">
            Edita todos los textos, características, tarjetas de planes y tabla comparativa de la landing unificada. Usa <code>{{sitio}}</code> para insertar automáticamente el nombre de la marca.
        </p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener" class="button">Ver /activar-perfil</a>
            <a href="<?php echo esc_url($alt_url); ?>" target="_blank" rel="noopener" class="button">Ver /por-que-nosotros</a>
        </div>
    </div>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:1120px;">
        <input type="hidden" name="action" value="mp_campaigns_save_landing" />
        <?php wp_nonce_field('mp_campaigns_save_landing', 'mp_landing_nonce'); ?>

        <!-- HERO -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">1. Hero y Formulario de Acceso / Activación</h3>
            <table class="form-table" style="margin:0;">
                <tr>
                    <th scope="row">Título principal</th>
                    <td><input type="text" name="mp_landing[heroTitle]" value="<?php echo esc_attr($data['heroTitle']); ?>" style="width:100%;" /></td>
                </tr>
                <tr>
                    <th scope="row">Bajada / párrafo</th>
                    <td><textarea name="mp_landing[heroSubtitle]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroSubtitle']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Botones formulario</th>
                    <td style="display:flex;gap:12px;flex-wrap:wrap;">
                        <label>Login (ya sembrada): <input type="text" name="mp_landing[heroCtaLogin]" value="<?php echo esc_attr($data['heroCtaLogin']); ?>" /></label>
                        <label>Activación (pendiente): <input type="text" name="mp_landing[heroCtaActivate]" value="<?php echo esc_attr($data['heroCtaActivate']); ?>" /></label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Nota cuentas activas</th>
                    <td><textarea name="mp_landing[heroFormNoteActive]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroFormNoteActive']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Nota activación pendiente</th>
                    <td><textarea name="mp_landing[heroFormNotePending]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroFormNotePending']); ?></textarea></td>
                </tr>
            </table>
        </div>

        <!-- FEATURES REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">2. Características Principales (Repeater)</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr 220px;gap:10px;margin-bottom:12px;">
                <div><label><strong>Título sección</strong><br /><input type="text" name="mp_landing[featuresTitle]" value="<?php echo esc_attr($data['featuresTitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Bajada sección</strong><br /><input type="text" name="mp_landing[featuresSubtitle]" value="<?php echo esc_attr($data['featuresSubtitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Texto botón perfil</strong><br /><input type="text" name="mp_landing[featuresCtaLabel]" value="<?php echo esc_attr($data['featuresCtaLabel']); ?>" style="width:100%;" /></label></div>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th style="width:150px;">Ícono</th>
                        <th style="width:240px;">Título</th>
                        <th>Descripción</th>
                        <th style="width:90px;">Ancho 2 col</th>
                        <th style="width:65px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-land-features-body">
                    <?php foreach ($features as $i => $f) : ?>
                        <tr class="mp-land-feat-row">
                            <td>
                                <select name="mp_landing[features][<?php echo (int) $i; ?>][icon]" style="width:100%;">
                                    <?php foreach ($icon_opts as $ik => $il) : ?>
                                        <option value="<?php echo esc_attr($ik); ?>" <?php selected($f['icon'] ?? 'star', $ik); ?>><?php echo esc_html($il); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="mp_landing[features][<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr($f['title'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><textarea name="mp_landing[features][<?php echo (int) $i; ?>][description]" rows="2" style="width:100%;"><?php echo esc_textarea($f['description'] ?? ''); ?></textarea></td>
                            <td style="text-align:center;"><input type="checkbox" name="mp_landing[features][<?php echo (int) $i; ?>][fullWidth]" value="1" <?php checked(!empty($f['fullWidth'])); ?> /></td>
                            <td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-feat-add">+ Agregar característica</button></p>
        </div>

        <!-- PRICING CARDS REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">3. Tarjetas de Planes / Comparativa de Precios (Repeater)</h3>
            <p style="margin:0 0 12px;"><label><strong>Título sección:</strong> <input type="text" name="mp_landing[pricingTitle]" value="<?php echo esc_attr($data['pricingTitle']); ?>" class="regular-text" /></label></p>
            <div id="mp-land-cards-wrap" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:12px;">
                <?php foreach ($cards as $ci => $card) : ?>
                    <div class="mp-land-card-row" style="border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fcfcfd;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <label><input type="checkbox" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][highlighted]" value="1" <?php checked(!empty($card['highlighted'])); ?> /> <strong>Tarjeta destacada</strong></label>
                            <button type="button" class="button-link-delete mp-land-remove-card" style="border:0;background:none;cursor:pointer;">Quitar</button>
                        </div>
                        <p style="margin:4px 0;"><input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][title]" value="<?php echo esc_attr($card['title'] ?? ''); ?>" placeholder="Título (ej: {{sitio}})" style="width:100%;font-weight:600;" /></p>
                        <div style="display:grid;grid-template-columns:1fr 1fr 70px;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][price]" value="<?php echo esc_attr($card['price'] ?? ''); ?>" placeholder="Precio" />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][originalPrice]" value="<?php echo esc_attr($card['originalPrice'] ?? ''); ?>" placeholder="Tachado opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][period]" value="<?php echo esc_attr($card['period'] ?? '/mes'); ?>" placeholder="/mes" />
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][promoTitle]" value="<?php echo esc_attr($card['promoTitle'] ?? ''); ?>" placeholder="Título promo opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][promoPrice]" value="<?php echo esc_attr($card['promoPrice'] ?? ''); ?>" placeholder="Precio promo opc." />
                        </div>
                        <p style="margin:6px 0 2px;"><small><strong>Bullets (1 por línea):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][bullets]" rows="3" style="width:100%;"><?php echo esc_textarea(implode("\n", is_array($card['bullets'] ?? null) ? $card['bullets'] : array())); ?></textarea>
                        <p style="margin:6px 0 2px;"><small><strong>Notas al pie (1 por línea):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][footnotes]" rows="2" style="width:100%;"><?php echo esc_textarea(implode("\n", is_array($card['footnotes'] ?? null) ? $card['footnotes'] : array())); ?></textarea>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][ctaLabel]" value="<?php echo esc_attr($card['ctaLabel'] ?? ''); ?>" placeholder="Texto botón opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][ctaUrl]" value="<?php echo esc_attr($card['ctaUrl'] ?? ''); ?>" placeholder="#landing-auth-card" />
                        </div>
                        <p style="margin:6px 0 2px;"><small><strong>Datos transferencia (opcional):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][transferInfo]" rows="2" style="width:100%;"><?php echo esc_textarea($card['transferInfo'] ?? ''); ?></textarea>
                    </div>
                <?php endforeach; ?>
            </div>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-card-add">+ Agregar tarjeta</button></p>
        </div>

        <!-- COMPARISON TABLE REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">4. Tabla Comparativa (Repeater)</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:12px;">
                <div><label><strong>Título tabla</strong><br /><input type="text" name="mp_landing[comparisonTitle]" value="<?php echo esc_attr($data['comparisonTitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 1</strong><br /><input type="text" name="mp_landing[colOtherLabel]" value="<?php echo esc_attr($data['colOtherLabel']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 2</strong><br /><input type="text" name="mp_landing[colCompetitorLabel]" value="<?php echo esc_attr($data['colCompetitorLabel']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 3 (nosotros)</strong><br /><input type="text" name="mp_landing[colUsLabel]" value="<?php echo esc_attr($data['colUsLabel']); ?>" style="width:100%;" /></label></div>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Característica</th>
                        <th style="width:200px;">Subtítulo opc.</th>
                        <th style="width:110px;">Badge opc.</th>
                        <th style="width:90px;">Col 1</th>
                        <th style="width:90px;">Col 2</th>
                        <th style="width:90px;">Col 3</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-land-comp-body">
                    <?php foreach ($comp_rows as $ri => $cr) : ?>
                        <tr class="mp-land-comp-row">
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][label]" value="<?php echo esc_attr($cr['label'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][sublabel]" value="<?php echo esc_attr($cr['sublabel'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][badge]" value="<?php echo esc_attr($cr['badge'] ?? ''); ?>" placeholder="Destacado" style="width:100%;" /></td>
                            <?php foreach (array('other', 'competitor', 'us') as $ck) : ?>
                                <td>
                                    <select name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][<?php echo esc_attr($ck); ?>]" style="width:100%;">
                                        <option value="yes" <?php selected($cr[$ck] ?? 'no', 'yes'); ?>>Sí</option>
                                        <option value="partial" <?php selected($cr[$ck] ?? 'no', 'partial'); ?>>Parcial</option>
                                        <option value="no" <?php selected($cr[$ck] ?? 'no', 'no'); ?>>No</option>
                                    </select>
                                </td>
                            <?php endforeach; ?>
                            <td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-comp-add">+ Agregar fila comparativa</button></p>
        </div>

        <!-- FINAL CTA -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">5. CTA Final</h3>
            <table class="form-table" style="margin:0;">
                <tr>
                    <th scope="row">Título final</th>
                    <td><input type="text" name="mp_landing[finalCtaTitle]" value="<?php echo esc_attr($data['finalCtaTitle']); ?>" style="width:100%;" /></td>
                </tr>
                <tr>
                    <th scope="row">Párrafo final</th>
                    <td><textarea name="mp_landing[finalCtaSubtitle]" rows="2" style="width:100%;"><?php echo esc_textarea($data['finalCtaSubtitle']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Botón final</th>
                    <td style="display:flex;gap:12px;flex-wrap:wrap;">
                        <label>Texto: <input type="text" name="mp_landing[finalCtaButtonLabel]" value="<?php echo esc_attr($data['finalCtaButtonLabel']); ?>" /></label>
                        <label>Destino: <input type="text" name="mp_landing[finalCtaButtonUrl]" value="<?php echo esc_attr($data['finalCtaButtonUrl']); ?>" placeholder="#landing-auth-card" /></label>
                    </td>
                </tr>
            </table>
        </div>

        <div style="display:flex;align-items:center;gap:10px;justify-content:space-between;">
            <button type="submit" class="button button-primary button-large">Guardar Landing Campaña</button>
        </div>
    </form>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:1120px;margin-top:-34px;text-align:right;" onsubmit="return confirm('¿Restaurar todos los textos y tablas de la landing a los valores por defecto?');">
        <input type="hidden" name="action" value="mp_campaigns_reset_landing" />
        <?php wp_nonce_field('mp_campaigns_reset_landing', 'mp_landing_reset_nonce'); ?>
        <button type="submit" class="button button-secondary">Restaurar textos por defecto</button>
    </form>

    <script>
    (function(){
        var iconOptionsHtml = <?php
        $opt_html = '';
        foreach ($icon_opts as $ik => $il) {
            $opt_html .= '<option value="' . esc_attr($ik) . '">' . esc_html($il) . '</option>';
        }
        echo wp_json_encode($opt_html);
        ?>;

        var featBody = document.getElementById('mp-land-features-body');
        var featAdd = document.getElementById('mp-land-feat-add');
        var featIdx = featBody ? featBody.querySelectorAll('.mp-land-feat-row').length : 0;
        if (featBody && featAdd) {
            featAdd.addEventListener('click', function(){
                var i = featIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-land-feat-row';
                tr.innerHTML =
                    '<td><select name="mp_landing[features]['+i+'][icon]" style="width:100%;">'+iconOptionsHtml+'</select></td>' +
                    '<td><input type="text" name="mp_landing[features]['+i+'][title]" style="width:100%;" /></td>' +
                    '<td><textarea name="mp_landing[features]['+i+'][description]" rows="2" style="width:100%;"></textarea></td>' +
                    '<td style="text-align:center;"><input type="checkbox" name="mp_landing[features]['+i+'][fullWidth]" value="1" /></td>' +
                    '<td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                featBody.appendChild(tr);
            });
        }

        var compBody = document.getElementById('mp-land-comp-body');
        var compAdd = document.getElementById('mp-land-comp-add');
        var compIdx = compBody ? compBody.querySelectorAll('.mp-land-comp-row').length : 0;
        if (compBody && compAdd) {
            compAdd.addEventListener('click', function(){
                var i = compIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-land-comp-row';
                var sel = function(k){ return '<td><select name="mp_landing[comparisonRows]['+i+']['+k+']" style="width:100%;"><option value="yes">Sí</option><option value="partial">Parcial</option><option value="no" selected>No</option></select></td>'; };
                tr.innerHTML =
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][label]" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][sublabel]" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][badge]" placeholder="Destacado" style="width:100%;" /></td>' +
                    sel('other') + sel('competitor') +
                    '<td><select name="mp_landing[comparisonRows]['+i+'][us]" style="width:100%;"><option value="yes" selected>Sí</option><option value="partial">Parcial</option><option value="no">No</option></select></td>' +
                    '<td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                compBody.appendChild(tr);
            });
        }

        var cardsWrap = document.getElementById('mp-land-cards-wrap');
        var cardAdd = document.getElementById('mp-land-card-add');
        var cardIdx = cardsWrap ? cardsWrap.querySelectorAll('.mp-land-card-row').length : 0;
        if (cardsWrap && cardAdd) {
            cardAdd.addEventListener('click', function(){
                var i = cardIdx++;
                var div = document.createElement('div');
                div.className = 'mp-land-card-row';
                div.style.cssText = 'border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fcfcfd;';
                div.innerHTML =
                    '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
                    '<label><input type="checkbox" name="mp_landing[pricingCards]['+i+'][highlighted]" value="1" /> <strong>Tarjeta destacada</strong></label>' +
                    '<button type="button" class="button-link-delete mp-land-remove-card" style="border:0;background:none;cursor:pointer;">Quitar</button></div>' +
                    '<p style="margin:4px 0;"><input type="text" name="mp_landing[pricingCards]['+i+'][title]" placeholder="Título" style="width:100%;font-weight:600;" /></p>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr 70px;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][price]" placeholder="Precio" />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][originalPrice]" placeholder="Tachado opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][period]" value="/mes" placeholder="/mes" /></div>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][promoTitle]" placeholder="Título promo opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][promoPrice]" placeholder="Precio promo opc." /></div>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Bullets (1 por línea):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][bullets]" rows="3" style="width:100%;"></textarea>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Notas al pie (1 por línea):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][footnotes]" rows="2" style="width:100%;"></textarea>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][ctaLabel]" placeholder="Texto botón opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][ctaUrl]" placeholder="#landing-auth-card" /></div>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Datos transferencia (opcional):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][transferInfo]" rows="2" style="width:100%;"></textarea>';
                cardsWrap.appendChild(div);
            });
        }

        document.addEventListener('click', function(e){
            if (e.target && e.target.classList.contains('mp-land-remove')) {
                var tr = e.target.closest('tr'); if (tr) tr.remove();
            }
            if (e.target && e.target.classList.contains('mp-land-remove-card')) {
                var c = e.target.closest('.mp-land-card-row'); if (c) c.remove();
            }
        });
    })();
    </script>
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
                <option value="enable_related_priority">Activar Prioridad Máxima (Related)</option>
                <option value="disable_related_priority">Quitar Prioridad Máxima (Related)</option>
                <option value="mark_pending">Marcar como Pendiente (oculta)</option>
                <option value="mark_active">Marcar como Activa (visible)</option>
            </select>
            <select name="target_campaign_id">
                <option value="0">— Elegir campaña —</option>
                <?php foreach ($campaigns as $c) : ?>
                    <option value="<?php echo (int) $c->id; ?>" <?php selected($filter_campaign, (int) $c->id); ?>><?php echo esc_html($c->name); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="related_charge_clp" placeholder="Cargo CLP opcional" style="width:140px;" title="Solo aplica al activar Prioridad Máxima (freemium)" />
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
                    <th style="width:165px;">Prioridad Related</th>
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

                    $promo        = mp_campaigns_get_vendor_promo($vid);
                    $invite       = mp_campaigns_ensure_invite_token($vid);
                    $rel_priority = (get_user_meta($vid, '_mp_related_priority', true) === '1');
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
                            <?php if ($rel_priority) : ?>
                                <span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#dbeafe;color:#1e40af;margin-bottom:4px;">★ Prioridad Máx.</span><br />
                                <button type="submit" form="mp-rel-toggle-<?php echo $vid; ?>" class="button button-small">Quitar prioridad</button>
                            <?php else : ?>
                                <span style="display:inline-block;font-size:11px;color:#666;margin-bottom:4px;">Normal</span><br />
                                <button type="submit" form="mp-rel-toggle-<?php echo $vid; ?>" class="button button-small">Activar prioridad</button>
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
    // Standalone charge & related-priority toggle forms outside bulk form to avoid nesting.
    foreach ($vendors as $user) {
        $vid          = (int) $user->ID;
        $rel_priority = (get_user_meta($vid, '_mp_related_priority', true) === '1');
        ?>
        <form id="mp-rel-toggle-<?php echo $vid; ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
            <input type="hidden" name="action" value="mp_campaigns_toggle_related" />
            <input type="hidden" name="vendor_id" value="<?php echo $vid; ?>" />
            <input type="hidden" name="enable" value="<?php echo $rel_priority ? '0' : '1'; ?>" />
            <?php wp_nonce_field('mp_campaigns_toggle_rel_' . $vid, 'mp_rel_nonce'); ?>
        </form>
        <?php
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

/**
 * Handles saving CMS content for the unified activation & campaign landing.
 */
function mp_campaigns_handle_save_landing() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_save_landing', 'mp_landing_nonce');

    $raw   = isset($_POST['mp_landing']) && is_array($_POST['mp_landing']) ? $_POST['mp_landing'] : array();
    $clean = mp_campaigns_sanitize_landing_content($raw);
    update_option(MP_CAMPAIGNS_LANDING_OPTION, $clean, false);

    mp_campaigns_admin_redirect('saved', 'landing', 'Contenido de la landing guardado correctamente.');
}
add_action('admin_post_mp_campaigns_save_landing', 'mp_campaigns_handle_save_landing');

/**
 * Restores default CMS copy for the campaign landing.
 */
function mp_campaigns_handle_reset_landing() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_reset_landing', 'mp_landing_reset_nonce');

    delete_option(MP_CAMPAIGNS_LANDING_OPTION);
    mp_campaigns_admin_redirect('updated', 'landing', 'Landing restaurada a los textos por defecto.');
}
add_action('admin_post_mp_campaigns_reset_landing', 'mp_campaigns_handle_reset_landing');

/**
 * Tab 5: Editable CMS for the unified activation & "Por qué elegirnos" campaign landing.
 */
function mp_campaigns_render_landing_tab() {
    $data        = mp_campaigns_get_landing_content(false);
    $icon_opts   = mp_campaigns_get_landing_icon_choices();
    $preview_url = mp_campaigns_get_frontend_url() . '/activar-perfil';
    $alt_url     = mp_campaigns_get_frontend_url() . '/por-que-nosotros';
    $features    = isset($data['features']) && is_array($data['features']) ? array_values($data['features']) : array();
    $cards       = isset($data['pricingCards']) && is_array($data['pricingCards']) ? array_values($data['pricingCards']) : array();
    $comp_rows   = isset($data['comparisonRows']) && is_array($data['comparisonRows']) ? array_values($data['comparisonRows']) : array();
    ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px;">
        <p class="description" style="margin:0;">
            Edita todos los textos, características, tarjetas de planes y tabla comparativa de la landing unificada. Usa <code>{{sitio}}</code> para insertar automáticamente el nombre de la marca. Soporta <code>?user=USUARIO&amp;password=CLAVE&amp;slug=SLUG</code> (ya sembradas) y <code>?token=TOKEN</code> (activación con cambio de clave).
        </p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener" class="button">Ver /activar-perfil</a>
            <a href="<?php echo esc_url($alt_url); ?>" target="_blank" rel="noopener" class="button">Ver /por-que-nosotros</a>
        </div>
    </div>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:1120px;">
        <input type="hidden" name="action" value="mp_campaigns_save_landing" />
        <?php wp_nonce_field('mp_campaigns_save_landing', 'mp_landing_nonce'); ?>

        <!-- HERO -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">1. Hero y Formulario de Acceso / Activación</h3>
            <table class="form-table" style="margin:0;">
                <tr>
                    <th scope="row">Título principal</th>
                    <td><input type="text" name="mp_landing[heroTitle]" value="<?php echo esc_attr($data['heroTitle']); ?>" style="width:100%;" /></td>
                </tr>
                <tr>
                    <th scope="row">Bajada / párrafo</th>
                    <td><textarea name="mp_landing[heroSubtitle]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroSubtitle']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Botones formulario</th>
                    <td style="display:flex;gap:12px;flex-wrap:wrap;">
                        <label>Login (ya sembrada): <input type="text" name="mp_landing[heroCtaLogin]" value="<?php echo esc_attr($data['heroCtaLogin']); ?>" /></label>
                        <label>Activación (pendiente): <input type="text" name="mp_landing[heroCtaActivate]" value="<?php echo esc_attr($data['heroCtaActivate']); ?>" /></label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Nota cuentas activas</th>
                    <td><textarea name="mp_landing[heroFormNoteActive]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroFormNoteActive']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Nota activación pendiente</th>
                    <td><textarea name="mp_landing[heroFormNotePending]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroFormNotePending']); ?></textarea></td>
                </tr>
            </table>
        </div>

        <!-- FEATURES REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">2. Características Principales (Repeater)</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr 220px;gap:10px;margin-bottom:12px;">
                <div><label><strong>Título sección</strong><br /><input type="text" name="mp_landing[featuresTitle]" value="<?php echo esc_attr($data['featuresTitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Bajada sección</strong><br /><input type="text" name="mp_landing[featuresSubtitle]" value="<?php echo esc_attr($data['featuresSubtitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Texto botón perfil</strong><br /><input type="text" name="mp_landing[featuresCtaLabel]" value="<?php echo esc_attr($data['featuresCtaLabel']); ?>" style="width:100%;" /></label></div>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th style="width:150px;">Ícono</th>
                        <th style="width:240px;">Título</th>
                        <th>Descripción</th>
                        <th style="width:90px;">Ancho 2 col</th>
                        <th style="width:65px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-land-features-body">
                    <?php foreach ($features as $i => $f) : ?>
                        <tr class="mp-land-feat-row">
                            <td>
                                <select name="mp_landing[features][<?php echo (int) $i; ?>][icon]" style="width:100%;">
                                    <?php foreach ($icon_opts as $ik => $il) : ?>
                                        <option value="<?php echo esc_attr($ik); ?>" <?php selected($f['icon'] ?? 'star', $ik); ?>><?php echo esc_html($il); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="mp_landing[features][<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr($f['title'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><textarea name="mp_landing[features][<?php echo (int) $i; ?>][description]" rows="2" style="width:100%;"><?php echo esc_textarea($f['description'] ?? ''); ?></textarea></td>
                            <td style="text-align:center;"><input type="checkbox" name="mp_landing[features][<?php echo (int) $i; ?>][fullWidth]" value="1" <?php checked(!empty($f['fullWidth'])); ?> /></td>
                            <td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-feat-add">+ Agregar característica</button></p>
        </div>

        <!-- PRICING CARDS REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">3. Tarjetas de Planes / Comparativa de Precios (Repeater)</h3>
            <p style="margin:0 0 12px;"><label><strong>Título sección:</strong> <input type="text" name="mp_landing[pricingTitle]" value="<?php echo esc_attr($data['pricingTitle']); ?>" class="regular-text" /></label></p>
            <div id="mp-land-cards-wrap" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:12px;">
                <?php foreach ($cards as $ci => $card) : ?>
                    <div class="mp-land-card-row" style="border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fcfcfd;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <label><input type="checkbox" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][highlighted]" value="1" <?php checked(!empty($card['highlighted'])); ?> /> <strong>Tarjeta destacada</strong></label>
                            <button type="button" class="button-link-delete mp-land-remove-card" style="border:0;background:none;cursor:pointer;">Quitar</button>
                        </div>
                        <p style="margin:4px 0;"><input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][title]" value="<?php echo esc_attr($card['title'] ?? ''); ?>" placeholder="Título (ej: {{sitio}})" style="width:100%;font-weight:600;" /></p>
                        <div style="display:grid;grid-template-columns:1fr 1fr 70px;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][price]" value="<?php echo esc_attr($card['price'] ?? ''); ?>" placeholder="Precio" />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][originalPrice]" value="<?php echo esc_attr($card['originalPrice'] ?? ''); ?>" placeholder="Tachado opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][period]" value="<?php echo esc_attr($card['period'] ?? '/mes'); ?>" placeholder="/mes" />
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][promoTitle]" value="<?php echo esc_attr($card['promoTitle'] ?? ''); ?>" placeholder="Título promo opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][promoPrice]" value="<?php echo esc_attr($card['promoPrice'] ?? ''); ?>" placeholder="Precio promo opc." />
                        </div>
                        <p style="margin:6px 0 2px;"><small><strong>Bullets (1 por línea):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][bullets]" rows="3" style="width:100%;"><?php echo esc_textarea(implode("\n", is_array($card['bullets'] ?? null) ? $card['bullets'] : array())); ?></textarea>
                        <p style="margin:6px 0 2px;"><small><strong>Notas al pie (1 por línea):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][footnotes]" rows="2" style="width:100%;"><?php echo esc_textarea(implode("\n", is_array($card['footnotes'] ?? null) ? $card['footnotes'] : array())); ?></textarea>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][ctaLabel]" value="<?php echo esc_attr($card['ctaLabel'] ?? ''); ?>" placeholder="Texto botón opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][ctaUrl]" value="<?php echo esc_attr($card['ctaUrl'] ?? ''); ?>" placeholder="#landing-auth-card" />
                        </div>
                        <p style="margin:6px 0 2px;"><small><strong>Datos transferencia (opcional):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][transferInfo]" rows="2" style="width:100%;"><?php echo esc_textarea($card['transferInfo'] ?? ''); ?></textarea>
                    </div>
                <?php endforeach; ?>
            </div>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-card-add">+ Agregar tarjeta</button></p>
        </div>

        <!-- COMPARISON TABLE REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">4. Tabla Comparativa (Repeater)</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:12px;">
                <div><label><strong>Título tabla</strong><br /><input type="text" name="mp_landing[comparisonTitle]" value="<?php echo esc_attr($data['comparisonTitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 1</strong><br /><input type="text" name="mp_landing[colOtherLabel]" value="<?php echo esc_attr($data['colOtherLabel']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 2</strong><br /><input type="text" name="mp_landing[colCompetitorLabel]" value="<?php echo esc_attr($data['colCompetitorLabel']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 3 (nosotros)</strong><br /><input type="text" name="mp_landing[colUsLabel]" value="<?php echo esc_attr($data['colUsLabel']); ?>" style="width:100%;" /></label></div>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Característica</th>
                        <th style="width:200px;">Subtítulo opc.</th>
                        <th style="width:110px;">Badge opc.</th>
                        <th style="width:90px;">Col 1</th>
                        <th style="width:90px;">Col 2</th>
                        <th style="width:90px;">Col 3</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-land-comp-body">
                    <?php foreach ($comp_rows as $ri => $cr) : ?>
                        <tr class="mp-land-comp-row">
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][label]" value="<?php echo esc_attr($cr['label'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][sublabel]" value="<?php echo esc_attr($cr['sublabel'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][badge]" value="<?php echo esc_attr($cr['badge'] ?? ''); ?>" placeholder="Destacado" style="width:100%;" /></td>
                            <?php foreach (array('other', 'competitor', 'us') as $ck) : ?>
                                <td>
                                    <select name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][<?php echo esc_attr($ck); ?>]" style="width:100%;">
                                        <option value="yes" <?php selected($cr[$ck] ?? 'no', 'yes'); ?>>Sí</option>
                                        <option value="partial" <?php selected($cr[$ck] ?? 'no', 'partial'); ?>>Parcial</option>
                                        <option value="no" <?php selected($cr[$ck] ?? 'no', 'no'); ?>>No</option>
                                    </select>
                                </td>
                            <?php endforeach; ?>
                            <td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-comp-add">+ Agregar fila comparativa</button></p>
        </div>

        <!-- FINAL CTA -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">5. CTA Final</h3>
            <table class="form-table" style="margin:0;">
                <tr>
                    <th scope="row">Título final</th>
                    <td><input type="text" name="mp_landing[finalCtaTitle]" value="<?php echo esc_attr($data['finalCtaTitle']); ?>" style="width:100%;" /></td>
                </tr>
                <tr>
                    <th scope="row">Párrafo final</th>
                    <td><textarea name="mp_landing[finalCtaSubtitle]" rows="2" style="width:100%;"><?php echo esc_textarea($data['finalCtaSubtitle']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Botón final</th>
                    <td style="display:flex;gap:12px;flex-wrap:wrap;">
                        <label>Texto: <input type="text" name="mp_landing[finalCtaButtonLabel]" value="<?php echo esc_attr($data['finalCtaButtonLabel']); ?>" /></label>
                        <label>Destino: <input type="text" name="mp_landing[finalCtaButtonUrl]" value="<?php echo esc_attr($data['finalCtaButtonUrl']); ?>" placeholder="#landing-auth-card" /></label>
                    </td>
                </tr>
            </table>
        </div>

        <div style="display:flex;align-items:center;gap:10px;justify-content:space-between;">
            <button type="submit" class="button button-primary button-large">Guardar Landing Campaña</button>
        </div>
    </form>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:1120px;margin-top:-34px;text-align:right;" onsubmit="return confirm('¿Restaurar todos los textos y tablas de la landing a los valores por defecto?');">
        <input type="hidden" name="action" value="mp_campaigns_reset_landing" />
        <?php wp_nonce_field('mp_campaigns_reset_landing', 'mp_landing_reset_nonce'); ?>
        <button type="submit" class="button button-secondary">Restaurar textos por defecto</button>
    </form>

    <script>
    (function(){
        var iconOptionsHtml = <?php
        $opt_html = '';
        foreach ($icon_opts as $ik => $il) {
            $opt_html .= '<option value="' . esc_attr($ik) . '">' . esc_html($il) . '</option>';
        }
        echo wp_json_encode($opt_html);
        ?>;

        var featBody = document.getElementById('mp-land-features-body');
        var featAdd = document.getElementById('mp-land-feat-add');
        var featIdx = featBody ? featBody.querySelectorAll('.mp-land-feat-row').length : 0;
        if (featBody && featAdd) {
            featAdd.addEventListener('click', function(){
                var i = featIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-land-feat-row';
                tr.innerHTML =
                    '<td><select name="mp_landing[features]['+i+'][icon]" style="width:100%;">'+iconOptionsHtml+'</select></td>' +
                    '<td><input type="text" name="mp_landing[features]['+i+'][title]" style="width:100%;" /></td>' +
                    '<td><textarea name="mp_landing[features]['+i+'][description]" rows="2" style="width:100%;"></textarea></td>' +
                    '<td style="text-align:center;"><input type="checkbox" name="mp_landing[features]['+i+'][fullWidth]" value="1" /></td>' +
                    '<td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                featBody.appendChild(tr);
            });
        }

        var compBody = document.getElementById('mp-land-comp-body');
        var compAdd = document.getElementById('mp-land-comp-add');
        var compIdx = compBody ? compBody.querySelectorAll('.mp-land-comp-row').length : 0;
        if (compBody && compAdd) {
            compAdd.addEventListener('click', function(){
                var i = compIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-land-comp-row';
                var sel = function(k){ return '<td><select name="mp_landing[comparisonRows]['+i+']['+k+']" style="width:100%;"><option value="yes">Sí</option><option value="partial">Parcial</option><option value="no" selected>No</option></select></td>'; };
                tr.innerHTML =
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][label]" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][sublabel]" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][badge]" placeholder="Destacado" style="width:100%;" /></td>' +
                    sel('other') + sel('competitor') +
                    '<td><select name="mp_landing[comparisonRows]['+i+'][us]" style="width:100%;"><option value="yes" selected>Sí</option><option value="partial">Parcial</option><option value="no">No</option></select></td>' +
                    '<td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                compBody.appendChild(tr);
            });
        }

        var cardsWrap = document.getElementById('mp-land-cards-wrap');
        var cardAdd = document.getElementById('mp-land-card-add');
        var cardIdx = cardsWrap ? cardsWrap.querySelectorAll('.mp-land-card-row').length : 0;
        if (cardsWrap && cardAdd) {
            cardAdd.addEventListener('click', function(){
                var i = cardIdx++;
                var div = document.createElement('div');
                div.className = 'mp-land-card-row';
                div.style.cssText = 'border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fcfcfd;';
                div.innerHTML =
                    '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
                    '<label><input type="checkbox" name="mp_landing[pricingCards]['+i+'][highlighted]" value="1" /> <strong>Tarjeta destacada</strong></label>' +
                    '<button type="button" class="button-link-delete mp-land-remove-card" style="border:0;background:none;cursor:pointer;">Quitar</button></div>' +
                    '<p style="margin:4px 0;"><input type="text" name="mp_landing[pricingCards]['+i+'][title]" placeholder="Título" style="width:100%;font-weight:600;" /></p>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr 70px;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][price]" placeholder="Precio" />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][originalPrice]" placeholder="Tachado opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][period]" value="/mes" placeholder="/mes" /></div>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][promoTitle]" placeholder="Título promo opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][promoPrice]" placeholder="Precio promo opc." /></div>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Bullets (1 por línea):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][bullets]" rows="3" style="width:100%;"></textarea>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Notas al pie (1 por línea):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][footnotes]" rows="2" style="width:100%;"></textarea>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][ctaLabel]" placeholder="Texto botón opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][ctaUrl]" placeholder="#landing-auth-card" /></div>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Datos transferencia (opcional):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][transferInfo]" rows="2" style="width:100%;"></textarea>';
                cardsWrap.appendChild(div);
            });
        }

        document.addEventListener('click', function(e){
            if (e.target && e.target.classList.contains('mp-land-remove')) {
                var tr = e.target.closest('tr'); if (tr) tr.remove();
            }
            if (e.target && e.target.classList.contains('mp-land-remove-card')) {
                var c = e.target.closest('.mp-land-card-row'); if (c) c.remove();
            }
        });
    })();
    </script>
    <?php
}

/**
 * Handles saving CMS content for the unified activation & campaign landing.
 */
function mp_campaigns_handle_save_landing() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_save_landing', 'mp_landing_nonce');

    $raw   = isset($_POST['mp_landing']) && is_array($_POST['mp_landing']) ? $_POST['mp_landing'] : array();
    $clean = mp_campaigns_sanitize_landing_content($raw);
    update_option(MP_CAMPAIGNS_LANDING_OPTION, $clean, false);

    mp_campaigns_admin_redirect('saved', 'landing', 'Contenido de la landing guardado correctamente.');
}
add_action('admin_post_mp_campaigns_save_landing', 'mp_campaigns_handle_save_landing');

/**
 * Restores default CMS copy for the campaign landing.
 */
function mp_campaigns_handle_reset_landing() {
    if (!mp_campaigns_current_user_can()) {
        wp_die('No tienes permisos.', 403);
    }
    check_admin_referer('mp_campaigns_reset_landing', 'mp_landing_reset_nonce');

    delete_option(MP_CAMPAIGNS_LANDING_OPTION);
    mp_campaigns_admin_redirect('updated', 'landing', 'Landing restaurada a los textos por defecto.');
}
add_action('admin_post_mp_campaigns_reset_landing', 'mp_campaigns_handle_reset_landing');

/**
 * Tab 5: Editable CMS for the unified activation & "Por qué elegirnos" campaign landing.
 */
function mp_campaigns_render_landing_tab() {
    $data        = mp_campaigns_get_landing_content(false);
    $icon_opts   = mp_campaigns_get_landing_icon_choices();
    $preview_url = mp_campaigns_get_frontend_url() . '/activar-perfil';
    $alt_url     = mp_campaigns_get_frontend_url() . '/por-que-nosotros';
    $features    = isset($data['features']) && is_array($data['features']) ? array_values($data['features']) : array();
    $cards       = isset($data['pricingCards']) && is_array($data['pricingCards']) ? array_values($data['pricingCards']) : array();
    $comp_rows   = isset($data['comparisonRows']) && is_array($data['comparisonRows']) ? array_values($data['comparisonRows']) : array();
    ?>
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px;">
        <p class="description" style="margin:0;">
            Edita todos los textos, características, tarjetas de planes y tabla comparativa de la landing unificada. Usa <code>{{sitio}}</code> para insertar automáticamente el nombre de la marca.
        </p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener" class="button">Ver /activar-perfil</a>
            <a href="<?php echo esc_url($alt_url); ?>" target="_blank" rel="noopener" class="button">Ver /por-que-nosotros</a>
        </div>
    </div>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:1120px;">
        <input type="hidden" name="action" value="mp_campaigns_save_landing" />
        <?php wp_nonce_field('mp_campaigns_save_landing', 'mp_landing_nonce'); ?>

        <!-- HERO -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">1. Hero y Formulario de Acceso / Activación</h3>
            <table class="form-table" style="margin:0;">
                <tr>
                    <th scope="row">Título principal</th>
                    <td><input type="text" name="mp_landing[heroTitle]" value="<?php echo esc_attr($data['heroTitle']); ?>" style="width:100%;" /></td>
                </tr>
                <tr>
                    <th scope="row">Bajada / párrafo</th>
                    <td><textarea name="mp_landing[heroSubtitle]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroSubtitle']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Botones formulario</th>
                    <td style="display:flex;gap:12px;flex-wrap:wrap;">
                        <label>Login (ya sembrada): <input type="text" name="mp_landing[heroCtaLogin]" value="<?php echo esc_attr($data['heroCtaLogin']); ?>" /></label>
                        <label>Activación (pendiente): <input type="text" name="mp_landing[heroCtaActivate]" value="<?php echo esc_attr($data['heroCtaActivate']); ?>" /></label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Nota cuentas activas</th>
                    <td><textarea name="mp_landing[heroFormNoteActive]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroFormNoteActive']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Nota activación pendiente</th>
                    <td><textarea name="mp_landing[heroFormNotePending]" rows="2" style="width:100%;"><?php echo esc_textarea($data['heroFormNotePending']); ?></textarea></td>
                </tr>
            </table>
        </div>

        <!-- FEATURES REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">2. Características Principales (Repeater)</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr 220px;gap:10px;margin-bottom:12px;">
                <div><label><strong>Título sección</strong><br /><input type="text" name="mp_landing[featuresTitle]" value="<?php echo esc_attr($data['featuresTitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Bajada sección</strong><br /><input type="text" name="mp_landing[featuresSubtitle]" value="<?php echo esc_attr($data['featuresSubtitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Texto botón perfil</strong><br /><input type="text" name="mp_landing[featuresCtaLabel]" value="<?php echo esc_attr($data['featuresCtaLabel']); ?>" style="width:100%;" /></label></div>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th style="width:150px;">Ícono</th>
                        <th style="width:240px;">Título</th>
                        <th>Descripción</th>
                        <th style="width:90px;">Ancho 2 col</th>
                        <th style="width:65px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-land-features-body">
                    <?php foreach ($features as $i => $f) : ?>
                        <tr class="mp-land-feat-row">
                            <td>
                                <select name="mp_landing[features][<?php echo (int) $i; ?>][icon]" style="width:100%;">
                                    <?php foreach ($icon_opts as $ik => $il) : ?>
                                        <option value="<?php echo esc_attr($ik); ?>" <?php selected($f['icon'] ?? 'star', $ik); ?>><?php echo esc_html($il); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="mp_landing[features][<?php echo (int) $i; ?>][title]" value="<?php echo esc_attr($f['title'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><textarea name="mp_landing[features][<?php echo (int) $i; ?>][description]" rows="2" style="width:100%;"><?php echo esc_textarea($f['description'] ?? ''); ?></textarea></td>
                            <td style="text-align:center;"><input type="checkbox" name="mp_landing[features][<?php echo (int) $i; ?>][fullWidth]" value="1" <?php checked(!empty($f['fullWidth'])); ?> /></td>
                            <td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-feat-add">+ Agregar característica</button></p>
        </div>

        <!-- PRICING CARDS REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">3. Tarjetas de Planes / Comparativa de Precios (Repeater)</h3>
            <p style="margin:0 0 12px;"><label><strong>Título sección:</strong> <input type="text" name="mp_landing[pricingTitle]" value="<?php echo esc_attr($data['pricingTitle']); ?>" class="regular-text" /></label></p>
            <div id="mp-land-cards-wrap" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(310px,1fr));gap:12px;">
                <?php foreach ($cards as $ci => $card) : ?>
                    <div class="mp-land-card-row" style="border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fcfcfd;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <label><input type="checkbox" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][highlighted]" value="1" <?php checked(!empty($card['highlighted'])); ?> /> <strong>Tarjeta destacada</strong></label>
                            <button type="button" class="button-link-delete mp-land-remove-card" style="border:0;background:none;cursor:pointer;">Quitar</button>
                        </div>
                        <p style="margin:4px 0;"><input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][title]" value="<?php echo esc_attr($card['title'] ?? ''); ?>" placeholder="Título (ej: {{sitio}})" style="width:100%;font-weight:600;" /></p>
                        <div style="display:grid;grid-template-columns:1fr 1fr 70px;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][price]" value="<?php echo esc_attr($card['price'] ?? ''); ?>" placeholder="Precio" />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][originalPrice]" value="<?php echo esc_attr($card['originalPrice'] ?? ''); ?>" placeholder="Tachado opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][period]" value="<?php echo esc_attr($card['period'] ?? '/mes'); ?>" placeholder="/mes" />
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][promoTitle]" value="<?php echo esc_attr($card['promoTitle'] ?? ''); ?>" placeholder="Título promo opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][promoPrice]" value="<?php echo esc_attr($card['promoPrice'] ?? ''); ?>" placeholder="Precio promo opc." />
                        </div>
                        <p style="margin:6px 0 2px;"><small><strong>Bullets (1 por línea):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][bullets]" rows="3" style="width:100%;"><?php echo esc_textarea(implode("\n", is_array($card['bullets'] ?? null) ? $card['bullets'] : array())); ?></textarea>
                        <p style="margin:6px 0 2px;"><small><strong>Notas al pie (1 por línea):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][footnotes]" rows="2" style="width:100%;"><?php echo esc_textarea(implode("\n", is_array($card['footnotes'] ?? null) ? $card['footnotes'] : array())); ?></textarea>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][ctaLabel]" value="<?php echo esc_attr($card['ctaLabel'] ?? ''); ?>" placeholder="Texto botón opc." />
                            <input type="text" name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][ctaUrl]" value="<?php echo esc_attr($card['ctaUrl'] ?? ''); ?>" placeholder="#landing-auth-card" />
                        </div>
                        <p style="margin:6px 0 2px;"><small><strong>Datos transferencia (opcional):</strong></small></p>
                        <textarea name="mp_landing[pricingCards][<?php echo (int) $ci; ?>][transferInfo]" rows="2" style="width:100%;"><?php echo esc_textarea($card['transferInfo'] ?? ''); ?></textarea>
                    </div>
                <?php endforeach; ?>
            </div>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-card-add">+ Agregar tarjeta</button></p>
        </div>

        <!-- COMPARISON TABLE REPEATER -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">4. Tabla Comparativa (Repeater)</h3>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:12px;">
                <div><label><strong>Título tabla</strong><br /><input type="text" name="mp_landing[comparisonTitle]" value="<?php echo esc_attr($data['comparisonTitle']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 1</strong><br /><input type="text" name="mp_landing[colOtherLabel]" value="<?php echo esc_attr($data['colOtherLabel']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 2</strong><br /><input type="text" name="mp_landing[colCompetitorLabel]" value="<?php echo esc_attr($data['colCompetitorLabel']); ?>" style="width:100%;" /></label></div>
                <div><label><strong>Columna 3 (nosotros)</strong><br /><input type="text" name="mp_landing[colUsLabel]" value="<?php echo esc_attr($data['colUsLabel']); ?>" style="width:100%;" /></label></div>
            </div>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>Característica</th>
                        <th style="width:200px;">Subtítulo opc.</th>
                        <th style="width:110px;">Badge opc.</th>
                        <th style="width:90px;">Col 1</th>
                        <th style="width:90px;">Col 2</th>
                        <th style="width:90px;">Col 3</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody id="mp-land-comp-body">
                    <?php foreach ($comp_rows as $ri => $cr) : ?>
                        <tr class="mp-land-comp-row">
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][label]" value="<?php echo esc_attr($cr['label'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][sublabel]" value="<?php echo esc_attr($cr['sublabel'] ?? ''); ?>" style="width:100%;" /></td>
                            <td><input type="text" name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][badge]" value="<?php echo esc_attr($cr['badge'] ?? ''); ?>" placeholder="Destacado" style="width:100%;" /></td>
                            <?php foreach (array('other', 'competitor', 'us') as $ck) : ?>
                                <td>
                                    <select name="mp_landing[comparisonRows][<?php echo (int) $ri; ?>][<?php echo esc_attr($ck); ?>]" style="width:100%;">
                                        <option value="yes" <?php selected($cr[$ck] ?? 'no', 'yes'); ?>>Sí</option>
                                        <option value="partial" <?php selected($cr[$ck] ?? 'no', 'partial'); ?>>Parcial</option>
                                        <option value="no" <?php selected($cr[$ck] ?? 'no', 'no'); ?>>No</option>
                                    </select>
                                </td>
                            <?php endforeach; ?>
                            <td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin:10px 0 0;"><button type="button" class="button" id="mp-land-comp-add">+ Agregar fila comparativa</button></p>
        </div>

        <!-- FINAL CTA -->
        <div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
            <h3 style="margin:0 0 12px;">5. CTA Final</h3>
            <table class="form-table" style="margin:0;">
                <tr>
                    <th scope="row">Título final</th>
                    <td><input type="text" name="mp_landing[finalCtaTitle]" value="<?php echo esc_attr($data['finalCtaTitle']); ?>" style="width:100%;" /></td>
                </tr>
                <tr>
                    <th scope="row">Párrafo final</th>
                    <td><textarea name="mp_landing[finalCtaSubtitle]" rows="2" style="width:100%;"><?php echo esc_textarea($data['finalCtaSubtitle']); ?></textarea></td>
                </tr>
                <tr>
                    <th scope="row">Botón final</th>
                    <td style="display:flex;gap:12px;flex-wrap:wrap;">
                        <label>Texto: <input type="text" name="mp_landing[finalCtaButtonLabel]" value="<?php echo esc_attr($data['finalCtaButtonLabel']); ?>" /></label>
                        <label>Destino: <input type="text" name="mp_landing[finalCtaButtonUrl]" value="<?php echo esc_attr($data['finalCtaButtonUrl']); ?>" placeholder="#landing-auth-card" /></label>
                    </td>
                </tr>
            </table>
        </div>

        <div style="display:flex;align-items:center;gap:10px;justify-content:space-between;">
            <button type="submit" class="button button-primary button-large">Guardar Landing Campaña</button>
        </div>
    </form>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:1120px;margin-top:-34px;text-align:right;" onsubmit="return confirm('¿Restaurar todos los textos y tablas de la landing a los valores por defecto?');">
        <input type="hidden" name="action" value="mp_campaigns_reset_landing" />
        <?php wp_nonce_field('mp_campaigns_reset_landing', 'mp_landing_reset_nonce'); ?>
        <button type="submit" class="button button-secondary">Restaurar textos por defecto</button>
    </form>

    <script>
    (function(){
        var iconOptionsHtml = <?php
        $opt_html = '';
        foreach ($icon_opts as $ik => $il) {
            $opt_html .= '<option value="' . esc_attr($ik) . '">' . esc_html($il) . '</option>';
        }
        echo wp_json_encode($opt_html);
        ?>;

        var featBody = document.getElementById('mp-land-features-body');
        var featAdd = document.getElementById('mp-land-feat-add');
        var featIdx = featBody ? featBody.querySelectorAll('.mp-land-feat-row').length : 0;
        if (featBody && featAdd) {
            featAdd.addEventListener('click', function(){
                var i = featIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-land-feat-row';
                tr.innerHTML =
                    '<td><select name="mp_landing[features]['+i+'][icon]" style="width:100%;">'+iconOptionsHtml+'</select></td>' +
                    '<td><input type="text" name="mp_landing[features]['+i+'][title]" style="width:100%;" /></td>' +
                    '<td><textarea name="mp_landing[features]['+i+'][description]" rows="2" style="width:100%;"></textarea></td>' +
                    '<td style="text-align:center;"><input type="checkbox" name="mp_landing[features]['+i+'][fullWidth]" value="1" /></td>' +
                    '<td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                featBody.appendChild(tr);
            });
        }

        var compBody = document.getElementById('mp-land-comp-body');
        var compAdd = document.getElementById('mp-land-comp-add');
        var compIdx = compBody ? compBody.querySelectorAll('.mp-land-comp-row').length : 0;
        if (compBody && compAdd) {
            compAdd.addEventListener('click', function(){
                var i = compIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-land-comp-row';
                var sel = function(k){ return '<td><select name="mp_landing[comparisonRows]['+i+']['+k+']" style="width:100%;"><option value="yes">Sí</option><option value="partial">Parcial</option><option value="no" selected>No</option></select></td>'; };
                tr.innerHTML =
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][label]" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][sublabel]" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_landing[comparisonRows]['+i+'][badge]" placeholder="Destacado" style="width:100%;" /></td>' +
                    sel('other') + sel('competitor') +
                    '<td><select name="mp_landing[comparisonRows]['+i+'][us]" style="width:100%;"><option value="yes" selected>Sí</option><option value="partial">Parcial</option><option value="no">No</option></select></td>' +
                    '<td><button type="button" class="button-link-delete mp-land-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                compBody.appendChild(tr);
            });
        }

        var cardsWrap = document.getElementById('mp-land-cards-wrap');
        var cardAdd = document.getElementById('mp-land-card-add');
        var cardIdx = cardsWrap ? cardsWrap.querySelectorAll('.mp-land-card-row').length : 0;
        if (cardsWrap && cardAdd) {
            cardAdd.addEventListener('click', function(){
                var i = cardIdx++;
                var div = document.createElement('div');
                div.className = 'mp-land-card-row';
                div.style.cssText = 'border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fcfcfd;';
                div.innerHTML =
                    '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">' +
                    '<label><input type="checkbox" name="mp_landing[pricingCards]['+i+'][highlighted]" value="1" /> <strong>Tarjeta destacada</strong></label>' +
                    '<button type="button" class="button-link-delete mp-land-remove-card" style="border:0;background:none;cursor:pointer;">Quitar</button></div>' +
                    '<p style="margin:4px 0;"><input type="text" name="mp_landing[pricingCards]['+i+'][title]" placeholder="Título" style="width:100%;font-weight:600;" /></p>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr 70px;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][price]" placeholder="Precio" />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][originalPrice]" placeholder="Tachado opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][period]" value="/mes" placeholder="/mes" /></div>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][promoTitle]" placeholder="Título promo opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][promoPrice]" placeholder="Precio promo opc." /></div>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Bullets (1 por línea):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][bullets]" rows="3" style="width:100%;"></textarea>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Notas al pie (1 por línea):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][footnotes]" rows="2" style="width:100%;"></textarea>' +
                    '<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin:4px 0;">' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][ctaLabel]" placeholder="Texto botón opc." />' +
                    '<input type="text" name="mp_landing[pricingCards]['+i+'][ctaUrl]" placeholder="#landing-auth-card" /></div>' +
                    '<p style="margin:6px 0 2px;"><small><strong>Datos transferencia (opcional):</strong></small></p>' +
                    '<textarea name="mp_landing[pricingCards]['+i+'][transferInfo]" rows="2" style="width:100%;"></textarea>';
                cardsWrap.appendChild(div);
            });
        }

        document.addEventListener('click', function(e){
            if (e.target && e.target.classList.contains('mp-land-remove')) {
                var tr = e.target.closest('tr'); if (tr) tr.remove();
            }
            if (e.target && e.target.classList.contains('mp-land-remove-card')) {
                var c = e.target.closest('.mp-land-card-row'); if (c) c.remove();
            }
        });
    })();
    </script>
    <?php
}
