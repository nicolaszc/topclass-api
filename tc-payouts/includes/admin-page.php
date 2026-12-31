<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the Vendor Payouts admin screen:
 * - For full admins when Plataforma (mp-site-config) is active: submenu under Plataforma.
 * - Otherwise (e.g. future collaborator role with mp_manage_payouts): standalone top-level menu.
 */
function mp_payouts_register_admin_page() {
    $has_platform_menu = current_user_can('manage_options') && menu_page_url('mp-site-config', false) !== '';

    if ($has_platform_menu) {
        add_submenu_page(
            'mp-site-config',
            'Liquidaciones',
            'Liquidaciones',
            MP_PAYOUTS_CAP,
            'mp-vendor-payouts',
            'mp_payouts_render_admin_page'
        );
    } else {
        add_menu_page(
            'Liquidaciones',
            'Liquidaciones',
            MP_PAYOUTS_CAP,
            'mp-vendor-payouts',
            'mp_payouts_render_admin_page',
            'dashicons-bank',
            59
        );
    }
}
add_action('admin_menu', 'mp_payouts_register_admin_page', 21);

/**
 * Redirects back to the payouts admin page with a notice flag.
 */
function mp_payouts_admin_redirect($notice, $tab = 'float', $msg = '') {
    $args = array(
        'page'      => 'mp-vendor-payouts',
        'tab'       => sanitize_key((string) $tab),
        'mp_notice' => sanitize_key((string) $notice),
    );
    if ($msg !== '') {
        $args['mp_msg'] = rawurlencode($msg);
    }
    wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
    exit;
}

/**
 * Saves global payout settings.
 */
function mp_payouts_handle_save_settings() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para modificar esta configuración.', 403);
    }
    check_admin_referer('mp_payouts_save_settings', 'mp_payouts_settings_nonce');

    $raw       = isset($_POST['mp_payouts']) && is_array($_POST['mp_payouts']) ? $_POST['mp_payouts'] : array();
    $sanitized = mp_payouts_sanitize_settings($raw);
    update_option(MP_PAYOUTS_OPTION_KEY, $sanitized, false);

    mp_payouts_admin_redirect('settings_saved', 'float');
}
add_action('admin_post_mp_payouts_save_settings', 'mp_payouts_handle_save_settings');

/**
 * Backfills historical completed WooCommerce orders into the ledger and reconciles statuses.
 */
function mp_payouts_handle_sync_orders() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para ejecutar esta acción.', 403);
    }
    check_admin_referer('mp_payouts_sync_orders', 'mp_payouts_sync_nonce');

    $count = mp_payouts_backfill_orders(200);
    mp_payouts_admin_redirect('synced', 'float', sprintf('Sincronización completada (%d registro(s) nuevo(s)).', $count));
}
add_action('admin_post_mp_payouts_sync_orders', 'mp_payouts_handle_sync_orders');

/**
 * Generates a settlement batch for a vendor's eligible balance.
 */
function mp_payouts_handle_create_batch() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para generar liquidaciones.', 403);
    }
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_payouts_create_batch_' . $vendor_id, 'mp_payouts_batch_nonce');

    $apply_netting   = !empty($_POST['apply_netting']);
    $bypass_cooldown = !empty($_POST['bypass_cooldown']);

    $batch = mp_payouts_create_batch_for_vendor($vendor_id, $apply_netting, $bypass_cooldown);
    if (is_wp_error($batch)) {
        mp_payouts_admin_redirect('error', 'float', $batch->get_error_message());
    }

    mp_payouts_admin_redirect('batch_created', 'batches', sprintf('Lote %s generado por %s.', $batch->batch_code, mp_payouts_format_clp($batch->payout_total)));
}
add_action('admin_post_mp_payouts_create_batch', 'mp_payouts_handle_create_batch');

/**
 * Handles batch actions: mark paid or cancel.
 */
