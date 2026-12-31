<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Verifies Mercado Pago return query params immediately when a vendor returns to profile.php.
 */
function mp_billing_handle_mp_return() {
    global $pagenow;
    if ($pagenow !== 'profile.php' || empty($_GET['mp_billing_return'])) {
        return;
    }

    $status = sanitize_key((string) $_GET['mp_billing_return']);
    if ($status !== 'success') {
        return;
    }

    $payment_id = '';
    if (!empty($_GET['payment_id'])) {
        $payment_id = (string) $_GET['payment_id'];
    } elseif (!empty($_GET['collection_id'])) {
        $payment_id = (string) $_GET['collection_id'];
    }
    $cycle_id = isset($_GET['cycle_id']) ? absint($_GET['cycle_id']) : 0;

    if ($payment_id !== '') {
        $res = mp_billing_verify_and_apply_mp_payment($payment_id, $cycle_id);
        set_transient('mp_billing_flash_' . get_current_user_id(), $res, 60);
    }
}
add_action('admin_init', 'mp_billing_handle_mp_return', 15);

/**
 * Displays a visible admin notice for vendors with due, deferred, or overdue billing cycles.
 */
function mp_billing_vendor_admin_notice() {
    $user = wp_get_current_user();
    if (!mp_billing_is_vendor_user($user)) {
        return;
    }

    $flash = get_transient('mp_billing_flash_' . $user->ID);
    if (is_array($flash) && !empty($flash['message'])) {
        delete_transient('mp_billing_flash_' . $user->ID);
        $cls = !empty($flash['ok']) ? 'notice-success' : 'notice-warning';
        echo '<div class="notice ' . esc_attr($cls) . ' is-dismissible"><p>' . esc_html($flash['message']) . '</p></div>';
    }

    $profile = mp_billing_get_vendor_profile($user->ID);
    if (!$profile['enabled']) {
        return;
    }

    $cycle = mp_billing_ensure_current_cycle($user->ID);
    if (!$cycle || (int) $cycle->total_amount <= 0 || !in_array($cycle->status, array('due', 'deferred', 'overdue'), true)) {
        return;
    }

    $due_str = wp_date('d/m/Y', strtotime($cycle->due_date));
    $total   = mp_billing_format_clp($cycle->total_amount);
    $pay_url = admin_url('profile.php#mp-vendor-billing-card');

    if ($cycle->status === 'overdue') {
        $cls = 'notice-error';
        $txt = sprintf('Tu mensualidad venció el %s. Total pendiente: %s.', $due_str, $total);
    } elseif ($cycle->status === 'deferred') {
        $cls = 'notice-warning';
        $txt = sprintf('Tienes un pago aplazado con vencimiento el %s. Total actualizado: %s.', $due_str, $total);
    } else {
        $cls = 'notice-info';
        $txt = sprintf('Tu próxima mensualidad vence el %s. Total a pagar: %s.', $due_str, $total);
    }

    printf(
        '<div class="notice %s"><p><strong>%s</strong> &nbsp;<a href="%s" class="button button-small button-primary">Ver y pagar</a></p></div>',
        esc_attr($cls),
        esc_html($txt),
        esc_url($pay_url)
    );
}
add_action('admin_notices', 'mp_billing_vendor_admin_notice');

/**
 * Handles vendor "Pay with Mercado Pago" button submission.
 */
function mp_billing_handle_vendor_pay() {
    $cycle_id = isset($_POST['cycle_id']) ? absint($_POST['cycle_id']) : 0;
    check_admin_referer('mp_billing_vendor_pay_' . $cycle_id, 'mp_billing_pay_nonce');

    $user_id = get_current_user_id();
    $res     = mp_billing_create_mp_preference($cycle_id, $user_id);

    if (is_wp_error($res)) {
        set_transient('mp_billing_flash_' . $user_id, array(
            'ok'      => false,
            'message' => $res->get_error_message(),
        ), 60);
        wp_safe_redirect(admin_url('profile.php#mp-vendor-billing-card'));
        exit;
    }

    wp_redirect($res['init_point']);
    exit;
}
add_action('admin_post_mp_billing_vendor_pay', 'mp_billing_handle_vendor_pay');

/**
 * Handles vendor deferral request (+N days with immediate symbolic fine).
 */
