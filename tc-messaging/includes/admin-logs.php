<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the send logs submenu under the Mensajes CPT menu.
 */
function mp_messaging_register_logs_page() {
    add_submenu_page(
        'edit.php?post_type=mp_message_template',
        'Historial de envíos',
        'Historial de envíos',
        MP_MESSAGING_CAP,
        'mp-message-logs',
        'mp_messaging_render_logs_page'
    );
}
add_action('admin_menu', 'mp_messaging_register_logs_page', 20);

/**
 * Returns a colored badge HTML snippet for a message log status.
 */
function mp_messaging_status_badge($status) {
    switch ($status) {
        case 'sent':
            return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#dcfce7;color:#166534;">Enviado</span>';
        case 'manual_wa':
            return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#d1fae5;color:#065f46;">WhatsApp abierto</span>';
        case 'manual_tg':
            return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#e0f2fe;color:#075985;">Telegram abierto</span>';
        default:
            return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#fee2e2;color:#991b1b;">Error</span>';
    }
}

/**
 * Renders the filterable message send logs screen.
 */
function mp_messaging_render_logs_page() {
    if (!mp_messaging_current_user_can()) {
        wp_die('No tienes permisos para ver esta página.', 403);
    }

    $channel = isset($_GET['channel']) ? sanitize_key((string) $_GET['channel']) : '';
    $module  = isset($_GET['module']) ? sanitize_key((string) $_GET['module']) : '';
    $status  = isset($_GET['status']) ? sanitize_key((string) $_GET['status']) : '';

    $logs = mp_messaging_get_logs(array(
        'channel'        => $channel,
        'context_module' => $module,
        'status'         => $status,
        'limit'          => 100,
    ));
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">Historial de envíos</h1>
        <hr class="wp-header-end" />

        <form method="get" style="margin:14px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <input type="hidden" name="post_type" value="mp_message_template" />
            <input type="hidden" name="page" value="mp-message-logs" />

            <select name="channel">
                <option value="">Todos los canales</option>
                <option value="email" <?php selected($channel, 'email'); ?>>Email</option>
                <option value="whatsapp" <?php selected($channel, 'whatsapp'); ?>>WhatsApp</option>
                <option value="telegram" <?php selected($channel, 'telegram'); ?>>Telegram</option>
                <option value="x" <?php selected($channel, 'x'); ?>>X (Twitter)</option>
            </select>

            <select name="module">
                <option value="">Todos los módulos</option>
                <option value="billing" <?php selected($module, 'billing'); ?>>Pagos / Cobros</option>
                <option value="campaigns" <?php selected($module, 'campaigns'); ?>>Campañas</option>
                <option value="payouts" <?php selected($module, 'payouts'); ?>>Liquidaciones</option>
            </select>

            <select name="status">
                <option value="">Todos los estados</option>
                <option value="sent" <?php selected($status, 'sent'); ?>>Enviado</option>
                <option value="manual_wa" <?php selected($status, 'manual_wa'); ?>>WhatsApp abierto</option>
                <option value="manual_tg" <?php selected($status, 'manual_tg'); ?>>Telegram abierto</option>
                <option value="error" <?php selected($status, 'error'); ?>>Error</option>
            </select>

            <button type="submit" class="button">Filtrar</button>
            <?php if ($channel !== '' || $module !== '' || $status !== '') : ?>
                <a class="button" href="<?php echo esc_url(admin_url('edit.php?post_type=mp_message_template&page=mp-message-logs')); ?>">Limpiar</a>
            <?php endif; ?>
        </form>

        <table class="widefat striped">
            <thead>
                <tr>
                    <th style="width:140px;">Fecha</th>
                    <th>Destinatario</th>
                    <th style="width:90px;">Canal</th>
                    <th>Plantilla</th>
                    <th style="width:110px;">Módulo</th>
                    <th style="width:130px;">Estado</th>
                    <th>Mensaje</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)) : ?>
                    <tr>
                        <td colspan="7" style="text-align:center;color:#666;padding:18px;">No hay envíos registrados con estos filtros.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($logs as $row) : ?>
                        <tr>
                            <td><?php echo esc_html(wp_date('d/m/Y H:i', strtotime($row->sent_at))); ?></td>
                            <td>
                                <strong><?php echo esc_html($row->recipient_name !== '' ? $row->recipient_name : ('#' . (int) $row->recipient_user_id)); ?></strong>
                                <?php if ($row->recipient_contact !== '') : ?>
                                    <br /><small style="color:#666;"><?php echo esc_html($row->recipient_contact); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html(strtoupper($row->channel)); ?></td>
                            <td><?php echo esc_html($row->template_title); ?></td>
                            <td>
                                <?php echo esc_html($row->context_module !== '' ? $row->context_module : '—'); ?>
                                <?php if ($row->context_ref !== '') : ?>
                                    <br /><small style="color:#666;"><?php echo esc_html($row->context_ref); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo mp_messaging_status_badge($row->status); ?>
                                <?php if (!empty($row->error_message)) : ?>
                                    <br /><small style="color:#991b1b;"><?php echo esc_html($row->error_message); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <details>
                                    <summary style="cursor:pointer;color:#2271b1;">Ver contenido</summary>
                                    <?php if ($row->subject !== '') : ?>
                                        <p style="margin:6px 0 4px;"><strong>Asunto:</strong> <?php echo esc_html($row->subject); ?></p>
                                    <?php endif; ?>
                                    <pre style="white-space:pre-wrap;font-size:12px;background:#f6f7f7;padding:8px;border-radius:4px;margin:4px 0 0;"><?php echo esc_html($row->body_preview); ?></pre>
                                </details>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