function mp_payouts_handle_batch_action() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para gestionar lotes.', 403);
    }
    $batch_id = isset($_POST['batch_id']) ? absint($_POST['batch_id']) : 0;
    $op       = isset($_POST['batch_op']) ? sanitize_key((string) $_POST['batch_op']) : '';
    check_admin_referer('mp_payouts_batch_action_' . $batch_id, 'mp_payouts_ba_nonce');

    if ($op === 'mark_paid') {
        $ref   = isset($_POST['transfer_ref']) ? (string) wp_unslash($_POST['transfer_ref']) : '';
        $notes = isset($_POST['notes']) ? (string) wp_unslash($_POST['notes']) : '';
        $res   = mp_payouts_mark_batch_paid($batch_id, $ref, $notes);
        if (is_wp_error($res)) {
            mp_payouts_admin_redirect('error', 'batches', $res->get_error_message());
        }
        mp_payouts_admin_redirect('batch_paid', 'batches');
    } elseif ($op === 'cancel') {
        $res = mp_payouts_cancel_batch($batch_id);
        if (is_wp_error($res)) {
            mp_payouts_admin_redirect('error', 'batches', $res->get_error_message());
        }
        mp_payouts_admin_redirect('batch_cancelled', 'batches');
    }

    mp_payouts_admin_redirect('error', 'batches', 'Acción inválida.');
}
add_action('admin_post_mp_payouts_batch_action', 'mp_payouts_handle_batch_action');

/**
 * Streams bank payout CSV for one batch or all pending batches.
 */
function mp_payouts_handle_export_csv() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para exportar nóminas.', 403);
    }
    check_admin_referer('mp_payouts_export_csv', 'mp_payouts_csv_nonce');

    $batch_id = isset($_GET['batch_id']) ? absint($_GET['batch_id']) : 0;
    if ($batch_id > 0) {
        $batch = mp_payouts_db_get_batch($batch_id);
        if (!$batch) {
            wp_die('Lote no encontrado.', 404);
        }
        mp_payouts_stream_batches_csv(array($batch), 'remesa-' . $batch->batch_code . '.csv');
    }

    $batches = mp_payouts_db_get_batches(array('status' => 'pending', 'limit' => 500));
    mp_payouts_stream_batches_csv($batches, 'remesas-pendientes-' . current_time('Ymd') . '.csv');
}
add_action('admin_post_mp_payouts_export_csv', 'mp_payouts_handle_export_csv');

/**
 * Handles ledger entry actions (release frozen or cancel refunded).
 */
function mp_payouts_handle_ledger_action() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para modificar el libro mayor.', 403);
    }
    $entry_id = isset($_POST['entry_id']) ? absint($_POST['entry_id']) : 0;
    $op       = isset($_POST['ledger_op']) ? sanitize_key((string) $_POST['ledger_op']) : '';
    check_admin_referer('mp_payouts_ledger_action_' . $entry_id, 'mp_payouts_la_nonce');

    if ($op === 'release') {
        mp_payouts_release_frozen_entry($entry_id);
        mp_payouts_admin_redirect('ledger_updated', 'ledger', 'Registro liberado del congelamiento.');
    } elseif ($op === 'cancel') {
        $entry = mp_payouts_db_get_ledger($entry_id);
        if ($entry && !in_array($entry->status, array('paid', 'batched'), true)) {
            mp_payouts_db_update_ledger($entry_id, array(
                'status'        => 'cancelled',
                'freeze_reason' => 'Cancelado manualmente por administrador.',
            ));
        }
        mp_payouts_admin_redirect('ledger_updated', 'ledger', 'Registro cancelado.');
    }

    mp_payouts_admin_redirect('error', 'ledger', 'Acción inválida.');
}
add_action('admin_post_mp_payouts_ledger_action', 'mp_payouts_handle_ledger_action');

/**
 * Renders status badge HTML for ledger or batch statuses.
 */
function mp_payouts_render_status_badge($status) {
    $meta = mp_payouts_get_status_meta($status);
    return sprintf(
        '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:%s;color:%s;border:1px solid %s;">%s</span>',
        esc_attr($meta['bg']),
        esc_attr($meta['color']),
        esc_attr($meta['border']),
        esc_html($meta['label'])
    );
}

