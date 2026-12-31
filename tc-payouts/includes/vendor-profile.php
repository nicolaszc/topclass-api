<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles saving a vendor's bank account via standalone footer form (no nested forms inside #your-profile).
 */
function mp_payouts_handle_save_bank() {
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_payouts_save_bank_' . $vendor_id, 'mp_payouts_bank_nonce');

    $current_user_id = get_current_user_id();
    $is_admin        = mp_payouts_current_user_can();
    $is_owner        = ($vendor_id > 0 && $current_user_id === $vendor_id);

    if (!$is_admin && !$is_owner) {
        wp_die('No tienes permisos para modificar estos datos bancarios.', 403);
    }

    $res = mp_payouts_save_vendor_bank(
        $vendor_id,
        array(
            'country'        => isset($_POST['mp_bank_country']) ? (string) wp_unslash($_POST['mp_bank_country']) : 'CL',
            'holder_name'    => isset($_POST['mp_bank_holder']) ? (string) wp_unslash($_POST['mp_bank_holder']) : '',
            'tax_id'         => isset($_POST['mp_bank_tax_id']) ? (string) wp_unslash($_POST['mp_bank_tax_id']) : '',
            'bank_name'      => isset($_POST['mp_bank_name']) ? (string) wp_unslash($_POST['mp_bank_name']) : '',
            'account_type'   => isset($_POST['mp_bank_type']) ? (string) wp_unslash($_POST['mp_bank_type']) : 'cuenta_corriente',
            'account_number' => isset($_POST['mp_bank_number']) ? (string) wp_unslash($_POST['mp_bank_number']) : '',
            'receipt_email'  => isset($_POST['mp_bank_email']) ? (string) wp_unslash($_POST['mp_bank_email']) : '',
        ),
        $is_admin && !$is_owner ? 'admin' : 'vendor'
    );

    if (is_wp_error($res)) {
        set_transient('mp_payouts_bank_flash_' . $current_user_id, array(
            'ok'      => false,
            'message' => $res->get_error_message(),
        ), 60);
    } else {
        set_transient('mp_payouts_bank_flash_' . $current_user_id, array(
            'ok'      => true,
            'message' => 'Datos bancarios guardados correctamente.',
        ), 60);
    }

    $redirect_base = ($is_owner)
        ? admin_url('profile.php')
        : add_query_arg('user_id', $vendor_id, admin_url('user-edit.php'));

    wp_safe_redirect($redirect_base . '#mp-vendor-payouts-section');
    exit;
}
add_action('admin_post_mp_payouts_save_bank', 'mp_payouts_handle_save_bank');

/**
 * Renders vendor bank account settings, balances, sales ledger, and received payout batches
 * inside the WP profile (auto-relocated into ACF "Pago" tab right below #mp-vendor-billing-card).
 */