function mp_billing_handle_vendor_defer() {
    $cycle_id = isset($_POST['cycle_id']) ? absint($_POST['cycle_id']) : 0;
    check_admin_referer('mp_billing_vendor_defer_' . $cycle_id, 'mp_billing_defer_nonce');

    $user_id = get_current_user_id();
    $res     = mp_billing_request_deferral($cycle_id, $user_id, 'vendor');

    if (is_wp_error($res)) {
        set_transient('mp_billing_flash_' . $user_id, array(
            'ok'      => false,
            'message' => $res->get_error_message(),
        ), 60);
    } else {
        set_transient('mp_billing_flash_' . $user_id, array(
            'ok'      => true,
            'message' => sprintf(
                'Aplazamiento aprobado hasta el %s. Se sumó la multa simbólica y tu nuevo total es %s.',
                wp_date('d/m/Y', strtotime($res->due_date)),
                mp_billing_format_clp($res->total_amount)
            ),
        ), 60);
    }

    wp_safe_redirect(admin_url('profile.php#mp-vendor-billing-card'));
    exit;
}
add_action('admin_post_mp_billing_vendor_defer', 'mp_billing_handle_vendor_defer');

/**
 * Renders the billing card/table inside the vendor's WP profile (auto-relocated into ACF "Pago" tab if present).
 */