/**
 * Renders flash admin notice banner.
 */
function mp_payouts_render_notice() {
    if (empty($_GET['mp_notice'])) {
        return;
    }
    $code = sanitize_key((string) $_GET['mp_notice']);
    $msg  = isset($_GET['mp_msg']) ? sanitize_text_field(rawurldecode((string) $_GET['mp_msg'])) : '';

    $map = array(
        'settings_saved'  => array('success', 'Configuración de liquidaciones guardada.'),
        'synced'          => array('success', $msg !== '' ? $msg : 'Sincronización completada.'),
        'batch_created'   => array('success', $msg !== '' ? $msg : 'Lote creado correctamente.'),
        'batch_paid'      => array('success', 'Lote marcado como transferido.'),
        'batch_cancelled' => array('success', 'Lote cancelado. Los saldos volvieron a "Listo para transferir".'),
        'ledger_updated'  => array('success', $msg !== '' ? $msg : 'Registro actualizado.'),
        'error'           => array('error', $msg !== '' ? $msg : 'Ocurrió un error al procesar la acción.'),
    );

    if (!isset($map[$code])) {
        return;
    }
    list($type, $text) = $map[$code];
    echo '<div class="notice ' . esc_attr($type === 'error' ? 'notice-error' : 'notice-success') . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
}

/**
 * Main router for the Vendor Payouts admin screen.
 */
function mp_payouts_render_admin_page() {
    if (!mp_payouts_current_user_can()) {
        wp_die('No tienes permisos para acceder a esta sección.', 403);
    }

    $tab      = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'float';
    $base_url = admin_url('admin.php?page=mp-vendor-payouts');
    if (!in_array($tab, array('float', 'batches', 'ledger'), true)) {
        $tab = 'float';
    }
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Liquidaciones y Remesas</h1>
        <hr class="wp-header-end" />

        <?php mp_payouts_render_notice(); ?>

        <h2 class="nav-tab-wrapper" style="margin-bottom:16px;">
            <a href="<?php echo esc_url(add_query_arg('tab', 'float', $base_url)); ?>" class="nav-tab <?php echo $tab === 'float' ? 'nav-tab-active' : ''; ?>">Float y Pendientes</a>
            <a href="<?php echo esc_url(add_query_arg('tab', 'batches', $base_url)); ?>" class="nav-tab <?php echo $tab === 'batches' ? 'nav-tab-active' : ''; ?>">Lotes de Remesas</a>
            <a href="<?php echo esc_url(add_query_arg('tab', 'ledger', $base_url)); ?>" class="nav-tab <?php echo $tab === 'ledger' ? 'nav-tab-active' : ''; ?>">Libro Mayor (Ledger)</a>
        </h2>

        <?php
        if ($tab === 'batches') {
            mp_payouts_render_batches_tab();
        } elseif ($tab === 'ledger') {
            mp_payouts_render_ledger_tab();
        } else {
            mp_payouts_render_float_tab();
        }
        ?>
    </div>
    <?php
}

/**
 * Renders Tab 1: Global settings, float liquidity KPIs, and vendor payout queue.
 */
