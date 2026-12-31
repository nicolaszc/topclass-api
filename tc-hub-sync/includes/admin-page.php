<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers "Plataforma -> Sync Hub / BuddyPress" submenu.
 */
add_action('admin_menu', function () {
    add_submenu_page(
        'mp-site-config',
        'Sync Hub / BuddyPress',
        'Sync Hub / BP',
        'manage_options',
        'mp-hub-sync',
        'mp_hub_sync_render_admin_page'
    );
}, 28);

/**
 * Renders the Hub & BuddyPress Cross-Site Sync admin screen.
 */
function mp_hub_sync_render_admin_page() {
    if (!current_user_can('manage_options')) {
        wp_die('No tienes permisos para acceder a esta sección.', 403);
    }

    $notice = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['mp_hs_save']) && check_admin_referer('mp_hs_action', 'mp_hs_nonce')) {
            $raw   = isset($_POST['mp_hs']) && is_array($_POST['mp_hs']) ? $_POST['mp_hs'] : array();
            $clean = mp_hub_sync_sanitize_settings($raw);
            update_option(MP_HUB_SYNC_OPTION, $clean, false);
            mp_hub_sync_reschedule_cron($clean);
            $notice = array('type' => 'success', 'message' => 'Configuración de Sync Hub / BuddyPress guardada y cron actualizado.');
        } elseif (isset($_POST['mp_hs_ping']) && check_admin_referer('mp_hs_action', 'mp_hs_nonce')) {
            $settings = mp_hub_sync_get_settings();
            $parts    = array();
            foreach (array('Sitio hermano' => $settings['sibling_site_url'], 'BuddyPress' => $settings['buddypress_url']) as $label => $url) {
                if (empty($url)) {
                    $parts[] = $label . ': no configurado';
                    continue;
                }
                $res = mp_hub_sync_remote_request($url, '/wp-json/mp/v1/hub-sync/ping', 'GET', null, true);
                if (!empty($res['ok'])) {
                    $bp_txt = !empty($res['body']['hasBuddyPress']) ? ' (BP activo' . (!empty($res['body']['hasGroups']) ? ', Grupos OK)' : ')') : '';
                    $parts[] = $label . ': OK' . $bp_txt;
                } else {
                    $parts[] = $label . ': ERROR (' . ($res['error'] ?? 'sin respuesta') . ')';
                }
            }
            $notice = array('type' => 'info', 'message' => implode(' | ', $parts));
        } elseif (isset($_POST['mp_hs_sync_vendors']) && check_admin_referer('mp_hs_action', 'mp_hs_nonce')) {
            $stats  = mp_hub_sync_run_vendors_batch(true);
            $prefix = !empty($stats['dryRun']) ? '[DRY-RUN] ' : '';
            $notice = array(
                'type'    => $stats['failed'] > 0 ? 'warning' : 'success',
                'message' => sprintf('%sSync Vendors: %d total, %d OK, %d omitidas (ocultas/pendientes), %d errores.', $prefix, $stats['total'], $stats['ok'], $stats['skipped'], $stats['failed']),
            );
        } elseif (isset($_POST['mp_hs_sync_customers']) && check_admin_referer('mp_hs_action', 'mp_hs_nonce')) {
            $stats  = mp_hub_sync_run_customers_batch(100);
            $prefix = !empty($stats['dryRun']) ? '[DRY-RUN] ' : '';
            $notice = array(
                'type'    => $stats['failed'] > 0 ? 'warning' : 'success',
                'message' => sprintf('%sSync Clientes: %d procesados, %d envíos OK, %d errores.', $prefix, $stats['total'], $stats['ok'], $stats['failed']),
            );
        } elseif (isset($_POST['mp_hs_clear_logs']) && check_admin_referer('mp_hs_action', 'mp_hs_nonce')) {
            delete_option(MP_HUB_SYNC_LOGS_OPTION);
            $notice = array('type' => 'success', 'message' => 'Historial de sync limpiado.');
        }
    }

    $settings   = mp_hub_sync_get_settings();
    $logs       = mp_hub_sync_get_logs();
    $next_cron  = wp_next_scheduled(MP_HUB_SYNC_CRON_HOOK);
    $secret_env = defined('MP_HUB_SYNC_SECRET') && trim((string) MP_HUB_SYNC_SECRET) !== '';
    ?>
    <div class="wrap" style="max-width:1060px;">
        <h1>Sync Hub &amp; BuddyPress (Multi-sitio)</h1>
        <p class="description">
            Registra automáticamente cada cliente nuevo en el <strong>sitio hermano</strong> y en el <strong>BuddyPress raíz</strong>, y sincroniza las vendors activas hacia el grupo de BuddyPress correspondiente (por cron o ejecución manual).
        </p>

        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible"><p><?php echo esc_html($notice['message']); ?></p></div>
        <?php endif; ?>

        <form method="post" action="" style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:18px;margin-top:14px;">
            <?php wp_nonce_field('mp_hs_action', 'mp_hs_nonce'); ?>

            <table class="form-table" style="margin-top:0;">
                <tr>
                    <th scope="row">Estado</th>
                    <td>
                        <label style="display:block;margin-bottom:6px;">
                            <input type="checkbox" name="mp_hs[enabled]" value="1" <?php checked(!empty($settings['enabled'])); ?> />
                            Activar sincronización automática (hook al registrarse / comprar)
                        </label>
                        <label style="display:block;">
                            <input type="checkbox" name="mp_hs[dry_run]" value="1" <?php checked(!empty($settings['dry_run'])); ?> />
                            <strong>Modo Dry-Run</strong> (solo registra en el log sin enviar peticiones HTTP — ideal mientras el otro sitio aún no está en línea)
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mp-hs-sibling">URL sitio hermano</label></th>
                    <td>
                        <input type="url" id="mp-hs-sibling" name="mp_hs[sibling_site_url]" value="<?php echo esc_attr($settings['sibling_site_url']); ?>" placeholder="https://api-girls.topclassclub.com" class="regular-text" style="width:100%;max-width:440px;" />
                        <p class="description">Donde se creará/actualizará el usuario con rol <code>customer</code> al comprar o registrarse.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mp-hs-bp">URL BuddyPress (raíz)</label></th>
                    <td>
                        <input type="url" id="mp-hs-bp" name="mp_hs[buddypress_url]" value="<?php echo esc_attr($settings['buddypress_url']); ?>" placeholder="https://topclassclub.com" class="regular-text" style="width:100%;max-width:440px;" />
                    </td>
                </tr>
                <tr>
                    <th scope="row">Grupo BuddyPress (Vendors)</th>
                    <td>
                        ID: <input type="number" min="0" name="mp_hs[bp_vendor_group_id]" value="<?php echo esc_attr((string) $settings['bp_vendor_group_id']); ?>" class="small-text" />
                        &nbsp; o Slug: <input type="text" name="mp_hs[bp_vendor_group_slug]" value="<?php echo esc_attr($settings['bp_vendor_group_slug']); ?>" placeholder="ej: modelos-trans" class="regular-text" style="max-width:220px;" />
                        <p class="description">Si ambos están vacíos solo crea/actualiza la cuenta en BuddyPress.</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mp-hs-cust-gid">Grupo BuddyPress Clientes (opcional)</label></th>
                    <td>
                        <input type="number" min="0" id="mp-hs-cust-gid" name="mp_hs[bp_customer_group_id]" value="<?php echo esc_attr((string) $settings['bp_customer_group_id']); ?>" class="small-text" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="mp-hs-secret">Secret compartido</label></th>
                    <td>
                        <input type="text" id="mp-hs-secret" name="mp_hs[shared_secret]" value="<?php echo esc_attr($settings['shared_secret']); ?>" placeholder="O define MP_HUB_SYNC_SECRET en wp-config.php" class="regular-text" style="width:100%;max-width:440px;font-family:monospace;" <?php disabled($secret_env); ?> />
                        <?php if ($secret_env) : ?>
                            <p class="description" style="color:#166534;">Usando constante <code>MP_HUB_SYNC_SECRET</code> de <code>wp-config.php</code>.</p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th scope="row">Cron Vendors → BuddyPress</th>
                    <td>
                        <label style="margin-right:12px;">
                            <input type="checkbox" name="mp_hs[cron_enabled]" value="1" <?php checked(!empty($settings['cron_enabled'])); ?> />
                            Activar sync periódico de vendors activas
                        </label>
                        <select name="mp_hs[cron_recurrence]">
                            <option value="hourly" <?php selected($settings['cron_recurrence'], 'hourly'); ?>>Cada hora</option>
                            <option value="twicedaily" <?php selected($settings['cron_recurrence'], 'twicedaily'); ?>>2 veces al día</option>
                            <option value="daily" <?php selected($settings['cron_recurrence'], 'daily'); ?>>Diario</option>
                        </select>
                        <?php if ($next_cron) : ?>
                            <p class="description">Próxima ejecución programada: <strong><?php echo esc_html(wp_date('d/m/Y H:i:s', $next_cron)); ?></strong></p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;border-top:1px solid #eee;padding-top:14px;">
                <button type="submit" name="mp_hs_save" value="1" class="button button-primary">Guardar configuración</button>
                <button type="submit" name="mp_hs_ping" value="1" class="button">Probar conexión (Ping)</button>
                <button type="submit" name="mp_hs_sync_vendors" value="1" class="button">Sincronizar Vendors a BuddyPress ahora</button>
                <button type="submit" name="mp_hs_sync_customers" value="1" class="button">Sincronizar Clientes ahora</button>
                <button type="submit" name="mp_hs_clear_logs" value="1" class="button-link-delete" style="margin-left:auto;border:0;background:none;cursor:pointer;">Limpiar log</button>
            </div>
        </form>

        <h2 style="margin-top:22px;">Registro reciente de sincronización</h2>
        <table class="widefat striped">
            <thead>
                <tr>
                    <th style="width:150px;">Fecha</th>
                    <th style="width:120px;">Evento</th>
                    <th style="width:110px;">Destino</th>
                    <th style="width:90px;">Estado</th>
                    <th>Detalle</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)) : ?>
                    <tr><td colspan="5" style="text-align:center;color:#666;padding:16px;">Sin eventos registrados todavía.</td></tr>
                <?php else : ?>
                    <?php foreach (array_slice($logs, 0, 50) as $entry) : ?>
                        <tr>
                            <td><?php echo esc_html((string) ($entry['time'] ?? '')); ?></td>
                            <td><code><?php echo esc_html((string) ($entry['event'] ?? '')); ?></code></td>
                            <td><?php echo esc_html((string) ($entry['target'] ?? '')); ?></td>
                            <td>
                                <?php
                                $st = (string) ($entry['status'] ?? '');
                                $bg = $st === 'ok' ? '#dcfce7;color:#166534' : ($st === 'dry_run' ? '#dbeafe;color:#1e40af' : '#fee2e2;color:#991b1b');
                                ?>
                                <span style="padding:2px 7px;border-radius:999px;font-size:11px;font-weight:700;background:<?php echo esc_attr($bg); ?>;"><?php echo esc_html(strtoupper($st)); ?></span>
                            </td>
                            <td><?php echo esc_html((string) ($entry['message'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
