<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'mp_site_config_register_admin_page');
add_action('admin_enqueue_scripts', 'mp_site_config_enqueue_admin_assets');

/**
 * Registers the native Site Configuration admin screen.
 */
function mp_site_config_register_admin_page() {
    add_menu_page(
        'Plataforma',
        'Plataforma',
        'manage_options',
        'mp-site-config',
        'mp_site_config_render_admin_page',
        'dashicons-admin-generic',
        58
    );

    add_submenu_page(
        'mp-site-config',
        'Configuración del Sitio',
        'Configuración',
        'manage_options',
        'mp-site-config',
        'mp_site_config_render_admin_page'
    );
}

/**
 * Enqueues media uploader only on our configuration page.
 */
function mp_site_config_enqueue_admin_assets($hook) {
    if ($hook !== 'toplevel_page_mp-site-config') {
        return;
    }
    wp_enqueue_media();
}

/**
 * Extracts a #rrggbb hex color from #hex or rgb/rgba(...) for <input type="color"> display.
 */
function mp_site_extract_preview_hex($value) {
    $value = trim((string) $value);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
        return strtolower($value);
    }
    if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $value, $m)) {
        return strtolower('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
    }
    if (preg_match('/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $value, $m)) {
        return sprintf(
            '#%02x%02x%02x',
            min(255, max(0, (int) $m[1])),
            min(255, max(0, (int) $m[2])),
            min(255, max(0, (int) $m[3]))
        );
    }
    return '#888888';
}

/**
 * Renders the 5-tab native admin page for Site Config.
 */
function mp_site_config_render_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $notice = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['mp_site_config_reset']) && check_admin_referer('mp_site_config_reset_action', 'mp_site_config_reset_nonce')) {
            delete_option(MP_SITE_THEME_OPTION_KEY);
            $notice = array(
                'type'    => 'success',
                'message' => 'Configuración restaurada a los valores por defecto.',
            );
        } elseif (isset($_POST['mp_site_config_test_alert']) && check_admin_referer('mp_site_config_save_action', 'mp_site_config_save_nonce')) {
            $res = function_exists('mp_site_send_admin_alert')
                ? mp_site_send_admin_alert('manual_test', 'Prueba de alerta', 'Conexión de alertas activa desde WP Admin.', 0)
                : array('ok' => false, 'sent' => array(), 'errors' => array('Módulo de alertas no cargado.'));
            if (!empty($res['ok'])) {
                $extra = !empty($res['errors']) ? ' (Errores parciales: ' . implode('; ', $res['errors']) . ')' : '';
                $notice = array(
                    'type'    => 'success',
                    'message' => 'Alerta de prueba enviada por: ' . implode(', ', $res['sent']) . '.' . $extra,
                );
            } else {
                $notice = array(
                    'type'    => 'error',
                    'message' => 'No se pudo enviar la alerta: ' . implode('; ', $res['errors']),
                );
            }
        } elseif (isset($_POST['mp_site_config_save_reminders']) && check_admin_referer('mp_site_config_save_action', 'mp_site_config_save_nonce')) {
            $raw_rems = isset($_POST['mp_reminders']) && is_array($_POST['mp_reminders']) ? $_POST['mp_reminders'] : array();
            $clean_rems = function_exists('mp_site_sanitize_payment_reminders') ? mp_site_sanitize_payment_reminders($raw_rems) : array();
            update_option(MP_SITE_REMINDERS_OPTION, $clean_rems, false);
            $notice = array(
                'type'    => 'success',
                'message' => 'Recordatorios de pagos guardados (' . count($clean_rems) . ').',
            );
        } elseif (isset($_POST['mp_site_config_mark_reminder_paid']) && check_admin_referer('mp_site_config_save_action', 'mp_site_config_save_nonce')) {
            $rem_id = sanitize_key((string) $_POST['mp_site_config_mark_reminder_paid']);
            $rems   = function_exists('mp_site_get_payment_reminders') ? mp_site_get_payment_reminders() : array();
            $updated_name = '';
            foreach ($rems as &$rem_row) {
                if ($rem_row['id'] !== $rem_id) {
                    continue;
                }
                $updated_name = $rem_row['name'];
                $next_date    = mp_site_advance_reminder_date($rem_row['nextDueDate'], $rem_row['periodicity']);
                if ($next_date === null) {
                    $rem_row['active'] = false;
                } else {
                    $rem_row['nextDueDate'] = $next_date;
                }
                break;
            }
            unset($rem_row);
            update_option(MP_SITE_REMINDERS_OPTION, $rems, false);
            $notice = array(
                'type'    => 'success',
                'message' => $updated_name !== ''
                    ? 'Servicio "' . $updated_name . '" marcado como pagado y fecha actualizada.'
                    : 'Recordatorio actualizado.',
            );
        } elseif (isset($_POST['mp_site_config_clear_mail_error']) && check_admin_referer('mp_site_config_save_action', 'mp_site_config_save_nonce')) {
            if (function_exists('mp_site_clear_mail_failure')) {
                mp_site_clear_mail_failure();
            }
            $notice = array(
                'type'    => 'success',
                'message' => 'Alerta de error de correo descartada.',
            );
        } elseif (isset($_POST['mp_site_config_test_email']) && check_admin_referer('mp_site_config_save_action', 'mp_site_config_save_nonce')) {
            $test_to = isset($_POST['mp_smtp_test_to']) ? sanitize_email((string) wp_unslash($_POST['mp_smtp_test_to'])) : '';
            $result  = function_exists('mp_site_send_test_email')
                ? mp_site_send_test_email($test_to)
                : array('ok' => false, 'error' => 'Módulo SMTP no cargado.');
            if (!empty($result['ok'])) {
                $notice = array(
                    'type'    => 'success',
                    'message' => 'Correo de prueba enviado correctamente a ' . $test_to . '. Revisa tu bandeja (y spam).',
                );
            } else {
                $notice = array(
                    'type'    => 'error',
                    'message' => 'Error al enviar correo de prueba: ' . (string) $result['error'],
                );
            }
        } elseif (isset($_POST['mp_site_config_save']) && check_admin_referer('mp_site_config_save_action', 'mp_site_config_save_nonce')) {
            $raw       = isset($_POST['mp_cfg']) && is_array($_POST['mp_cfg']) ? $_POST['mp_cfg'] : array();
            $sanitized = mp_site_sanitize_options($raw);
            update_option(MP_SITE_THEME_OPTION_KEY, $sanitized, false);
            $notice = array(
                'type'    => 'success',
                'message' => 'Configuración guardada. El frontend la actualizará automáticamente (caché máx. 5 min).',
            );
        }
    }

    $base_config    = mp_site_get_config();
    $defaults       = mp_site_get_default_options();
    $options        = mp_site_get_saved_options();
    $palette_schema = mp_site_get_palette_schema();
    $fonts          = mp_site_get_available_fonts();
    $animations     = mp_site_get_available_animations();
    $blend_modes    = mp_site_get_blend_modes();
    $iso_preview    = !empty($options['branding']['iso']) ? $options['branding']['iso'] : '';
    $endpoint_url   = rest_url($base_config['api_namespace'] . '/site-config');
    $hidden_slugs   = isset($options['visibility']['hiddenSlugs']) && is_array($options['visibility']['hiddenSlugs'])
        ? $options['visibility']['hiddenSlugs']
        : array();
    $hidden_count   = count($hidden_slugs);

    // Fetch ALL providers (including currently hidden) so admin can hide/restore them.
    if (function_exists('mp_providers_get_provider_users')) {
        $all_providers = mp_providers_get_provider_users(true);
    } else {
        $role_name     = defined('MP_PROVIDER_ROLE') ? (string) MP_PROVIDER_ROLE : 'wc_product_vendors_admin_vendor';
        $provider_q    = new WP_User_Query(array(
            'role'    => $role_name,
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ));
        $all_providers = $provider_q->get_results();
    }
    if (!is_array($all_providers)) {
        $all_providers = array();
    }

    // Track slugs not matched by existing users so they remain editable in the extra field.
    $known_slugs = array();
    foreach ($all_providers as $u) {
        $known_slugs[] = sanitize_title($u->user_nicename !== '' ? $u->user_nicename : $u->user_login);
    }
    $extra_hidden_slugs = array_values(array_diff($hidden_slugs, $known_slugs));
    $health             = function_exists('mp_site_health_get_report') ? mp_site_health_get_report() : null;
    $health_errors      = $health ? (int) $health['counts']['error'] : 0;
    $health_warnings    = $health ? (int) $health['counts']['warning'] : 0;
    $health_issues      = $health ? (int) $health['counts']['issues'] : 0;
    ?>
    <div class="wrap mp-cfg-wrap">
        <h1>Configuración del Sitio</h1>
        <p class="description">
            Control central de branding, colores Light/Dark, tipografías self-hosted y animaciones de fondo para el frontend.
            Endpoint activo: <code><a href="<?php echo esc_url($endpoint_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($endpoint_url); ?></a></code>
        </p>

        <?php if ($notice !== null) : ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
                <p><?php echo esc_html($notice['message']); ?></p>
            </div>
        <?php endif; ?>

        <style>
            .mp-cfg-wrap { max-width: 1120px; }
            .mp-cfg-tabs { display: flex; gap: 6px; margin: 18px 0 0; border-bottom: 1px solid #c3c4c7; flex-wrap: wrap; }
            .mp-cfg-tab-btn {
                padding: 10px 16px;
                border: 1px solid transparent;
                border-bottom: none;
                background: transparent;
                cursor: pointer;
                font-size: 13px;
                font-weight: 600;
                color: #50575e;
                border-radius: 4px 4px 0 0;
                margin-bottom: -1px;
            }
            .mp-cfg-tab-btn:hover { color: #1d2327; }
            .mp-cfg-tab-btn.is-active {
                background: #fff;
                color: #1d2327;
                border-color: #c3c4c7;
                border-bottom-color: #fff;
            }
            .mp-cfg-panel { display: none; background: #fff; border: 1px solid #c3c4c7; border-top: none; padding: 20px; }
            .mp-cfg-panel.is-active { display: block; }
            .mp-cfg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; }
            .mp-cfg-card {
                border: 1px solid #dcdcde;
                border-radius: 6px;
                padding: 16px;
                background: #fcfcfd;
            }
            .mp-cfg-card h3 { margin: 0 0 12px; font-size: 14px; border-bottom: 1px solid #e5e7eb; padding-bottom: 8px; }
            .mp-cfg-field { margin-bottom: 12px; }
            .mp-cfg-field:last-child { margin-bottom: 0; }
            .mp-cfg-field label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 4px; color: #2c3338; }
            .mp-cfg-color-row { display: flex; align-items: center; gap: 8px; }
            .mp-cfg-color-row input[type="color"] {
                width: 40px;
                height: 32px;
                padding: 1px;
                border: 1px solid #8c8f94;
                border-radius: 4px;
                background: #fff;
                cursor: pointer;
                flex-shrink: 0;
            }
            .mp-cfg-color-row input[type="text"] { width: 100%; font-family: ui-monospace, SFMono-Regular, monospace; font-size: 12px; }
            .mp-cfg-reset-btn {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                height: 32px;
                padding: 0 8px;
                border: 1px solid #dcdcde;
                border-radius: 4px;
                background: #f6f7f7;
                color: #646970;
                font-size: 12px;
                line-height: 1;
                cursor: pointer;
                flex-shrink: 0;
                opacity: 0.65;
                transition: opacity 150ms ease, border-color 150ms ease, background 150ms ease, color 150ms ease;
            }
            .mp-cfg-reset-btn:hover { opacity: 1; border-color: #8c8f94; color: #1d2327; }
            .mp-cfg-reset-btn.is-modified {
                opacity: 1;
                border-color: #2271b1;
                background: #f0f6fc;
                color: #135e96;
            }
            .mp-cfg-default-dot {
                position: relative;
                width: 14px;
                height: 14px;
                border-radius: 3px;
                border: 1px solid rgba(0, 0, 0, 0.2);
                overflow: hidden;
                flex-shrink: 0;
                background-image:
                    linear-gradient(45deg, #d1d5db 25%, transparent 25%),
                    linear-gradient(-45deg, #d1d5db 25%, transparent 25%),
                    linear-gradient(45deg, transparent 75%, #d1d5db 75%),
                    linear-gradient(-45deg, transparent 75%, #d1d5db 75%);
                background-size: 6px 6px;
                background-position: 0 0, 0 3px, 3px -3px, -3px 0;
            }
            .mp-cfg-default-dot > span {
                position: absolute;
                inset: 0;
                display: block;
            }
            .mp-cfg-iso-preview {
                width: 96px;
                height: 64px;
                border-radius: 6px;
                background: #111827;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 8px;
                border: 1px solid #374151;
            }
            .mp-cfg-iso-preview img { max-width: 100%; max-height: 100%; object-fit: contain; }
            .mp-cfg-checkbox-list { display: flex; flex-direction: column; gap: 8px; }
            .mp-cfg-checkbox-list label { font-weight: 500; display: flex; align-items: center; gap: 8px; cursor: pointer; }
            .mp-cfg-actions { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px; flex-wrap: wrap; }
            .mp-cfg-badge {
                display: inline-block;
                margin-left: 6px;
                padding: 1px 6px;
                border-radius: 999px;
                background: #d63638;
                color: #fff;
                font-size: 11px;
                font-weight: 600;
                line-height: 1.4;
            }
            .mp-cfg-provider-list {
                max-height: 320px;
                overflow-y: auto;
                border: 1px solid #dcdcde;
                border-radius: 4px;
                background: #fff;
                padding: 4px;
            }
            .mp-cfg-provider-row {
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 6px 8px;
                border-radius: 4px;
                cursor: pointer;
                font-size: 12px;
            }
            .mp-cfg-provider-row:hover { background: #f6f7f7; }
            .mp-cfg-provider-row.is-hidden { background: #fcf0f1; color: #8a2424; }
            .mp-cfg-provider-row code { font-size: 11px; color: #646970; margin-left: auto; }
            .mp-cfg-cheatsheet {
                margin-top: 10px;
                padding: 10px 12px;
                background: #f6f7f7;
                border: 1px solid #dcdcde;
                border-radius: 4px;
                font-size: 12px;
                line-height: 1.65;
            }
            .mp-cfg-cheatsheet code { font-size: 11px; }
        </style>

        <nav class="mp-cfg-tabs" role="tablist">
            <button type="button" class="mp-cfg-tab-btn is-active" data-tab="general">General &amp; Branding</button>
            <button type="button" class="mp-cfg-tab-btn" data-tab="light">Colores Light</button>
            <button type="button" class="mp-cfg-tab-btn" data-tab="dark">Colores Dark</button>
            <button type="button" class="mp-cfg-tab-btn" data-tab="typography">Tipografías</button>
            <button type="button" class="mp-cfg-tab-btn" data-tab="animations">Animaciones de Fondo</button>
            <button type="button" class="mp-cfg-tab-btn" data-tab="emergency">
                CSS, JS y Hotfix<?php if ($hidden_count > 0) : ?><span class="mp-cfg-badge"><?php echo esc_html((string) $hidden_count); ?></span><?php endif; ?>
            </button>
            <button type="button" class="mp-cfg-tab-btn" data-tab="health">
                Salud del Sistema<?php if ($health_issues > 0) : ?><span class="mp-cfg-badge" style="background:<?php echo $health_errors > 0 ? '#dc2626' : '#d97706'; ?>;"><?php echo esc_html((string) $health_issues); ?></span><?php else : ?><span class="mp-cfg-badge" style="background:#16a34a;">OK</span><?php endif; ?>
            </button>
        </nav>

        <form method="post" action="">
            <?php wp_nonce_field('mp_site_config_save_action', 'mp_site_config_save_nonce'); ?>

            <!-- TAB 1: GENERAL & BRANDING -->
            <div class="mp-cfg-panel is-active" data-panel="general">
                <div class="mp-cfg-grid">
                    <div class="mp-cfg-card">
                        <h3>Branding y Logo</h3>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-brand-text">Texto principal del logo (brandText)</label>
                            <input
                                type="text"
                                id="mp-cfg-brand-text"
                                name="mp_cfg[branding][brandText]"
                                value="<?php echo esc_attr($options['branding']['brandText']); ?>"
                                placeholder="<?php echo esc_attr($base_config['brand_name']); ?> (wp-config.php)"
                                class="regular-text"
                                style="width:100%;"
                            />
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-subbrand-text">Submarca / vertical (subBrandText)</label>
                            <input
                                type="text"
                                id="mp-cfg-subbrand-text"
                                name="mp_cfg[branding][subBrandText]"
                                value="<?php echo esc_attr($options['branding']['subBrandText']); ?>"
                                placeholder="<?php echo esc_attr($base_config['site_label']); ?> (wp-config.php)"
                                class="regular-text"
                                style="width:100%;"
                            />
                        </div>

                        <div class="mp-cfg-field">
                            <label style="display:flex;align-items:center;gap:8px;font-weight:500;">
                                <input
                                    type="checkbox"
                                    name="mp_cfg[branding][copyright]"
                                    value="1"
                                    <?php checked($options['branding']['copyright']); ?>
                                />
                                Mostrar símbolo © en el logo
                            </label>
                        </div>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>Isotipo (SVG recomendado)</h3>
                        <div style="display:flex;align-items:center;gap:14px;margin-bottom:12px;">
                            <div class="mp-cfg-iso-preview" id="mp-cfg-iso-preview">
                                <?php if ($iso_preview !== '') : ?>
                                    <img src="<?php echo esc_url($iso_preview); ?>" alt="Isotipo" />
                                <?php else : ?>
                                    <span style="color:#9ca3af;font-size:11px;">Local</span>
                                <?php endif; ?>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:6px;">
                                <button type="button" class="button" id="mp-cfg-iso-pick">Seleccionar / subir SVG</button>
                                <button type="button" class="button-link-delete" id="mp-cfg-iso-clear" style="text-align:left;padding:0;border:0;background:none;cursor:pointer;">
                                    Usar isotipo local por defecto
                                </button>
                            </div>
                        </div>

                        <input type="hidden" id="mp-cfg-iso-id" name="mp_cfg[branding][isoId]" value="<?php echo esc_attr((string) $options['branding']['isoId']); ?>" />

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-iso-url">URL directa (opcional, ej. CDN)</label>
                            <input
                                type="url"
                                id="mp-cfg-iso-url"
                                name="mp_cfg[branding][isoUrl]"
                                value="<?php echo esc_attr($options['branding']['isoUrl']); ?>"
                                placeholder="https://cdn.topclassclub.com/..."
                                class="regular-text"
                                style="width:100%;"
                            />
                        </div>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>Contacto y Constantes Activas</h3>
                        <div class="mp-cfg-field">
                            <label for="mp-cfg-contact-id">ID del Formulario de Contacto</label>
                            <input
                                type="text"
                                id="mp-cfg-contact-id"
                                name="mp_cfg[contact][formId]"
                                value="<?php echo esc_attr($options['contact']['formId']); ?>"
                                placeholder="Ej: 1234"
                                class="regular-text"
                                style="width:100%;"
                            />
                        </div>
                        <p class="description" style="margin-top:12px;">
                            <strong>Slug sitio:</strong> <code><?php echo esc_html($base_config['site_slug']); ?></code><br />
                            <strong>Namespace:</strong> <code><?php echo esc_html($base_config['api_namespace']); ?></code><br />
                            <strong>CDN:</strong> <code><?php echo esc_html($base_config['cloudfront_domain'] !== '' ? $base_config['cloudfront_domain'] : 'No definido'); ?></code>
                        </p>
                    </div>

                    <?php
                    $smtp_cfg       = function_exists('mp_site_get_smtp_config') ? mp_site_get_smtp_config() : array('enabled' => false, 'host' => '', 'port' => 465, 'secure' => 'ssl', 'from' => '', 'from_name' => '');
                    $default_test   = isset($_POST['mp_smtp_test_to']) ? sanitize_email((string) wp_unslash($_POST['mp_smtp_test_to'])) : sanitize_email((string) get_option('admin_email'));
                    $smtp_badge_css = $smtp_cfg['enabled']
                        ? 'background:#dcfce7;color:#166534;border:1px solid #86efac;'
                        : 'background:#fef3c7;color:#92400e;border:1px solid #fcd34d;';
                    ?>
                    <div class="mp-cfg-card" style="grid-column: 1 / -1;">
                        <h3>Correo saliente (SMTP)</h3>
                        <p style="margin:0 0 10px;">
                            <span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;<?php echo esc_attr($smtp_badge_css); ?>">
                                <?php echo $smtp_cfg['enabled'] ? 'Activo (SMTP)' : 'Inactivo (usando PHP mail())'; ?>
                            </span>
                            <?php if ($smtp_cfg['enabled']) : ?>
                                <span style="font-size:12px;color:#50575e;margin-left:8px;">
                                    <code><?php echo esc_html($smtp_cfg['host'] . ':' . $smtp_cfg['port'] . ($smtp_cfg['secure'] !== '' ? ' / ' . $smtp_cfg['secure'] : '')); ?></code>
                                    <?php if ($smtp_cfg['from'] !== '') : ?>
                                        · Remitente: <code><?php echo esc_html($smtp_cfg['from']); ?></code>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </p>

                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:10px;">
                            <label for="mp-smtp-test-to" class="screen-reader-text">Correo de prueba</label>
                            <input
                                type="email"
                                id="mp-smtp-test-to"
                                name="mp_smtp_test_to"
                                value="<?php echo esc_attr($default_test); ?>"
                                placeholder="tu@correo.com"
                                class="regular-text"
                                style="max-width:300px;"
                            />
                            <button type="submit" name="mp_site_config_test_email" value="1" class="button">
                                Enviar correo de prueba
                            </button>
                        </div>

                        <p class="description">
                            Las credenciales viven solo en <code>wp-config.php</code> (nunca en la base de datos):
                            <code>MP_SMTP_HOST</code>, <code>MP_SMTP_PORT</code>, <code>MP_SMTP_SECURE</code> (<code>ssl</code>/<code>tls</code>),
                            <code>MP_SMTP_USER</code>, <code>MP_SMTP_PASS</code>, <code>MP_SMTP_FROM</code> y <code>MP_SMTP_FROM_NAME</code>.
                        </p>
                    </div>

                    <div class="mp-cfg-card" style="grid-column: 1 / -1;">
                        <h3>Categorías de Modelos (solo Admin)</h3>
                        <p class="description" style="margin-bottom:12px;">
                            Solo el administrador puede crear o eliminar categorías. Las modelos únicamente pueden seleccionar entre las que definas aquí desde su perfil (<code>servicio</code>, <code>contenido</code> y <code>sale</code> también se asignan automáticamente cuando aplican).
                        </p>

                        <table class="widefat striped" id="mp-cfg-categories-table" style="max-width:720px;">
                            <thead>
                                <tr>
                                    <th style="width:45%;">Nombre visible</th>
                                    <th style="width:40%;">Slug (URL / filtro)</th>
                                    <th style="width:15%;"></th>
                                </tr>
                            </thead>
                            <tbody id="mp-cfg-categories-body">
                                <?php
                                $cat_rows = isset($options['categories']) && is_array($options['categories'])
                                    ? array_values($options['categories'])
                                    : mp_site_get_default_categories();
                                foreach ($cat_rows as $idx => $cat) :
                                    ?>
                                    <tr class="mp-cfg-cat-row">
                                        <td>
                                            <input
                                                type="text"
                                                name="mp_cfg[categories][<?php echo esc_attr((string) $idx); ?>][label]"
                                                value="<?php echo esc_attr($cat['label']); ?>"
                                                placeholder="Ej: Activa"
                                                style="width:100%;"
                                            />
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                name="mp_cfg[categories][<?php echo esc_attr((string) $idx); ?>][slug]"
                                                value="<?php echo esc_attr($cat['slug']); ?>"
                                                placeholder="ej: activa (opcional)"
                                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;"
                                            />
                                        </td>
                                        <td style="text-align:right;">
                                            <button type="button" class="button-link-delete mp-cfg-cat-remove" style="border:0;background:none;cursor:pointer;">
                                                Quitar
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <p style="margin:12px 0 0;">
                            <button type="button" class="button" id="mp-cfg-cat-add">+ Agregar categoría</button>
                        </p>
                    </div>
                </div>
            </div>

            <!-- TAB 2 & 3: COLORES LIGHT / DARK -->
            <?php foreach (array('light', 'dark') as $mode) : ?>
                <?php
                $mode_swatches = array();
                foreach ($defaults['theme'][$mode] as $swatch_key => $swatch_val) {
                    if ($swatch_key === 'glassBlur') {
                        continue;
                    }
                    $hex = mp_site_extract_preview_hex($swatch_val);
                    if (!in_array($hex, $mode_swatches, true)) {
                        $mode_swatches[] = $hex;
                    }
                }
                $datalist_id = 'mp-cfg-swatches-' . $mode;
                ?>
                <div class="mp-cfg-panel" data-panel="<?php echo esc_attr($mode); ?>">
                    <datalist id="<?php echo esc_attr($datalist_id); ?>">
                        <?php foreach ($mode_swatches as $swatch_hex) : ?>
                            <option value="<?php echo esc_attr($swatch_hex); ?>"></option>
                        <?php endforeach; ?>
                    </datalist>
                    <div class="mp-cfg-grid">
                        <?php foreach ($palette_schema as $group_title => $fields) : ?>
                            <div class="mp-cfg-card">
                                <h3><?php echo esc_html($group_title); ?></h3>
                                <?php foreach ($fields as $token_key => $meta) : ?>
                                    <?php
                                    $val         = $options['theme'][$mode][$token_key];
                                    $default_val = $defaults['theme'][$mode][$token_key];
                                    $is_modified = strtolower(trim($val)) !== strtolower(trim($default_val));
                                    $input_id    = 'mp-cfg-' . $mode . '-' . $token_key;
                                    $reset_title = 'Default: ' . $default_val . ' — Click para restaurar solo esta variable';
                                    ?>
                                    <div class="mp-cfg-field">
                                        <label for="<?php echo esc_attr($input_id); ?>"><?php echo esc_html($meta['label']); ?></label>
                                        <?php if ($meta['type'] === 'color') : ?>
                                            <div class="mp-cfg-color-row">
                                                <input
                                                    type="color"
                                                    list="<?php echo esc_attr($datalist_id); ?>"
                                                    value="<?php echo esc_attr(mp_site_extract_preview_hex($val)); ?>"
                                                    data-target="<?php echo esc_attr($input_id); ?>"
                                                    class="mp-cfg-color-picker"
                                                    aria-label="Selector <?php echo esc_attr($meta['label']); ?>"
                                                />
                                                <input
                                                    type="text"
                                                    id="<?php echo esc_attr($input_id); ?>"
                                                    name="mp_cfg[theme][<?php echo esc_attr($mode); ?>][<?php echo esc_attr($token_key); ?>]"
                                                    value="<?php echo esc_attr($val); ?>"
                                                    data-default="<?php echo esc_attr($default_val); ?>"
                                                    class="mp-cfg-color-text"
                                                />
                                                <button
                                                    type="button"
                                                    class="mp-cfg-reset-btn<?php echo $is_modified ? ' is-modified' : ''; ?>"
                                                    data-target="<?php echo esc_attr($input_id); ?>"
                                                    data-default="<?php echo esc_attr($default_val); ?>"
                                                    title="<?php echo esc_attr($reset_title); ?>"
                                                    aria-label="<?php echo esc_attr($reset_title); ?>"
                                                >
                                                    <span class="mp-cfg-default-dot" aria-hidden="true">
                                                        <span style="background:<?php echo esc_attr($default_val); ?>;"></span>
                                                    </span>
                                                    <span aria-hidden="true">↺</span>
                                                </button>
                                            </div>
                                        <?php else : ?>
                                            <div class="mp-cfg-color-row">
                                                <input
                                                    type="text"
                                                    id="<?php echo esc_attr($input_id); ?>"
                                                    name="mp_cfg[theme][<?php echo esc_attr($mode); ?>][<?php echo esc_attr($token_key); ?>]"
                                                    value="<?php echo esc_attr($val); ?>"
                                                    data-default="<?php echo esc_attr($default_val); ?>"
                                                    placeholder="8px"
                                                    class="mp-cfg-color-text"
                                                    style="width:120px;flex-shrink:0;"
                                                />
                                                <button
                                                    type="button"
                                                    class="mp-cfg-reset-btn<?php echo $is_modified ? ' is-modified' : ''; ?>"
                                                    data-target="<?php echo esc_attr($input_id); ?>"
                                                    data-default="<?php echo esc_attr($default_val); ?>"
                                                    title="<?php echo esc_attr($reset_title); ?>"
                                                    aria-label="<?php echo esc_attr($reset_title); ?>"
                                                >
                                                    <span>Default: <?php echo esc_html($default_val); ?></span>
                                                    <span aria-hidden="true">↺</span>
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- TAB 4: TIPOGRAFIAS -->
            <div class="mp-cfg-panel" data-panel="typography">
                <div class="mp-cfg-grid">
                    <div class="mp-cfg-card">
                        <h3>Fuentes disponibles en Next.js (1 a 3)</h3>
                        <p class="description" style="margin-bottom:12px;">
                            Catálogo optimizado vía <code>next/font/google</code> en <code>src/styles/fonts/fonts.ts</code>. Solo se cargan las que marques.
                        </p>
                        <div class="mp-cfg-checkbox-list" id="mp-cfg-fonts-list">
                            <?php foreach ($fonts as $font_key => $font_meta) : ?>
                                <label>
                                    <input
                                        type="checkbox"
                                        class="mp-cfg-font-check"
                                        name="mp_cfg[typography][enabled][]"
                                        value="<?php echo esc_attr($font_key); ?>"
                                        <?php checked(in_array($font_key, $options['typography']['enabled'], true)); ?>
                                    />
                                    <?php echo esc_html($font_meta['label']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="description" id="mp-cfg-font-hint" style="margin-top:10px;color:#b45309;display:none;"></p>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>Asignación por rol</h3>
                        <div class="mp-cfg-field">
                            <label for="mp-cfg-font-primary">Fuente principal (body)</label>
                            <select id="mp-cfg-font-primary" name="mp_cfg[typography][primary]" style="width:100%;">
                                <?php foreach ($fonts as $font_key => $font_meta) : ?>
                                    <option value="<?php echo esc_attr($font_key); ?>" <?php selected($options['typography']['primary'], $font_key); ?>>
                                        <?php echo esc_html($font_meta['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-font-display">Fuente display (logo / títulos)</label>
                            <select id="mp-cfg-font-display" name="mp_cfg[typography][display]" style="width:100%;">
                                <?php foreach ($fonts as $font_key => $font_meta) : ?>
                                    <option value="<?php echo esc_attr($font_key); ?>" <?php selected($options['typography']['display'], $font_key); ?>>
                                        <?php echo esc_html($font_meta['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-font-accent">Fuente acento (opcional)</label>
                            <select id="mp-cfg-font-accent" name="mp_cfg[typography][accent]" style="width:100%;">
                                <option value="" <?php selected($options['typography']['accent'], ''); ?>>— Usar fuente principal —</option>
                                <?php foreach ($fonts as $font_key => $font_meta) : ?>
                                    <option value="<?php echo esc_attr($font_key); ?>" <?php selected($options['typography']['accent'], $font_key); ?>>
                                        <?php echo esc_html($font_meta['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 5: ANIMACIONES DE FONDO -->
            <div class="mp-cfg-panel" data-panel="animations">
                <div class="mp-cfg-grid">
                    <?php
                    $slot_meta = array(
                        'body' => array(
                            'title' => 'Body Background Animation',
                            'desc'  => 'Se renderiza detrás de toda la aplicación (fuera de <main>). Si apagas un breakpoint, el componente ni se monta.',
                        ),
                        'main' => array(
                            'title' => 'Main Container Background Animation',
                            'desc'  => 'Se renderiza dentro de <main>, debajo de la capa glass-blur del contenido.',
                        ),
                    );
                    foreach ($slot_meta as $slot_key => $info) :
                        $slot_cfg = $options['animations'][$slot_key];
                        ?>
                        <div class="mp-cfg-card">
                            <h3><?php echo esc_html($info['title']); ?></h3>
                            <p class="description" style="margin-bottom:12px;"><?php echo esc_html($info['desc']); ?></p>

                            <div class="mp-cfg-field">
                                <label>Efectos activos (selección múltiple)</label>
                                <div class="mp-cfg-checkbox-list">
                                    <?php foreach ($animations[$slot_key] as $eff_key => $eff_label) : ?>
                                        <label>
                                            <input
                                                type="checkbox"
                                                name="mp_cfg[animations][<?php echo esc_attr($slot_key); ?>][effects][]"
                                                value="<?php echo esc_attr($eff_key); ?>"
                                                <?php checked(in_array($eff_key, $slot_cfg['effects'], true)); ?>
                                            />
                                            <?php echo esc_html($eff_label); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="mp-cfg-field" style="display:flex;gap:18px;margin-top:14px;">
                                <label style="display:flex;align-items:center;gap:6px;font-weight:500;">
                                    <input
                                        type="checkbox"
                                        name="mp_cfg[animations][<?php echo esc_attr($slot_key); ?>][desktop]"
                                        value="1"
                                        <?php checked($slot_cfg['desktop']); ?>
                                    />
                                    Activar en Desktop
                                </label>
                                <label style="display:flex;align-items:center;gap:6px;font-weight:500;">
                                    <input
                                        type="checkbox"
                                        name="mp_cfg[animations][<?php echo esc_attr($slot_key); ?>][mobile]"
                                        value="1"
                                        <?php checked($slot_cfg['mobile']); ?>
                                    />
                                    Activar en Mobile
                                </label>
                            </div>

                            <div class="mp-cfg-field" style="display:grid;grid-template-columns:1fr 110px;gap:12px;margin-top:12px;">
                                <div>
                                    <label for="mp-cfg-anim-blend-<?php echo esc_attr($slot_key); ?>">Blend Mode</label>
                                    <select
                                        id="mp-cfg-anim-blend-<?php echo esc_attr($slot_key); ?>"
                                        name="mp_cfg[animations][<?php echo esc_attr($slot_key); ?>][blendMode]"
                                        style="width:100%;"
                                    >
                                        <?php foreach ($blend_modes as $bm_key => $bm_label) : ?>
                                            <option value="<?php echo esc_attr($bm_key); ?>" <?php selected($slot_cfg['blendMode'], $bm_key); ?>>
                                                <?php echo esc_html($bm_label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div>
                                    <label for="mp-cfg-anim-opacity-<?php echo esc_attr($slot_key); ?>">Opacity (0–1)</label>
                                    <input
                                        type="number"
                                        id="mp-cfg-anim-opacity-<?php echo esc_attr($slot_key); ?>"
                                        name="mp_cfg[animations][<?php echo esc_attr($slot_key); ?>][opacity]"
                                        value="<?php echo esc_attr((string) $slot_cfg['opacity']); ?>"
                                        min="0"
                                        max="1"
                                        step="0.05"
                                        style="width:100%;"
                                    />
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- TAB 6: CSS, JS Y HOTFIX -->
            <div class="mp-cfg-panel" data-panel="emergency">
                <div class="mp-cfg-grid">
                    <div class="mp-cfg-card">
                        <h3>Ocultar / Bloquear Modelos (Hotfix — sin borrar datos)</h3>
                        <p class="description" style="margin-bottom:12px;">
                            Las modelos marcadas se excluyen <strong>desde el servidor</strong> de la API, Home, Hero Banners, Moods, Búsqueda y <code>/modelo/{slug}</code> (devuelve HTTP 404). Sus fotos, datos y cuenta siguen intactos en WordPress.
                        </p>

                        <div class="mp-cfg-field">
                            <input
                                type="search"
                                id="mp-cfg-provider-filter"
                                placeholder="Filtrar por nombre o slug..."
                                style="width:100%;"
                            />
                        </div>

                        <div class="mp-cfg-provider-list" id="mp-cfg-provider-list">
                            <?php if (empty($all_providers)) : ?>
                                <p class="description" style="padding:8px;">No se encontraron modelos registradas.</p>
                            <?php else : ?>
                                <?php foreach ($all_providers as $prov_user) : ?>
                                    <?php
                                    $prov_slug = sanitize_title($prov_user->user_nicename !== '' ? $prov_user->user_nicename : $prov_user->user_login);
                                    $prov_name = trim($prov_user->first_name . ' ' . $prov_user->last_name);
                                    if ($prov_name === '') {
                                        $prov_name = $prov_user->display_name;
                                    }
                                    $is_hidden = in_array($prov_slug, $hidden_slugs, true);
                                    $search_text = strtolower($prov_name . ' ' . $prov_slug);
                                    ?>
                                    <label
                                        class="mp-cfg-provider-row<?php echo $is_hidden ? ' is-hidden' : ''; ?>"
                                        data-search="<?php echo esc_attr($search_text); ?>"
                                    >
                                        <input
                                            type="checkbox"
                                            class="mp-cfg-hide-check"
                                            name="mp_cfg[visibility][hiddenSlugs][]"
                                            value="<?php echo esc_attr($prov_slug); ?>"
                                            <?php checked($is_hidden); ?>
                                        />
                                        <span><?php echo esc_html($prov_name); ?></span>
                                        <code><?php echo esc_html($prov_slug); ?></code>
                                    </label>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div class="mp-cfg-field" style="margin-top:12px;">
                            <label for="mp-cfg-extra-slugs">Slugs adicionales (separados por coma)</label>
                            <input
                                type="text"
                                id="mp-cfg-extra-slugs"
                                name="mp_cfg[visibility][extraSlugs]"
                                value="<?php echo esc_attr(implode(', ', $extra_hidden_slugs)); ?>"
                                placeholder="ej: modelo-a, modelo-b"
                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;"
                            />
                        </div>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>Integraciones y Scripts (GA4 / Pixel / Maps)</h3>
                        <p class="description" style="margin-bottom:12px;">
                            Configura los IDs de seguimiento y API keys sin recompilar. Los scripts de analítica se cargan con <code>afterInteractive</code> para no bloquear el LCP.
                        </p>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-gtag-id">Google Analytics / gtag ID</label>
                            <input
                                type="text"
                                id="mp-cfg-gtag-id"
                                name="mp_cfg[integrations][gtagId]"
                                value="<?php echo esc_attr($options['integrations']['gtagId']); ?>"
                                placeholder="G-XXXXXXXXXX"
                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;"
                            />
                            <p class="description" style="margin-top:4px;">Default: <code>G-GDY39XBR13</code>. Déjalo vacío para desactivar GA4.</p>
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-pixel-id">Meta / Facebook Pixel ID</label>
                            <input
                                type="text"
                                id="mp-cfg-pixel-id"
                                name="mp_cfg[integrations][metaPixelId]"
                                value="<?php echo esc_attr($options['integrations']['metaPixelId']); ?>"
                                placeholder="123456789012345"
                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;"
                            />
                            <p class="description" style="margin-top:4px;">Solo dígitos. Déjalo vacío para no cargar el píxel.</p>
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-maps-key">Google Maps API Key</label>
                            <input
                                type="text"
                                id="mp-cfg-maps-key"
                                name="mp_cfg[integrations][googleMapsApiKey]"
                                value="<?php echo esc_attr($options['integrations']['googleMapsApiKey']); ?>"
                                placeholder="AIza..."
                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;"
                            />
                            <p class="description" style="margin-top:4px;">Alimenta de inmediato los mapas ACF del admin/vendor y queda lista en el endpoint para Next.js.</p>
                        </div>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>SEO Global y Plantillas de Perfiles</h3>
                        <p class="description" style="margin-bottom:12px;">
                            Define títulos y descripciones automáticas desde un solo punto. Placeholders disponibles:
                            <code>{{marca}}</code>, <code>{{submarca}}</code>, <code>{{sitio}}</code>, <code>{{nombre}}</code>, <code>{{comuna}}</code>, <code>{{precio}}</code>, <code>{{categorias}}</code>, <code>{{descripcion}}</code>.
                            Si una vendor tiene valores SEO propios en su perfil (<em>Promo / Redes</em>), esos tienen prioridad.
                        </p>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-seo-home-title">Título Home</label>
                            <input type="text" id="mp-cfg-seo-home-title" name="mp_cfg[seo][homeTitle]" value="<?php echo esc_attr($options['seo']['homeTitle']); ?>" style="width:100%;" />
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-seo-home-desc">Descripción Home</label>
                            <textarea id="mp-cfg-seo-home-desc" name="mp_cfg[seo][homeDescription]" rows="2" style="width:100%;"><?php echo esc_textarea($options['seo']['homeDescription']); ?></textarea>
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-seo-profile-title">Plantilla título de perfil</label>
                            <input type="text" id="mp-cfg-seo-profile-title" name="mp_cfg[seo][profileTitleTemplate]" value="<?php echo esc_attr($options['seo']['profileTitleTemplate']); ?>" style="width:100%;" />
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-seo-profile-desc">Plantilla descripción de perfil</label>
                            <textarea id="mp-cfg-seo-profile-desc" name="mp_cfg[seo][profileDescriptionTemplate]" rows="2" style="width:100%;"><?php echo esc_textarea($options['seo']['profileDescriptionTemplate']); ?></textarea>
                        </div>

                        <div class="mp-cfg-field">
                            <label for="mp-cfg-seo-keywords">Keywords globales (opcional, separadas por coma)</label>
                            <input type="text" id="mp-cfg-seo-keywords" name="mp_cfg[seo][keywords]" value="<?php echo esc_attr($options['seo']['keywords']); ?>" style="width:100%;" placeholder="escorts, contenido exclusivo, vip..." />
                        </div>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>CSS Adicional en &lt;head&gt;</h3>
                        <p class="description" style="margin-bottom:10px;">
                            Se inyecta justo <strong>debajo</strong> de las variables del tema (<code>#site-theme-vars</code>) en <code>&lt;style id="site-custom-css"&gt;</code>. Ideal para ajustes visuales urgentes o destacar una modelo puntual sin recompilar.
                        </p>

                        <div class="mp-cfg-field">
                            <textarea
                                id="mp-cfg-custom-css"
                                name="mp_cfg[customCss]"
                                rows="14"
                                spellcheck="false"
                                placeholder="/* Ejemplo: destacar una modelo puntual */&#10;.card-ejemplo-modelo {&#10;  outline: 2px solid var(--brand-accent);&#10;}"
                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;line-height:1.5;tab-size:2;"
                            ><?php echo esc_textarea($options['customCss']); ?></textarea>
                        </div>

                        <div class="mp-cfg-cheatsheet">
                            <strong>Clases disponibles por modelo:</strong><br />
                            <code>.card-{slug}</code> — Card de la modelo (home, búsqueda, relacionados)<br />
                            <code>.mood-{slug}</code> — Círculo y modal visor de moods<br />
                            <code>.banner-{slug}</code> — Slide del hero banner (fondo y captions)<br />
                            <code>.profile-{slug}</code> — Página de perfil <code>/modelo/{slug}</code>
                        </div>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>JS Adicional (afterInteractive)</h3>
                        <p class="description" style="margin-bottom:10px;">
                            Se ejecuta de forma no bloqueante (<code>afterInteractive</code>) en <code>&lt;Script id="site-custom-js"&gt;</code>. No incluyas etiquetas <code>&lt;script&gt;</code>; escribe solo el código JS.
                        </p>

                        <div class="mp-cfg-field">
                            <textarea
                                id="mp-cfg-custom-js"
                                name="mp_cfg[customJs]"
                                rows="10"
                                spellcheck="false"
                                placeholder="// Ejemplo: snippet temporal o evento rápido&#10;// console.log('TopClass ready');"
                                style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;line-height:1.5;tab-size:2;"
                            ><?php echo esc_textarea($options['customJs']); ?></textarea>
                        </div>
                    </div>

                    <div class="mp-cfg-card" style="grid-column: 1 / -1;">
                        <h3>Video Privado y Plantillas de Captions</h3>
                        <p class="description" style="margin-bottom:12px;">
                            La clave maestra habilita demos o landings privadas en <code>/ver/{productId}</code> (déjala vacía para permitir solo compradores, creadora o admin). Nunca se expone en el endpoint público.
                        </p>
                        <div class="mp-cfg-grid">
                            <div class="mp-cfg-field">
                                <label for="mp-cfg-pv-password">Clave de acceso a videos privados / demos</label>
                                <input
                                    type="text"
                                    id="mp-cfg-pv-password"
                                    name="mp_cfg[privateVideo][accessPassword]"
                                    value="<?php echo esc_attr($options['privateVideo']['accessPassword']); ?>"
                                    placeholder="Opcional (ej: demo2026)"
                                    autocomplete="off"
                                    style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;"
                                />
                            </div>
                            <div class="mp-cfg-field">
                                <label for="mp-cfg-pv-intro">Plantilla Intro (primeros 6s)</label>
                                <input
                                    type="text"
                                    id="mp-cfg-pv-intro"
                                    name="mp_cfg[privateVideo][introCaptionTemplate]"
                                    value="<?php echo esc_attr($options['privateVideo']['introCaptionTemplate']); ?>"
                                    placeholder="{{name}} · Contenido exclusivo"
                                    style="width:100%;"
                                />
                            </div>
                            <div class="mp-cfg-field">
                                <label for="mp-cfg-pv-outro">Plantilla Outro (últimos 6s)</label>
                                <input
                                    type="text"
                                    id="mp-cfg-pv-outro"
                                    name="mp_cfg[privateVideo][outroCaptionTemplate]"
                                    value="<?php echo esc_attr($options['privateVideo']['outroCaptionTemplate']); ?>"
                                    placeholder="{{name}} · {{site}}"
                                    style="width:100%;"
                                />
                            </div>
                        </div>
                        <p class="description" style="margin-top:6px;">
                            Variables dinámicas disponibles (se actualizan al instante en todos los videos sin reprocesar AWS): <code>{{name}}</code>, <code>{{title}}</code>, <code>{{site}}</code>.
                        </p>
                    </div>
                </div>
            </div>

            <!-- TAB 7: SALUD DEL SISTEMA -->
            <div class="mp-cfg-panel" data-panel="health">
                <?php if ($health !== null) : ?>
                    <?php
                    $status_badge = function ($status) {
                        if ($status === 'error') {
                            return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;">Error</span>';
                        }
                        if ($status === 'warning') {
                            return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;">Advertencia</span>';
                        }
                        return '<span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#dcfce7;color:#166534;border:1px solid #86efac;">OK</span>';
                    };
                    ?>
                    <div class="mp-cfg-card" style="margin-bottom:16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;">
                        <div style="font-size:13px;line-height:1.7;">
                            <strong>Resumen:</strong>
                            <span style="color:#991b1b;font-weight:600;margin-left:6px;"><?php echo esc_html((string) $health['counts']['error']); ?> error(es)</span> ·
                            <span style="color:#92400e;font-weight:600;"><?php echo esc_html((string) $health['counts']['warning']); ?> advertencia(s)</span> ·
                            <span style="color:#166534;font-weight:600;"><?php echo esc_html((string) $health['counts']['ok']); ?> OK</span>
                            <br />
                            <span style="color:#50575e;font-size:12px;">
                                PHP <code><?php echo esc_html($health['environment']['php']); ?></code> ·
                                WordPress <code><?php echo esc_html($health['environment']['wordpress']); ?></code> ·
                                WooCommerce <code><?php echo esc_html($health['environment']['woocommerce']); ?></code>
                            </span>
                        </div>
                        <?php if (!empty($health['mailFailure'])) : ?>
                            <button type="submit" name="mp_site_config_clear_mail_error" value="1" class="button">
                                Descartar error de correo
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="mp-cfg-card" style="margin-bottom:16px;">
                        <h3>Plugins propios</h3>
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th style="width:22%;">Plugin</th>
                                    <th style="width:10%;">Versión</th>
                                    <th style="width:13%;">Estado</th>
                                    <th style="width:13%;">Rutas REST</th>
                                    <th>Detalle / Motivo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($health['ownPlugins'] as $row) : ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo esc_html($row['label']); ?></strong><br />
                                            <code style="font-size:11px;color:#646970;"><?php echo esc_html($row['file']); ?></code>
                                        </td>
                                        <td><?php echo esc_html($row['version']); ?></td>
                                        <td><?php echo $status_badge($row['status']); ?></td>
                                        <td><code><?php echo esc_html($row['routes']); ?></code></td>
                                        <td><?php echo esc_html($row['detail']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mp-cfg-card" style="margin-bottom:16px;">
                        <h3>Servicios y Dependencias</h3>
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th style="width:30%;">Servicio / Dependencia</th>
                                    <th style="width:13%;">Estado</th>
                                    <th>Detalle / Motivo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($health['services'] as $row) : ?>
                                    <tr>
                                        <td><strong><?php echo esc_html($row['label']); ?></strong></td>
                                        <td><?php echo $status_badge($row['status']); ?></td>
                                        <td><?php echo esc_html($row['detail']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php
                    $alert_cfg = function_exists('mp_site_get_alert_channels_config')
                        ? mp_site_get_alert_channels_config()
                        : array('telegram' => array('enabled' => false), 'whatsapp' => array('enabled' => false));
                    $evaluated_rems = function_exists('mp_site_evaluate_payment_reminders') ? mp_site_evaluate_payment_reminders() : array();
                    $period_options = function_exists('mp_site_get_reminder_periodicity_options') ? mp_site_get_reminder_periodicity_options() : array();
                    ?>
                    <div class="mp-cfg-card" style="margin-bottom:16px;">
                        <h3>Alertas al celular (Telegram / WhatsApp)</h3>
                        <p style="margin:0 0 10px;font-size:12px;">
                            <strong>Telegram:</strong>
                            <?php echo !empty($alert_cfg['telegram']['enabled']) ? '<span style="color:#166534;font-weight:600;">Activo</span>' : '<span style="color:#646970;">No configurado</span>'; ?>
                            &nbsp;|&nbsp;
                            <strong>WhatsApp (CallMeBot):</strong>
                            <?php echo !empty($alert_cfg['whatsapp']['enabled']) ? '<span style="color:#166534;font-weight:600;">Activo</span>' : '<span style="color:#646970;">No configurado</span>'; ?>
                        </p>
                        <p style="margin:0 0 10px;">
                            <button type="submit" name="mp_site_config_test_alert" value="1" class="button">
                                Enviar alerta de prueba
                            </button>
                        </p>
                        <p class="description">
                            Define las credenciales solo en <code>wp-config.php</code> (se disparan automáticamente ante fallos SMTP, reclamos de servicio y pagos próximos a vencer):<br />
                            Telegram: <code>MP_ALERT_TELEGRAM_BOT_TOKEN</code>, <code>MP_ALERT_TELEGRAM_CHAT_ID</code><br />
                            WhatsApp CallMeBot: <code>MP_ALERT_WHATSAPP_PHONE</code>, <code>MP_ALERT_WHATSAPP_APIKEY</code>
                        </p>
                    </div>

                    <div class="mp-cfg-card">
                        <h3>Recordatorios de Pagos y Renovaciones</h3>
                        <p class="description" style="margin-bottom:10px;">
                            Un cron diario revisa estas fechas y te avisa por correo y push (Telegram/WhatsApp) cuando un servicio esté próximo a vencer o vencido.
                        </p>

                        <table class="widefat striped" id="mp-cfg-reminders-table">
                            <thead>
                                <tr>
                                    <th style="width:18%;">Servicio</th>
                                    <th style="width:14%;">Proveedor</th>
                                    <th style="width:14%;">Próximo pago</th>
                                    <th style="width:12%;">Periodicidad</th>
                                    <th style="width:8%;">Avisar (d)</th>
                                    <th style="width:11%;">Monto ref.</th>
                                    <th style="width:10%;">Estado</th>
                                    <th style="width:13%;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="mp-cfg-reminders-body">
                                <?php foreach ($evaluated_rems as $ridx => $rem) : ?>
                                    <?php
                                    $rstate = $rem['state'];
                                    if ($rstate === 'overdue') {
                                        $rem_badge = '<span style="display:inline-block;padding:2px 7px;border-radius:999px;font-size:11px;font-weight:600;background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;">Vencido</span>';
                                    } elseif ($rstate === 'due_soon') {
                                        $rem_badge = '<span style="display:inline-block;padding:2px 7px;border-radius:999px;font-size:11px;font-weight:600;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;">' . esc_html((string) $rem['daysLeft']) . 'd</span>';
                                    } elseif ($rstate === 'inactive') {
                                        $rem_badge = '<span style="display:inline-block;padding:2px 7px;border-radius:999px;font-size:11px;color:#646970;background:#f0f0f1;">Inactivo</span>';
                                    } else {
                                        $rem_badge = '<span style="display:inline-block;padding:2px 7px;border-radius:999px;font-size:11px;font-weight:600;background:#dcfce7;color:#166534;border:1px solid #86efac;">' . esc_html((string) $rem['daysLeft']) . 'd</span>';
                                    }
                                    ?>
                                    <tr class="mp-cfg-rem-row">
                                        <td>
                                            <input type="hidden" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][id]" value="<?php echo esc_attr($rem['id']); ?>" />
                                            <input type="hidden" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][active]" value="<?php echo !empty($rem['active']) ? '1' : '0'; ?>" />
                                            <input type="text" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][name]" value="<?php echo esc_attr($rem['name']); ?>" placeholder="Ej: VPS API" style="width:100%;" />
                                        </td>
                                        <td><input type="text" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][provider]" value="<?php echo esc_attr($rem['provider']); ?>" placeholder="Ej: DigitalOcean" style="width:100%;" /></td>
                                        <td><input type="date" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][nextDueDate]" value="<?php echo esc_attr($rem['nextDueDate']); ?>" style="width:100%;" /></td>
                                        <td>
                                            <select name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][periodicity]" style="width:100%;">
                                                <?php foreach ($period_options as $pk => $pl) : ?>
                                                    <option value="<?php echo esc_attr($pk); ?>" <?php selected($rem['periodicity'], $pk); ?>><?php echo esc_html($pl); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td><input type="number" min="1" max="90" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][remindDaysBefore]" value="<?php echo esc_attr((string) $rem['remindDaysBefore']); ?>" style="width:100%;" /></td>
                                        <td><input type="text" name="mp_reminders[<?php echo esc_attr((string) $ridx); ?>][amount]" value="<?php echo esc_attr($rem['amount']); ?>" placeholder="$15 USD" style="width:100%;" /></td>
                                        <td><?php echo $rem_badge; ?></td>
                                        <td style="white-space:nowrap;">
                                            <?php if (!empty($rem['active'])) : ?>
                                                <button type="submit" name="mp_site_config_mark_reminder_paid" value="<?php echo esc_attr($rem['id']); ?>" class="button button-small" title="Marcar pagado y avanzar fecha">+1</button>
                                            <?php endif; ?>
                                            <button type="button" class="button-link-delete mp-cfg-rem-remove" style="margin-left:4px;border:0;background:none;cursor:pointer;">Quitar</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;">
                            <button type="button" class="button" id="mp-cfg-rem-add">+ Agregar servicio</button>
                            <button type="submit" name="mp_site_config_save_reminders" value="1" class="button button-primary">Guardar recordatorios</button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="mp-cfg-actions">
                <button type="submit" name="mp_site_config_save" class="button button-primary button-large">
                    Guardar configuración
                </button>
            </div>
        </form>

        <form method="post" action="" style="margin-top:-36px;text-align:right;" onsubmit="return confirm('¿Restaurar todos los colores, fuentes, isotipo y animaciones a los valores por defecto?');">
            <?php wp_nonce_field('mp_site_config_reset_action', 'mp_site_config_reset_nonce'); ?>
            <button type="submit" name="mp_site_config_reset" class="button button-secondary">
                Restaurar valores por defecto
            </button>
        </form>
    </div>

    <script>
    (function () {
        // Tab switcher (supports ?tab=... deep links from WP Admin health notices)
        var tabBtns = document.querySelectorAll('.mp-cfg-tab-btn');
        var panels = document.querySelectorAll('.mp-cfg-panel');
        function activateTab(target) {
            var matched = false;
            tabBtns.forEach(function (b) {
                var active = b.getAttribute('data-tab') === target;
                if (active) matched = true;
                b.classList.toggle('is-active', active);
            });
            if (!matched) return;
            panels.forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-panel') === target); });
        }
        tabBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activateTab(btn.getAttribute('data-tab'));
            });
        });
        var initialTab = new URLSearchParams(window.location.search).get('tab');
        if (initialTab) {
            activateTab(initialTab);
        }

        // Color picker <-> text input sync (preserves rgba strings when typing manually)
        function toHex(str) {
            str = (str || '').trim();
            if (/^#[0-9a-fA-F]{6}$/.test(str)) return str.toLowerCase();
            var s = str.match(/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/);
            if (s) return ('#' + s[1] + s[1] + s[2] + s[2] + s[3] + s[3]).toLowerCase();
            var r = str.match(/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
            if (r) {
                var h = function (n) { return Math.max(0, Math.min(255, parseInt(n, 10))).toString(16).padStart(2, '0'); };
                return '#' + h(r[1]) + h(r[2]) + h(r[3]);
            }
            return null;
        }

        function syncModifiedState(input) {
            if (!input || !input.id) return;
            var btn = document.querySelector('.mp-cfg-reset-btn[data-target="' + input.id + '"]');
            if (!btn) return;
            var defVal = (btn.getAttribute('data-default') || '').trim().toLowerCase();
            var curVal = (input.value || '').trim().toLowerCase();
            btn.classList.toggle('is-modified', curVal !== defVal);
        }

        document.querySelectorAll('.mp-cfg-color-picker').forEach(function (picker) {
            var input = document.getElementById(picker.getAttribute('data-target'));
            if (!input) return;
            picker.addEventListener('input', function () {
                input.value = picker.value;
                syncModifiedState(input);
            });
            input.addEventListener('input', function () {
                var hex = toHex(input.value);
                if (hex) picker.value = hex;
                syncModifiedState(input);
            });
        });

        document.querySelectorAll('.mp-cfg-color-text').forEach(function (input) {
            input.addEventListener('input', function () {
                syncModifiedState(input);
            });
            syncModifiedState(input);
        });

        document.querySelectorAll('.mp-cfg-reset-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-target');
                var defVal = btn.getAttribute('data-default') || '';
                var input = document.getElementById(targetId);
                if (!input) return;
                input.value = defVal;
                var picker = document.querySelector('.mp-cfg-color-picker[data-target="' + targetId + '"]');
                if (picker) {
                    var hex = toHex(defVal);
                    if (hex) picker.value = hex;
                }
                syncModifiedState(input);
            });
        });

        // Enforce 1..3 enabled fonts
        var fontChecks = document.querySelectorAll('.mp-cfg-font-check');
        var fontHint = document.getElementById('mp-cfg-font-hint');
        fontChecks.forEach(function (cb) {
            cb.addEventListener('change', function () {
                var checked = Array.prototype.filter.call(fontChecks, function (el) { return el.checked; });
                if (checked.length === 0) {
                    cb.checked = true;
                    fontHint.textContent = 'Debes mantener al menos 1 tipografía activa.';
                    fontHint.style.display = 'block';
                } else if (checked.length > 3) {
                    cb.checked = false;
                    fontHint.textContent = 'Máximo 3 tipografías activas simultáneamente.';
                    fontHint.style.display = 'block';
                } else {
                    fontHint.style.display = 'none';
                }
            });
        });

        // Media library picker for Isotipo SVG
        var pickBtn = document.getElementById('mp-cfg-iso-pick');
        var clearBtn = document.getElementById('mp-cfg-iso-clear');
        var isoIdInput = document.getElementById('mp-cfg-iso-id');
        var isoUrlInput = document.getElementById('mp-cfg-iso-url');
        var isoPreview = document.getElementById('mp-cfg-iso-preview');
        var mediaFrame = null;

        function setPreview(url) {
            if (!isoPreview) return;
            if (url) {
                isoPreview.innerHTML = '<img src="' + url.replace(/"/g, '&quot;') + '" alt="Isotipo" />';
            } else {
                isoPreview.innerHTML = '<span style="color:#9ca3af;font-size:11px;">Local</span>';
            }
        }

        if (pickBtn && window.wp && wp.media) {
            pickBtn.addEventListener('click', function (e) {
                e.preventDefault();
                if (!mediaFrame) {
                    mediaFrame = wp.media({
                        title: 'Seleccionar isotipo (SVG)',
                        button: { text: 'Usar este isotipo' },
                        library: { type: 'image' },
                        multiple: false
                    });
                    mediaFrame.on('select', function () {
                        var attachment = mediaFrame.state().get('selection').first().toJSON();
                        isoIdInput.value = attachment.id || 0;
                        isoUrlInput.value = attachment.url || '';
                        setPreview(attachment.url || '');
                    });
                }
                mediaFrame.open();
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                isoIdInput.value = '0';
                isoUrlInput.value = '';
                setPreview('');
            });
        }

        // Filter providers list in Emergency tab
        var provFilter = document.getElementById('mp-cfg-provider-filter');
        var provRows = document.querySelectorAll('.mp-cfg-provider-row');
        if (provFilter && provRows.length) {
            provFilter.addEventListener('input', function () {
                var q = (provFilter.value || '').trim().toLowerCase();
                provRows.forEach(function (row) {
                    var hay = row.getAttribute('data-search') || '';
                    row.style.display = !q || hay.indexOf(q) !== -1 ? 'flex' : 'none';
                });
            });
        }

        document.querySelectorAll('.mp-cfg-hide-check').forEach(function (cb) {
            cb.addEventListener('change', function () {
                var row = cb.closest('.mp-cfg-provider-row');
                if (row) row.classList.toggle('is-hidden', cb.checked);
            });
        });

        // Categories repeater (admin-only)
        var catBody = document.getElementById('mp-cfg-categories-body');
        var catAddBtn = document.getElementById('mp-cfg-cat-add');
        var nextCatIdx = catBody ? catBody.querySelectorAll('.mp-cfg-cat-row').length : 0;

        if (catBody && catAddBtn) {
            catAddBtn.addEventListener('click', function () {
                var idx = nextCatIdx++;
                var tr = document.createElement('tr');
                tr.className = 'mp-cfg-cat-row';
                tr.innerHTML =
                    '<td><input type="text" name="mp_cfg[categories][' + idx + '][label]" placeholder="Ej: VIP" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_cfg[categories][' + idx + '][slug]" placeholder="ej: vip (opcional)" style="width:100%;font-family:ui-monospace,SFMono-Regular,monospace;font-size:12px;" /></td>' +
                    '<td style="text-align:right;"><button type="button" class="button-link-delete mp-cfg-cat-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                catBody.appendChild(tr);
            });

            catBody.addEventListener('click', function (e) {
                if (e.target && e.target.classList.contains('mp-cfg-cat-remove')) {
                    var row = e.target.closest('.mp-cfg-cat-row');
                    if (row && catBody.querySelectorAll('.mp-cfg-cat-row').length > 1) {
                        row.remove();
                    }
                }
            });
        }

        // Dynamic payment reminders repeater
        var remBody = document.getElementById('mp-cfg-reminders-body');
        var remAddBtn = document.getElementById('mp-cfg-rem-add');
        if (remBody && remAddBtn) {
            var remIndex = remBody.querySelectorAll('.mp-cfg-rem-row').length;
            remAddBtn.addEventListener('click', function () {
                var idx = remIndex++;
                var tr = document.createElement('tr');
                tr.className = 'mp-cfg-rem-row';
                tr.innerHTML =
                    '<td><input type="hidden" name="mp_reminders[' + idx + '][id]" value="" /><input type="hidden" name="mp_reminders[' + idx + '][active]" value="1" /><input type="text" name="mp_reminders[' + idx + '][name]" placeholder="Ej: Hosting / Dominio" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_reminders[' + idx + '][provider]" placeholder="Ej: Namecheap" style="width:100%;" /></td>' +
                    '<td><input type="date" name="mp_reminders[' + idx + '][nextDueDate]" style="width:100%;" /></td>' +
                    '<td><select name="mp_reminders[' + idx + '][periodicity]" style="width:100%;"><option value="monthly">Mensual</option><option value="quarterly">Trimestral</option><option value="semiannual">Semestral</option><option value="annual">Anual</option><option value="once">Único</option></select></td>' +
                    '<td><input type="number" min="1" max="90" name="mp_reminders[' + idx + '][remindDaysBefore]" value="7" style="width:100%;" /></td>' +
                    '<td><input type="text" name="mp_reminders[' + idx + '][amount]" placeholder="$15 USD" style="width:100%;" /></td>' +
                    '<td><span style="font-size:11px;color:#646970;">Nuevo</span></td>' +
                    '<td><button type="button" class="button-link-delete mp-cfg-rem-remove" style="border:0;background:none;cursor:pointer;">Quitar</button></td>';
                remBody.appendChild(tr);
            });

            remBody.addEventListener('click', function (e) {
                if (e.target && e.target.classList.contains('mp-cfg-rem-remove')) {
                    var row = e.target.closest('.mp-cfg-rem-row');
                    if (row) row.remove();
                }
            });
        }
    })();
    </script>
    <?php
}