function mp_payouts_render_float_tab() {
    mp_payouts_reconcile_statuses();

    $settings   = mp_payouts_get_settings();
    $summary    = mp_payouts_get_float_summary();
    $msg_active = function_exists('mp_messaging_get_templates');

    global $wpdb;
    $ledger_table = mp_payouts_ledger_table();
    $vendor_ids   = $wpdb->get_col("SELECT DISTINCT vendor_id FROM {$ledger_table} ORDER BY vendor_id ASC");
    $vendor_ids   = is_array($vendor_ids) ? array_map('absint', $vendor_ids) : array();
    ?>
    <details style="margin:0 0 16px;background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:12px 16px;">
        <summary style="cursor:pointer;font-weight:600;font-size:14px;">
            Configuración global de retención (Float) y comisiones
            <span style="margin-left:10px;font-weight:400;color:#555;">
                Retención: <?php echo (int) $settings['hold_days_content']; ?>d cont. / <?php echo (int) $settings['hold_days_service']; ?>d serv. ·
                Comisión: <?php echo esc_html((string) $settings['commission_pct_content']); ?>% / <?php echo esc_html((string) $settings['commission_pct_service']); ?>%
            </span>
        </summary>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:14px;">
            <input type="hidden" name="action" value="mp_payouts_save_settings" />
            <?php wp_nonce_field('mp_payouts_save_settings', 'mp_payouts_settings_nonce'); ?>

            <table class="form-table" style="margin-top:0;">
                <tr>
                    <th scope="row">Retención contenido digital</th>
                    <td><input type="number" min="0" max="365" name="mp_payouts[hold_days_content]" value="<?php echo (int) $settings['hold_days_content']; ?>" class="small-text" /> días desde el pago antes de liberar</td>
                </tr>
                <tr>
                    <th scope="row">Retención servicio presencial</th>
                    <td><input type="number" min="0" max="365" name="mp_payouts[hold_days_service]" value="<?php echo (int) $settings['hold_days_service']; ?>" class="small-text" /> días después del V°B° (o ventana de gracia)</td>
                </tr>
                <tr>
                    <th scope="row">Ventana de gracia V°B°</th>
                    <td><input type="number" min="1" max="336" name="mp_payouts[service_vb_grace_hours]" value="<?php echo (int) $settings['service_vb_grace_hours']; ?>" class="small-text" /> horas sin disputa para dar por OK un servicio</td>
                </tr>
                <tr>
                    <th scope="row">Comisión plataforma (%)</th>
                    <td>
                        Contenido: <input type="number" min="0" max="90" step="0.5" name="mp_payouts[commission_pct_content]" value="<?php echo esc_attr((string) $settings['commission_pct_content']); ?>" class="small-text" />% &nbsp;|&nbsp;
                        Servicio: <input type="number" min="0" max="90" step="0.5" name="mp_payouts[commission_pct_service]" value="<?php echo esc_attr((string) $settings['commission_pct_service']); ?>" class="small-text" />%
                    </td>
                </tr>
                <tr>
                    <th scope="row">Resguardo cambio de banco</th>
                    <td><input type="number" min="0" max="168" name="mp_payouts[bank_change_cooldown_hours]" value="<?php echo (int) $settings['bank_change_cooldown_hours']; ?>" class="small-text" /> horas de bloqueo antifraude tras editar cuenta bancaria</td>
                </tr>
                <tr>
                    <th scope="row">Neteo con Cobros Vendors</th>
                    <td>
                        <label>
                            <input type="checkbox" name="mp_payouts[enable_billing_netting]" value="1" <?php checked(!empty($settings['enable_billing_netting'])); ?> />
                            Pre-marcar descuento automático de mensualidades/cuotas vencidas al generar lotes
                        </label>
                    </td>
                </tr>
                <?php if ($msg_active) : ?>
                    <tr>
                        <th scope="row">Plantilla: Remesa enviada</th>
                        <td>
                            <select name="mp_payouts[payout_template_id]" style="min-width:220px;">
                                <option value="0">— Automático según uso (payout_sent) —</option>
                                <?php foreach (mp_messaging_get_templates(array('limit' => 200)) as $tpl) : ?>
                                    <option value="<?php echo (int) $tpl->ID; ?>" <?php selected((int) $settings['payout_template_id'], (int) $tpl->ID); ?>><?php echo esc_html($tpl->post_title); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                <?php endif; ?>
            </table>
            <p class="submit" style="margin:0;padding:0;display:flex;gap:10px;align-items:center;">
                <button type="submit" class="button button-primary">Guardar configuración</button>
            </p>
        </form>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;padding-top:12px;border-top:1px solid #eee;">
            <input type="hidden" name="action" value="mp_payouts_sync_orders" />
            <?php wp_nonce_field('mp_payouts_sync_orders', 'mp_payouts_sync_nonce'); ?>
            <button type="submit" class="button">Sincronizar órdenes completadas previas</button>
            <span class="description" style="margin-left:6px;">Importa al libro mayor ventas anteriores a la activación de este plugin (idempotente).</span>
        </form>
    </details>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:12px;margin:16px 0;">
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #d97706;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">En retención (Float actual)</div>
            <div style="font-size:20px;font-weight:700;color:#92400e;margin-top:4px;"><?php echo esc_html(mp_payouts_format_clp($summary['total_holding'])); ?></div>
            <div style="font-size:11px;color:#666;margin-top:4px;">+ <?php echo esc_html(mp_payouts_format_clp($summary['awaiting_vb'])); ?> esperando V°B°</div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Por liberarse (7 / 15 / 30d)</div>
            <div style="font-size:14px;font-weight:700;margin-top:6px;">
                7d: <?php echo esc_html(mp_payouts_format_clp($summary['releasing_7d'])); ?><br />
                15d: <?php echo esc_html(mp_payouts_format_clp($summary['releasing_15d'])); ?><br />
                30d: <?php echo esc_html(mp_payouts_format_clp($summary['releasing_30d'])); ?>
            </div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #16a34a;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Listo para transferir</div>
            <div style="font-size:20px;font-weight:700;color:#166534;margin-top:4px;"><?php echo esc_html(mp_payouts_format_clp($summary['eligible_now'])); ?></div>
            <div style="font-size:11px;color:#666;margin-top:4px;">En lotes pendientes: <?php echo esc_html(mp_payouts_format_clp($summary['batched_pending'])); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #dc2626;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Congelado (disputas)</div>
            <div style="font-size:20px;font-weight:700;color:#991b1b;margin-top:4px;"><?php echo esc_html(mp_payouts_format_clp($summary['frozen'])); ?></div>
        </div>
        <div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #6366f1;border-radius:6px;padding:12px 16px;">
            <div style="font-size:12px;color:#555;">Comisión plataforma</div>
            <div style="font-size:20px;font-weight:700;color:#3730a3;margin-top:4px;"><?php echo esc_html(mp_payouts_format_clp($summary['total_commission_earned'])); ?></div>
            <div style="font-size:11px;color:#666;margin-top:4px;">Transferido: <?php echo esc_html(mp_payouts_format_clp($summary['total_paid_out'])); ?></div>
        </div>
    </div>

    <h3 style="margin:18px 0 10px;">Cola de liquidación por vendor</h3>
    <table class="widefat striped">
        <thead>
            <tr>
                <th>Vendor</th>
                <th>Cuenta bancaria</th>
                <th style="text-align:right;">Esperando V°B°</th>
                <th style="text-align:right;">En retención</th>
                <th style="text-align:right;">Listo para transferir</th>
                <th style="text-align:right;">Deuda Cobros</th>
                <th style="width:240px;">Acción</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($vendor_ids)) : ?>
                <tr><td colspan="7" style="text-align:center;color:#666;padding:20px;">Aún no hay movimientos registrados en el libro mayor.</td></tr>
            <?php else : ?>
                <?php foreach ($vendor_ids as $vid) :
                    $bal  = mp_payouts_get_vendor_balances($vid);
                    $bank = mp_payouts_get_vendor_bank($vid, false);
                    $debt = mp_payouts_get_vendor_billing_debt($vid);
                    $name = mp_payouts_get_vendor_display_name($vid) ?: ('Vendor #' . $vid);
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($name); ?></strong></td>
                        <td>
                            <?php if ($bank['is_complete']) : ?>
                                <small>
                                    <?php echo esc_html($bank['country'] . ' · ' . $bank['bank_name'] . ' ' . $bank['account_masked']); ?>
                                    <?php if ($bank['in_cooldown']) : ?>
                                        <br /><span style="color:#9a3412;font-weight:600;">Resguardo hasta <?php echo esc_html($bank['cooldown_until']); ?></span>
                                    <?php endif; ?>
                                </small>
                            <?php else : ?>
                                <span style="color:#991b1b;font-size:12px;">Sin datos bancarios</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($bal['awaiting_vb'])); ?></td>
                        <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($bal['holding'])); ?></td>
                        <td style="text-align:right;">
                            <strong style="color:<?php echo $bal['eligible'] > 0 ? '#166534' : '#666'; ?>;">
                                <?php echo esc_html(mp_payouts_format_clp($bal['eligible'])); ?>
                            </strong>
                        </td>
                        <td style="text-align:right;">
                            <?php echo $debt['amount'] > 0 ? '<span style="color:#991b1b;font-weight:600;">' . esc_html(mp_payouts_format_clp($debt['amount'])) . '</span>' : '<span style="color:#888;">—</span>'; ?>
                        </td>
                        <td>
                            <?php if ($bal['eligible'] > 0 && $bank['is_complete']) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;flex-direction:column;gap:4px;">
                                    <input type="hidden" name="action" value="mp_payouts_create_batch" />
                                    <input type="hidden" name="vendor_id" value="<?php echo (int) $vid; ?>" />
                                    <?php wp_nonce_field('mp_payouts_create_batch_' . $vid, 'mp_payouts_batch_nonce'); ?>
                                    <?php if ($debt['amount'] > 0) : ?>
                                        <label style="font-size:11px;">
                                            <input type="checkbox" name="apply_netting" value="1" <?php checked(!empty($settings['enable_billing_netting'])); ?> />
                                            Descontar deuda cobros
                                        </label>
                                    <?php endif; ?>
                                    <?php if ($bank['in_cooldown']) : ?>
                                        <label style="font-size:11px;color:#9a3412;">
                                            <input type="checkbox" name="bypass_cooldown" value="1" />
                                            Omitir resguardo antifraude
                                        </label>
                                    <?php endif; ?>
                                    <button type="submit" class="button button-small button-primary">Generar lote</button>
                                </form>
                            <?php else : ?>
                                <span style="color:#888;font-size:12px;">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <?php
}