function mp_billing_render_vendor_profile_card($profile_user) {
    if (!$profile_user instanceof WP_User || !mp_billing_is_vendor_user($profile_user)) {
        return;
    }

    $current_user_id = get_current_user_id();
    if ($current_user_id !== (int) $profile_user->ID && !mp_billing_current_user_can()) {
        return;
    }

    $profile = mp_billing_get_vendor_profile($profile_user->ID);
    if (!$profile['enabled'] && !mp_billing_current_user_can()) {
        return;
    }

    $cycle       = mp_billing_ensure_current_cycle($profile_user->ID);
    $history     = mp_billing_db_get_vendor_cycles($profile_user->ID, 24);
    $settings    = mp_billing_get_settings();
    $cats        = mp_billing_get_extra_categories();
    $extras      = $cycle ? mp_billing_decode_extras($cycle->extras_json) : array();
    $mp_ready    = mp_billing_get_mp_access_token() !== '';
    $defer_days  = (int) $settings['defer_days'];
    $defer_fee   = (int) $settings['defer_fee'];
    $new_total   = $cycle ? ((int) $cycle->total_amount + $defer_fee) : 0;
    $is_owner    = ($current_user_id === (int) $profile_user->ID);
    ?>
    <div id="mp-vendor-billing-card" style="max-width:720px;margin:20px 0;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
            <h2 style="margin:0;font-size:18px;">Mi estado de pago</h2>
            <?php if ($cycle) { echo mp_billing_render_status_badge($cycle->status); } ?>
        </div>

        <?php if ($cycle) : ?>
            <p style="margin:0 0 12px;color:#444;font-size:13px;">
                Periodo: <strong><?php echo esc_html($cycle->period); ?></strong> &nbsp;|&nbsp;
                Fecha de vencimiento: <strong><?php echo esc_html(wp_date('d/m/Y', strtotime($cycle->due_date))); ?></strong>
                <?php if ($cycle->original_due_date !== $cycle->due_date) : ?>
                    <span style="color:#9a3412;">(aplazada desde <?php echo esc_html(wp_date('d/m/Y', strtotime($cycle->original_due_date))); ?>)</span>
                <?php endif; ?>
            </p>

            <table class="widefat striped" style="margin-bottom:14px;">
                <thead>
                    <tr>
                        <th>Concepto</th>
                        <th style="width:150px;text-align:right;">Monto</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Fee mensual plataforma (día <?php echo (int) $profile['billing_day']; ?>)</td>
                        <td style="text-align:right;"><?php echo esc_html(mp_billing_format_clp($cycle->base_fee)); ?></td>
                    </tr>
                    <?php foreach ($extras as $extra) :
                        $cat_lbl = isset($cats[$extra['category']]) ? $cats[$extra['category']] : 'Cargo';
                        ?>
                        <tr>
                            <td><?php echo esc_html($extra['label']); ?> <small style="color:#666;">(<?php echo esc_html($cat_lbl); ?>)</small></td>
                            <td style="text-align:right;"><?php echo esc_html(mp_billing_format_clp($extra['amount'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ((int) $cycle->late_fee > 0) : ?>
                        <tr>
                            <td style="color:#9a3412;">Multa por aplazamiento (+<?php echo (int) $cycle->defer_days; ?> días)</td>
                            <td style="text-align:right;color:#9a3412;"><?php echo esc_html(mp_billing_format_clp($cycle->late_fee)); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr style="background:#f6f7f7;">
                        <td><strong>Total del ciclo</strong></td>
                        <td style="text-align:right;"><strong style="font-size:16px;"><?php echo esc_html(mp_billing_format_clp($cycle->total_amount)); ?></strong></td>
                    </tr>
                </tbody>
            </table>

            <?php if (!in_array($cycle->status, array('paid', 'waived'), true) && $is_owner) :
                if ((int) $cycle->total_amount <= 0) : ?>
                    <p style="margin:0 0 12px;padding:8px 12px;border-radius:6px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:13px;font-weight:600;">
                        Sin saldo a pagar este mes ($0 — período marcha blanca).
                    </p>
                <?php else :
                $GLOBALS['mp_billing_footer_forms'] = array(
                    'cycle_id'   => (int) $cycle->id,
                    'can_defer'  => empty($cycle->deferred_at),
                    'defer_msg'  => sprintf(
                        "ATENCIÓN:\n\nAl solicitar el aplazamiento de +%d días se aplicará inmediatamente una multa simbólica de %s.\n\nTu nuevo total a pagar será: %s.\n\nEl próximo mes tu fecha de cobro volverá a su día original (día %d).\n\n¿Confirmas la solicitud?",
                        $defer_days,
                        mp_billing_format_clp($defer_fee),
                        mp_billing_format_clp($new_total),
                        (int) $profile['billing_day']
                    ),
                );
                ?>
                <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px;">
                    <button type="submit" form="mp-billing-pay-form" class="button button-primary button-hero" <?php disabled(!$mp_ready); ?>>
                        Pagar con Mercado Pago (<?php echo esc_html(mp_billing_format_clp($cycle->total_amount)); ?>)
                    </button>

                    <?php if (empty($cycle->deferred_at)) : ?>
                        <button type="submit" form="mp-billing-defer-form" class="button">
                            Solicitar aplazamiento (+<?php echo (int) $defer_days; ?> días)
                        </button>
                    <?php endif; ?>
                </div>
                <?php if (!$mp_ready) : ?>
                    <p style="margin:0 0 12px;color:#92400e;font-size:12px;">El botón de pago online se habilitará en breve cuando se configuren las credenciales de Mercado Pago.</p>
                <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        <?php else : ?>
            <p style="color:#666;">No tienes cobros pendientes registrados.</p>
        <?php endif; ?>

        <?php if (!empty($history)) : ?>
            <details style="margin-top:12px;border-top:1px solid #eee;padding-top:10px;">
                <summary style="cursor:pointer;font-weight:600;font-size:13px;">Historial de mis pagos</summary>
                <table class="widefat striped" style="margin-top:8px;">
                    <thead>
                        <tr>
                            <th>Periodo</th>
                            <th>Vencimiento</th>
                            <th>Total</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h) : ?>
                            <tr>
                                <td><?php echo esc_html($h->period); ?></td>
                                <td><?php echo esc_html(wp_date('d/m/Y', strtotime($h->due_date))); ?></td>
                                <td><?php echo esc_html(mp_billing_format_clp($h->total_amount)); ?></td>
                                <td><?php echo mp_billing_render_status_badge($h->status); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        <?php endif; ?>
    </div>
    <script>
    (function(){
        var card = document.getElementById('mp-vendor-billing-card');
        if (!card) return;
        // Move inside ACF's "Pago" tab field wrapper when ACF is active.
        var slot = document.querySelector('.acf-field[data-key="field_6adb5fe618594"]');
        if (slot) {
            var acfInput = slot.querySelector('.acf-input');
            if (acfInput) {
                acfInput.style.display = 'none';
            }
            slot.appendChild(card);
        }
    })();
    </script>
    <?php
}
add_action('show_user_profile', 'mp_billing_render_vendor_profile_card', 25);
add_action('edit_user_profile', 'mp_billing_render_vendor_profile_card', 25);

/**
 * Outputs standalone POST forms outside WP's #your-profile form so HTML5 form="" buttons never nest forms.
 */
function mp_billing_render_footer_forms() {
    if (empty($GLOBALS['mp_billing_footer_forms']) || !is_array($GLOBALS['mp_billing_footer_forms'])) {
        return;
    }

    $cfg      = $GLOBALS['mp_billing_footer_forms'];
    $cycle_id = absint($cfg['cycle_id']);
    if ($cycle_id < 1) {
        return;
    }
    ?>
    <form id="mp-billing-pay-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
        <input type="hidden" name="action" value="mp_billing_vendor_pay" />
        <input type="hidden" name="cycle_id" value="<?php echo $cycle_id; ?>" />
        <?php wp_nonce_field('mp_billing_vendor_pay_' . $cycle_id, 'mp_billing_pay_nonce'); ?>
    </form>
    <?php if (!empty($cfg['can_defer'])) : ?>
        <form id="mp-billing-defer-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;" onsubmit="return confirm(<?php echo esc_attr(wp_json_encode((string) $cfg['defer_msg'])); ?>);">
            <input type="hidden" name="action" value="mp_billing_vendor_defer" />
            <input type="hidden" name="cycle_id" value="<?php echo $cycle_id; ?>" />
            <?php wp_nonce_field('mp_billing_vendor_defer_' . $cycle_id, 'mp_billing_defer_nonce'); ?>
        </form>
    <?php endif;
}
add_action('admin_footer-profile.php', 'mp_billing_render_footer_forms');
add_action('admin_footer-user-edit.php', 'mp_billing_render_footer_forms');