function mp_payouts_render_vendor_profile_section($profile_user) {
    if (!$profile_user instanceof WP_User || !mp_payouts_is_vendor_user($profile_user)) {
        return;
    }

    $current_user_id = get_current_user_id();
    if ($current_user_id !== (int) $profile_user->ID && !mp_payouts_current_user_can()) {
        return;
    }

    $vendor_id     = (int) $profile_user->ID;
    $bank          = mp_payouts_get_vendor_bank($vendor_id, false);
    $balances      = mp_payouts_get_vendor_balances($vendor_id);
    $entries       = mp_payouts_db_get_ledger_entries(array('vendor_id' => $vendor_id, 'limit' => 25));
    $batches       = mp_payouts_db_get_batches(array('vendor_id' => $vendor_id, 'limit' => 20));
    $countries     = mp_payouts_get_countries();
    $account_types = mp_payouts_get_account_types();

    $flash = get_transient('mp_payouts_bank_flash_' . $current_user_id);
    if (is_array($flash)) {
        delete_transient('mp_payouts_bank_flash_' . $current_user_id);
    }

    $GLOBALS['mp_payouts_footer_vendor_id'] = $vendor_id;
    ?>
    <div id="mp-vendor-payouts-section" style="max-width:720px;margin:20px 0;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <h2 style="margin:0 0 12px;font-size:18px;">Mis ingresos y cuenta bancaria para remesas</h2>

        <?php if (is_array($flash) && !empty($flash['message'])) : ?>
            <div style="margin:0 0 12px;padding:10px 12px;border-radius:6px;font-size:13px;<?php echo !empty($flash['ok']) ? 'background:#dcfce7;color:#166534;border:1px solid #86efac;' : 'background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;'; ?>">
                <?php echo esc_html($flash['message']); ?>
            </div>
        <?php endif; ?>

        <?php if ($bank['in_cooldown']) : ?>
            <div style="margin:0 0 12px;padding:10px 12px;border-radius:6px;font-size:12px;background:#fff7ed;color:#9a3412;border:1px solid #fdba74;">
                Por seguridad, tu cuenta bancaria recién modificada estará en resguardo hasta el <strong><?php echo esc_html($bank['cooldown_until']); ?></strong> antes de procesar transferencias.
            </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:16px;">
            <div style="background:#fefce8;border:1px solid #fde68a;border-radius:6px;padding:10px 12px;">
                <div style="font-size:11px;color:#92400e;">En retención</div>
                <div style="font-size:17px;font-weight:700;color:#92400e;margin-top:2px;"><?php echo esc_html(mp_payouts_format_clp($balances['holding'] + $balances['awaiting_vb'])); ?></div>
            </div>
            <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:6px;padding:10px 12px;">
                <div style="font-size:11px;color:#166534;">Listo para transferir</div>
                <div style="font-size:17px;font-weight:700;color:#166534;margin-top:2px;"><?php echo esc_html(mp_payouts_format_clp($balances['eligible'])); ?></div>
            </div>
            <div style="background:#f3f4f6;border:1px solid #d1d5db;border-radius:6px;padding:10px 12px;">
                <div style="font-size:11px;color:#374151;">Total recibido</div>
                <div style="font-size:17px;font-weight:700;color:#111827;margin-top:2px;"><?php echo esc_html(mp_payouts_format_clp($balances['paid'])); ?></div>
            </div>
        </div>

        <h3 style="margin:0 0 10px;font-size:14px;">Datos bancarios (multi-país)</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:12px;">
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">País</label>
                <select name="mp_bank_country" form="mp-payouts-bank-form" style="width:100%;">
                    <?php foreach ($countries as $code => $label) : ?>
                        <option value="<?php echo esc_attr($code); ?>" <?php selected($bank['country'], $code); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Nombre del titular</label>
                <input type="text" name="mp_bank_holder" form="mp-payouts-bank-form" value="<?php echo esc_attr($bank['holder_name']); ?>" style="width:100%;" placeholder="Nombre completo o razón social" />
            </div>
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Documento / ID fiscal</label>
                <input type="text" name="mp_bank_tax_id" form="mp-payouts-bank-form" value="<?php echo esc_attr($bank['tax_id']); ?>" style="width:100%;" placeholder="RUT / DNI / CURP / CC" />
            </div>
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Banco</label>
                <input type="text" name="mp_bank_name" form="mp-payouts-bank-form" value="<?php echo esc_attr($bank['bank_name']); ?>" style="width:100%;" placeholder="Ej: Banco de Chile / BBVA / Bancolombia" />
            </div>
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Tipo de cuenta</label>
                <select name="mp_bank_type" form="mp-payouts-bank-form" style="width:100%;">
                    <?php foreach ($account_types as $t_key => $t_label) : ?>
                        <option value="<?php echo esc_attr($t_key); ?>" <?php selected($bank['account_type'], $t_key); ?>><?php echo esc_html($t_label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Número de cuenta <?php echo $bank['account_masked'] !== '' ? '<small style="font-weight:400;color:#666;">(' . esc_html($bank['account_masked']) . ')</small>' : ''; ?></label>
                <input type="text" name="mp_bank_number" form="mp-payouts-bank-form" value="" style="width:100%;" placeholder="<?php echo $bank['account_masked'] !== '' ? 'Dejar vacío para mantener actual' : 'Número / CLABE / CBU / IBAN'; ?>" />
            </div>
            <div style="grid-column:1 / -1;">
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Email para comprobante (opcional)</label>
                <input type="email" name="mp_bank_email" form="mp-payouts-bank-form" value="<?php echo esc_attr($bank['receipt_email']); ?>" style="width:100%;max-width:360px;" placeholder="<?php echo esc_attr($profile_user->user_email); ?>" />
            </div>
        </div>
        <p style="margin:0 0 16px;">
            <button type="submit" form="mp-payouts-bank-form" class="button button-primary">Guardar datos bancarios</button>
        </p>

        <?php if (!empty($entries)) : ?>
            <details style="margin-top:12px;border-top:1px solid #eee;padding-top:10px;">
                <summary style="cursor:pointer;font-weight:600;font-size:13px;">Detalle de mis ventas y liberación</summary>
                <table class="widefat striped" style="margin-top:8px;">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Concepto</th>
                            <th style="text-align:right;">Neto</th>
                            <th>Liberación est.</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($entries as $e) : ?>
                            <tr>
                                <td><?php echo esc_html(wp_date('d/m/Y', strtotime($e->paid_at))); ?></td>
                                <td><?php echo esc_html($e->item_title); ?></td>
                                <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($e->net_amount)); ?></td>
                                <td><?php echo !empty($e->eligible_at) ? esc_html(wp_date('d/m/Y', strtotime($e->eligible_at))) : 'Tras V°B°'; ?></td>
                                <td><?php echo mp_payouts_render_status_badge($e->status); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        <?php endif; ?>

        <?php if (!empty($batches)) : ?>
            <details style="margin-top:12px;border-top:1px solid #eee;padding-top:10px;">
                <summary style="cursor:pointer;font-weight:600;font-size:13px;">Historial de remesas recibidas</summary>
                <table class="widefat striped" style="margin-top:8px;">
                    <thead>
                        <tr>
                            <th>Lote</th>
                            <th>Fecha</th>
                            <th style="text-align:right;">Transferido</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($batches as $b) : ?>
                            <tr>
                                <td><?php echo esc_html($b->batch_code); ?></td>
                                <td><?php echo esc_html(wp_date('d/m/Y', strtotime(!empty($b->paid_at) ? $b->paid_at : $b->created_at))); ?></td>
                                <td style="text-align:right;"><?php echo esc_html(mp_payouts_format_clp($b->payout_total)); ?></td>
                                <td><?php echo mp_payouts_render_status_badge($b->status); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        <?php endif; ?>
    </div>
    <script>
    (function(){
        var section = document.getElementById('mp-vendor-payouts-section');
        if (!section) return;
        var slot = document.querySelector('.acf-field[data-key="field_6adb5fe618594"]');
        if (slot) {
            slot.appendChild(section);
        }
    })();
    </script>
    <?php
}
add_action('show_user_profile', 'mp_payouts_render_vendor_profile_section', 30);
add_action('edit_user_profile', 'mp_payouts_render_vendor_profile_section', 30);

/**
 * Outputs standalone POST form outside WP's #your-profile form so HTML5 form="" inputs submit cleanly.
 */
function mp_payouts_render_footer_form() {
    if (empty($GLOBALS['mp_payouts_footer_vendor_id'])) {
        return;
    }

    $vendor_id = absint($GLOBALS['mp_payouts_footer_vendor_id']);
    if ($vendor_id < 1) {
        return;
    }
    ?>
    <form id="mp-payouts-bank-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
        <input type="hidden" name="action" value="mp_payouts_save_bank" />
        <input type="hidden" name="vendor_id" value="<?php echo $vendor_id; ?>" />
        <?php wp_nonce_field('mp_payouts_save_bank_' . $vendor_id, 'mp_payouts_bank_nonce'); ?>
    </form>
    <?php
}
add_action('admin_footer-profile.php', 'mp_payouts_render_footer_form');
add_action('admin_footer-user-edit.php', 'mp_payouts_render_footer_form');