/**
 * Renders Tab 2: Settlement batches with CSV export and transfer confirmation.
 */
function mp_payouts_render_batches_tab() {
    $batches    = mp_payouts_db_get_batches(array('limit' => 150));
    $export_all = wp_nonce_url(
        add_query_arg(array('action' => 'mp_payouts_export_csv'), admin_url('admin-post.php')),
        'mp_payouts_export_csv',
        'mp_payouts_csv_nonce'
    );
    ?>
    <p style="margin:0 0 14px;">
        <a href="<?php echo esc_url($export_all); ?>" class="button button-primary">Exportar nómina pendientes (CSV)</a>
    </p>

    <table class="widefat striped">
        <thead>
            <tr>
                <th>Lote</th>
                <th>Vendor</th>
                <th>Cuenta</th>
                <th style="text-align:right;">Bruto</th>
                <th style="text-align:right;">Comisión</th>
                <th style="text-align:right;">Neteo Cobros</th>
                <th style="text-align:right;">A Transferir</th>
                <th>Estado</th>
                <th style="width:270px;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($batches)) : ?>
                <tr><td colspan="9" style="text-align:center;color:#666;padding:20px;">Aún no se han generado lotes de liquidación.</td></tr>
            <?php else : ?>
                <?php foreach ($batches as $batch) :
                    $snap       = json_decode((string) $batch->bank_snapshot_json, true);
                    $snap       = is_array($snap) ? $snap : array();
                    $export_one = wp_nonce_url(
                        add_query_arg(array('action' => 'mp_payouts_export_csv', 'batch_id' => (int) $batch->id), admin_url('admin-post.php')),
                        'mp_payouts_export_csv',
                        'mp_payouts_csv_nonce'
                    );
                    ?>
                    <tr>
                        <td>
                            <strong><?php echo esc_html($batch->batch_code); ?></strong>
                            <br /><small style="color:#666;"><?php echo esc_html(wp_date('d/m/Y H:i', strtotime($batch->created_at))); ?> · <?php echo (int) $batch->entries_count; ?> ítem(s)</small>
                        </td>
                        <td><?php echo esc_html(mp_payouts_get_vendor_display_name($batch->vendor_id) ?: ('#' . (int) $batch->vendor_id)); ?></td>
                        <td><small><?php echo esc_html(($snap['bank_name'] ?? '') . ' ' . ($snap['account_mask'] ?? '')); ?></small></td>
                        <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($batch->gross_total)); ?></td>
                        <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($batch->commission_total)); ?></td>
                        <td style="text-align:right;"><?php echo $batch->billing_netting_amount > 0 ? esc_html('-' . mp_payouts_format_clp($batch->billing_netting_amount)) : '—'; ?></td>
                        <td style="text-align:right;"><strong><?php echo esc_html(mp_payouts_format_clp($batch->payout_total)); ?></strong></td>
                        <td>
                            <?php echo mp_payouts_render_status_badge($batch->status); ?>
                            <?php if (!empty($batch->transfer_ref)) : ?>
                                <br /><small style="color:#555;">Ref: <?php echo esc_html($batch->transfer_ref); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;flex-direction:column;gap:6px;">
                                <div>
                                    <a href="<?php echo esc_url($export_one); ?>" class="button button-small">CSV</a>
                                    <?php if ($batch->status === 'pending') : ?>
                                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('¿Cancelar este lote y devolver los saldos a Listo para transferir?');">
                                            <input type="hidden" name="action" value="mp_payouts_batch_action" />
                                            <input type="hidden" name="batch_id" value="<?php echo (int) $batch->id; ?>" />
                                            <input type="hidden" name="batch_op" value="cancel" />
                                            <?php wp_nonce_field('mp_payouts_batch_action_' . (int) $batch->id, 'mp_payouts_ba_nonce'); ?>
                                            <button type="submit" class="button button-small">Cancelar</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <?php if ($batch->status === 'pending') : ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:4px;flex-wrap:wrap;">
                                        <input type="hidden" name="action" value="mp_payouts_batch_action" />
                                        <input type="hidden" name="batch_id" value="<?php echo (int) $batch->id; ?>" />
                                        <input type="hidden" name="batch_op" value="mark_paid" />
                                        <?php wp_nonce_field('mp_payouts_batch_action_' . (int) $batch->id, 'mp_payouts_ba_nonce'); ?>
                                        <input type="text" name="transfer_ref" placeholder="N° comprobante" style="width:120px;" />
                                        <button type="submit" class="button button-small button-primary">✓ Transferido</button>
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
 * Renders Tab 3: Filterable immutable ledger table.
 */
function mp_payouts_render_ledger_tab() {
    $status  = isset($_GET['status']) ? sanitize_key((string) $_GET['status']) : '';
    $kind    = isset($_GET['kind']) ? sanitize_key((string) $_GET['kind']) : '';
    $entries = mp_payouts_db_get_ledger_entries(array(
        'status'    => $status,
        'item_kind' => $kind,
        'limit'     => 150,
    ));
    ?>
    <form method="get" style="margin:0 0 14px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input type="hidden" name="page" value="mp-vendor-payouts" />
        <input type="hidden" name="tab" value="ledger" />
        <select name="status">
            <option value="">Todos los estados</option>
            <option value="awaiting_vb" <?php selected($status, 'awaiting_vb'); ?>>Esperando V°B°</option>
            <option value="holding" <?php selected($status, 'holding'); ?>>En retención</option>
            <option value="eligible" <?php selected($status, 'eligible'); ?>>Listo para transferir</option>
            <option value="frozen" <?php selected($status, 'frozen'); ?>>Congelado (disputa)</option>
            <option value="batched" <?php selected($status, 'batched'); ?>>En lote</option>
            <option value="paid" <?php selected($status, 'paid'); ?>>Transferido</option>
            <option value="cancelled" <?php selected($status, 'cancelled'); ?>>Cancelado</option>
        </select>
        <select name="kind">
            <option value="">Contenido y Servicios</option>
            <option value="content" <?php selected($kind, 'content'); ?>>Solo Contenido</option>
            <option value="service" <?php selected($kind, 'service'); ?>>Solo Servicios</option>
        </select>
        <button type="submit" class="button">Filtrar</button>
    </form>

    <table class="widefat striped">
        <thead>
            <tr>
                <th>Orden</th>
                <th>Vendor</th>
                <th>Tipo / Concepto</th>
                <th style="text-align:right;">Bruto</th>
                <th style="text-align:right;">Comisión</th>
                <th style="text-align:right;">Neto</th>
                <th>Liberación</th>
                <th>Estado</th>
                <th style="width:140px;">Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($entries)) : ?>
                <tr><td colspan="9" style="text-align:center;color:#666;padding:20px;">Sin movimientos con estos filtros.</td></tr>
            <?php else : ?>
                <?php foreach ($entries as $entry) : ?>
                    <tr>
                        <td>
                            <strong>#<?php echo (int) $entry->order_id; ?></strong>
                            <br /><small style="color:#666;"><?php echo esc_html(wp_date('d/m/Y', strtotime($entry->paid_at))); ?></small>
                        </td>
                        <td><?php echo esc_html(mp_payouts_get_vendor_display_name($entry->vendor_id) ?: ('#' . (int) $entry->vendor_id)); ?></td>
                        <td>
                            <small style="text-transform:uppercase;color:#555;font-weight:600;"><?php echo esc_html($entry->item_kind === 'service' ? 'Servicio' : 'Contenido'); ?></small>
                            <br /><?php echo esc_html($entry->item_title); ?>
                        </td>
                        <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($entry->gross_amount)); ?></td>
                        <td style="text-align:right;"><small><?php echo esc_html((string) $entry->commission_pct); ?>%</small> <?php echo esc_html(mp_payouts_format_clp($entry->commission_amount)); ?></td>
                        <td style="text-align:right;"><strong><?php echo esc_html(mp_payouts_format_clp($entry->net_amount)); ?></strong></td>
                        <td><?php echo !empty($entry->eligible_at) ? esc_html(wp_date('d/m/Y', strtotime($entry->eligible_at))) : '<span style="color:#888;">Tras V°B°</span>'; ?></td>
                        <td>
                            <?php echo mp_payouts_render_status_badge($entry->status); ?>
                            <?php if (!empty($entry->freeze_reason)) : ?>
                                <br /><small style="color:#666;"><?php echo esc_html($entry->freeze_reason); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($entry->status === 'frozen') : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;">
                                    <input type="hidden" name="action" value="mp_payouts_ledger_action" />
                                    <input type="hidden" name="entry_id" value="<?php echo (int) $entry->id; ?>" />
                                    <input type="hidden" name="ledger_op" value="release" />
                                    <?php wp_nonce_field('mp_payouts_ledger_action_' . (int) $entry->id, 'mp_payouts_la_nonce'); ?>
                                    <button type="submit" class="button button-small">Liberar</button>
                                </form>
                            <?php endif; ?>
                            <?php if (!in_array($entry->status, array('paid', 'batched', 'cancelled'), true)) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" onsubmit="return confirm('¿Cancelar este registro (ej: orden reembolsada)?');">
                                    <input type="hidden" name="action" value="mp_payouts_ledger_action" />
                                    <input type="hidden" name="entry_id" value="<?php echo (int) $entry->id; ?>" />
                                    <input type="hidden" name="ledger_op" value="cancel" />
                                    <?php wp_nonce_field('mp_payouts_ledger_action_' . (int) $entry->id, 'mp_payouts_la_nonce'); ?>
                                    <button type="submit" class="button button-small">Anular</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <?php
}
