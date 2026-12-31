<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Declarative spec of custom headless plugins to monitor in WP Admin.
 *
 * @param string $api_namespace Active REST API namespace (e.g. 'mp/v1').
 * @return array<int, array<string, mixed>>
 */
function mp_site_health_get_own_plugins_spec($api_namespace) {
    $ns = trim((string) $api_namespace, '/');
    if ($ns === '') {
        $ns = 'mp/v1';
    }

    return array(
        array(
            'file'      => 'tc-site-config/site-config.php',
            'label'     => 'Site Config',
            'routes'    => array('/' . $ns . '/site-config'),
            'constants' => array(),
        ),
        array(
            'file'      => 'tc-aws-media-manager/aws-media-manager.php',
            'label'     => 'AWS Media Manager',
            'routes'    => array(),
            'constants' => array(
                'MP_CLOUDFRONT_DOMAIN' => 'warning',
            ),
        ),
        array(
            'file'      => 'tc-providers-data/providers-data.php',
            'label'     => 'Providers Data',
            'routes'    => array('/' . $ns . '/providers'),
            'constants' => array(),
        ),
        array(
            'file'      => 'tc-comments/comments.php',
            'label'     => 'Provider Comments',
            'routes'    => array('/' . $ns . '/providers/(?P<identifier>[a-zA-Z0-9_-]+)/comments'),
            'constants' => array(),
        ),
        array(
            'file'      => 'tc-moods-banners/moods-banners.php',
            'label'     => 'Moods & Hero Banners',
            'routes'    => array('/' . $ns . '/moods', '/' . $ns . '/hero-banners'),
            'constants' => array(),
        ),
        array(
            'file'      => 'tc-commerce/commerce.php',
            'label'     => 'Commerce & Checkout',
            'routes'    => array('/' . $ns . '/checkout/create-order', '/' . $ns . '/service-confirm'),
            'constants' => array(
                'MP_COMMERCE_SECRET' => 'error',
                'MP_FRONTEND_URL'    => 'error',
            ),
        ),
    );
}

/**
 * Generates a full health report for custom plugins, services, and environment.
 *
 * @return array<string, mixed>
 */
function mp_site_health_get_report() {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    if (!function_exists('is_plugin_active') || !function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $base_config   = mp_site_get_config();
    $api_namespace = isset($base_config['api_namespace']) ? (string) $base_config['api_namespace'] : 'mp/v1';
    $all_plugins   = get_plugins();
    $rest_routes   = function_exists('rest_get_server') ? rest_get_server()->get_routes() : array();

    $own_rows    = array();
    $svc_rows    = array();
    $issues_list = array();
    $counts      = array(
        'error'   => 0,
        'warning' => 0,
        'ok'      => 0,
        'issues'  => 0,
    );

    $register_status = function ($status, $label, $detail) use (&$counts, &$issues_list) {
        if ($status === 'error') {
            $counts['error']++;
            $counts['issues']++;
            $issues_list[] = array('status' => 'error', 'label' => $label, 'detail' => $detail);
        } elseif ($status === 'warning') {
            $counts['warning']++;
            $counts['issues']++;
            $issues_list[] = array('status' => 'warning', 'label' => $label, 'detail' => $detail);
        } else {
            $counts['ok']++;
        }
    };

    // 1. Custom plugins health checks.
    $commerce_active = false;
    foreach (mp_site_health_get_own_plugins_spec($api_namespace) as $spec) {
        $file      = $spec['file'];
        $label     = $spec['label'];
        $installed = isset($all_plugins[$file]);
        $active    = $installed && is_plugin_active($file);
        $version   = ($installed && !empty($all_plugins[$file]['Version']))
            ? (string) $all_plugins[$file]['Version']
            : '—';

        if ($file === 'tc-commerce/commerce.php' && $active) {
            $commerce_active = true;
        }

        $expected_routes = isset($spec['routes']) ? $spec['routes'] : array();
        $routes_label    = empty($expected_routes) ? 'Sin REST' : count($expected_routes) . ' ruta(s)';
        $status          = 'ok';
        $detail          = 'Operativo.';

        if (!$installed) {
            $status = 'error';
            $detail = 'Directorio/archivo del plugin no encontrado en wp-content/plugins.';
        } elseif (!$active) {
            $status = 'warning';
            $detail = 'Plugin instalado pero inactivo.';
        } else {
            $missing_routes = array();
            foreach ($expected_routes as $route_key) {
                if (!isset($rest_routes[$route_key])) {
                    $missing_routes[] = $route_key;
                }
            }

            $missing_errors   = array();
            $missing_warnings = array();
            foreach ($spec['constants'] as $const_name => $severity) {
                $is_set = defined($const_name) && trim((string) constant($const_name)) !== '';
                if (!$is_set) {
                    if ($severity === 'error') {
                        $missing_errors[] = $const_name;
                    } else {
                        $missing_warnings[] = $const_name;
                    }
                }
            }

            if (!empty($missing_routes)) {
                $status = 'error';
                $detail = 'Falta(n) ruta(s) REST: ' . implode(', ', $missing_routes) . '.';
            } elseif (!empty($missing_errors)) {
                $status = 'error';
                $detail = 'Falta(n) constante(s) en wp-config.php: ' . implode(', ', $missing_errors) . '.';
            } elseif (!empty($missing_warnings)) {
                $status = 'warning';
                $detail = 'Falta(n) constante(s) recomendada(s): ' . implode(', ', $missing_warnings) . '.';
            } elseif (!empty($expected_routes)) {
                $routes_label = count($expected_routes) . '/' . count($expected_routes) . ' OK';
            }
        }

        $own_rows[] = array(
            'label'   => $label,
            'file'    => $file,
            'version' => $version,
            'status'  => $status,
            'routes'  => $routes_label,
            'detail'  => $detail,
        );
        $register_status($status, $label, $detail);
    }

    // 2. Outgoing SMTP / Mail status.
    $smtp_cfg     = function_exists('mp_site_get_smtp_config')
        ? mp_site_get_smtp_config()
        : array('enabled' => false, 'host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '', 'from' => '');
    $mail_failure = function_exists('mp_site_get_last_mail_failure') ? mp_site_get_last_mail_failure() : null;

    if ($mail_failure !== null) {
        $when = !empty($mail_failure['at']) ? wp_date('d/m/Y H:i', strtotime($mail_failure['at'])) : 'reciente';
        $mail_status = 'error';
        $mail_detail = sprintf('Último fallo (%s): %s', $when, $mail_failure['message']);
    } elseif (!$smtp_cfg['enabled']) {
        $mail_status = 'warning';
        $mail_detail = 'MP_SMTP_HOST no está definido en wp-config.php (usando PHP mail()).';
    } elseif ($smtp_cfg['user'] === '' || $smtp_cfg['pass'] === '') {
        $mail_status = 'warning';
        $mail_detail = 'Falta MP_SMTP_USER o MP_SMTP_PASS en wp-config.php.';
    } else {
        $mail_status = 'ok';
        $mail_detail = sprintf(
            '%s:%d (%s) · Remitente: %s',
            $smtp_cfg['host'],
            $smtp_cfg['port'],
            $smtp_cfg['secure'] !== '' ? $smtp_cfg['secure'] : 'sin cifrado',
            $smtp_cfg['from'] !== '' ? $smtp_cfg['from'] : 'default'
        );
    }
    $svc_rows[] = array(
        'label'  => 'Correo saliente (SMTP)',
        'status' => $mail_status,
        'detail' => $mail_detail,
    );
    $register_status($mail_status, 'Correo saliente (SMTP)', $mail_detail);

    // 3. WooCommerce & Checkout configuration.
    if (!class_exists('WooCommerce')) {
        $woo_status = 'error';
        $woo_detail = 'WooCommerce no está activo.';
    } else {
        $woo_notes = array();
        $currency  = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';
        if ($currency !== 'CLP') {
            $woo_notes[] = sprintf('moneda actual %s (recomendado CLP)', $currency !== '' ? $currency : 'desconocida');
        }
        if (get_option('woocommerce_calc_taxes') === 'yes') {
            $woo_notes[] = 'impuestos activos (podría sumar 19% sobre las tarifas)';
        }
        if ($commerce_active) {
            $uploads_dir  = WP_CONTENT_DIR . '/uploads';
            $evidence_dir = $uploads_dir . '/mp-private-evidence';
            if (is_dir($evidence_dir) && !file_exists($evidence_dir . '/.htaccess')) {
                $woo_notes[] = 'carpeta mp-private-evidence/ sin archivo .htaccess';
            } elseif (!is_dir($evidence_dir) && is_dir($uploads_dir) && !is_writable($uploads_dir)) {
                $woo_notes[] = 'wp-content/uploads no tiene permisos de escritura para crear mp-private-evidence/';
            }
        }

        if (!empty($woo_notes)) {
            $woo_status = 'warning';
            $woo_detail = ucfirst(implode('; ', $woo_notes)) . '.';
        } else {
            $woo_status = 'ok';
            $woo_detail = 'Moneda CLP, impuestos desactivados y almacenamiento privado listo.';
        }
    }
    $svc_rows[] = array(
        'label'  => 'WooCommerce y Checkout',
        'status' => $woo_status,
        'detail' => $woo_detail,
    );
    $register_status($woo_status, 'WooCommerce y Checkout', $woo_detail);

    // 4. Required third-party plugins.
    $required_plugins = function_exists('mp_site_required_plugins') ? mp_site_required_plugins() : array();
    foreach ($required_plugins as $plugin_file => $plugin_label) {
        $is_active = is_plugin_active($plugin_file);
        $p_status  = $is_active ? 'ok' : 'error';
        $p_detail  = $is_active ? 'Activo.' : 'Plugin requerido inactivo.';
        $svc_rows[] = array(
            'label'  => 'Dependencia: ' . $plugin_label,
            'status' => $p_status,
            'detail' => $p_detail,
        );
        $register_status($p_status, $plugin_label, $p_detail);
    }

    // 5. Push Alert Channels (Telegram / WhatsApp CallMeBot).
    $alert_cfg = function_exists('mp_site_get_alert_channels_config')
        ? mp_site_get_alert_channels_config()
        : array('any_enabled' => false, 'telegram' => array('enabled' => false), 'whatsapp' => array('enabled' => false));
    $active_channels = array();
    if (!empty($alert_cfg['telegram']['enabled'])) {
        $active_channels[] = 'Telegram';
    }
    if (!empty($alert_cfg['whatsapp']['enabled'])) {
        $active_channels[] = 'WhatsApp (CallMeBot)';
    }
    if (!empty($active_channels)) {
        $alert_status = 'ok';
        $alert_detail = 'Canal(es) activo(s): ' . implode(', ', $active_channels) . '.';
    } else {
        $alert_status = 'warning';
        $alert_detail = 'Sin canales configurados en wp-config.php (MP_ALERT_TELEGRAM_* o MP_ALERT_WHATSAPP_*).';
    }
    $svc_rows[] = array(
        'label'  => 'Alertas al celular (Push)',
        'status' => $alert_status,
        'detail' => $alert_detail,
    );
    $register_status($alert_status, 'Alertas al celular (Push)', $alert_detail);

    // 6. Service Payment Renewal Reminders.
    $reminders = function_exists('mp_site_evaluate_payment_reminders') ? mp_site_evaluate_payment_reminders() : array();
    $overdue   = array();
    $due_soon  = array();
    $active_rc = 0;
    foreach ($reminders as $rem) {
        if (empty($rem['active'])) {
            continue;
        }
        $active_rc++;
        if ($rem['state'] === 'overdue') {
            $overdue[] = $rem['name'];
        } elseif ($rem['state'] === 'due_soon') {
            $due_soon[] = $rem['name'];
        }
    }
    if (!empty($overdue)) {
        $rem_status = 'error';
        $rem_detail = 'Pago vencido: ' . implode(', ', $overdue) . '.';
    } elseif (!empty($due_soon)) {
        $rem_status = 'warning';
        $rem_detail = 'Próximo a vencer: ' . implode(', ', $due_soon) . '.';
    } else {
        $rem_status = 'ok';
        $rem_detail = $active_rc > 0
            ? sprintf('%d servicio(s) al día.', $active_rc)
            : 'Sin recordatorios configurados.';
    }
    $svc_rows[] = array(
        'label'  => 'Pagos y Renovaciones',
        'status' => $rem_status,
        'detail' => $rem_detail,
    );
    $register_status($rem_status, 'Pagos y Renovaciones', $rem_detail);

    // 7. CloudFront Signed Cookies / Protected Streaming.
    $cf_key_id   = defined('MP_CF_KEY_PAIR_ID') ? trim((string) MP_CF_KEY_PAIR_ID) : '';
    $cf_key_path = defined('MP_CF_PRIVATE_KEY_PATH') ? trim((string) MP_CF_PRIVATE_KEY_PATH) : '';
    if ($cf_key_id !== '' && $cf_key_path !== '' && is_readable($cf_key_path)) {
        $cf_status = 'ok';
        $cf_detail = sprintf('Key Pair ID %s y llave privada .pem legible.', $cf_key_id);
    } else {
        $cf_status = 'warning';
        $cf_detail = 'Configura MP_CF_KEY_PAIR_ID y MP_CF_PRIVATE_KEY_PATH (legible) en wp-config.php para firmar cookies HLS.';
    }
    $svc_rows[] = array(
        'label'  => 'Streaming Protegido (CloudFront)',
        'status' => $cf_status,
        'detail' => $cf_detail,
    );
    $register_status($cf_status, 'Streaming Protegido (CloudFront)', $cf_detail);

    // 8. Runtime environment.
    $php_ok     = version_compare(PHP_VERSION, '8.1.0', '>=');
    $env_status = $php_ok ? 'ok' : 'warning';
    $env_detail = $php_ok
        ? 'Versión de PHP compatible.'
        : sprintf('PHP %s detectado (se recomienda 8.1 o superior).', PHP_VERSION);
    $svc_rows[] = array(
        'label'  => 'Entorno PHP / WordPress',
        'status' => $env_status,
        'detail' => $env_detail,
    );
    $register_status($env_status, 'Entorno PHP / WordPress', $env_detail);

    $woo_version = defined('WC_VERSION') ? (string) WC_VERSION : 'No activo';

    $cached = array(
        'counts'      => $counts,
        'ownPlugins'  => $own_rows,
        'services'    => $svc_rows,
        'issues'      => $issues_list,
        'mailFailure' => $mail_failure,
        'environment' => array(
            'php'         => PHP_VERSION,
            'wordpress'   => (string) get_bloginfo('version'),
            'woocommerce' => $woo_version,
        ),
    );

    return $cached;
}

/**
 * Renders a concise WP Admin banner whenever any health error or warning exists.
 */
function mp_site_health_render_admin_notice() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $page = isset($_GET['page']) ? sanitize_key((string) $_GET['page']) : '';
    $tab  = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : '';
    if ($page === 'mp-site-config' && $tab === 'health') {
        return;
    }

    $report = mp_site_health_get_report();
    if (empty($report['counts']['issues'])) {
        return;
    }

    $notice_class = $report['counts']['error'] > 0 ? 'notice-error' : 'notice-warning';
    $health_url   = admin_url('admin.php?page=mp-site-config&tab=health');
    $shown        = array_slice($report['issues'], 0, 5);
    $remaining    = max(0, count($report['issues']) - count($shown));

    echo '<div class="notice ' . esc_attr($notice_class) . '">';
    echo '<p><strong>Salud del Sistema:</strong> ';
    echo esc_html(sprintf(
        '%d error(es) y %d advertencia(s) detectada(s).',
        (int) $report['counts']['error'],
        (int) $report['counts']['warning']
    ));
    echo ' <a href="' . esc_url($health_url) . '"><strong>Ver Salud del Sistema &rarr;</strong></a></p>';

    echo '<ul style="list-style:disc;margin:0 0 8px 18px;">';
    foreach ($shown as $item) {
        echo '<li><strong>' . esc_html($item['label']) . ':</strong> ' . esc_html($item['detail']) . '</li>';
    }
    if ($remaining > 0) {
        echo '<li><em>…y ' . esc_html((string) $remaining) . ' más.</em></li>';
    }
    echo '</ul></div>';
}
add_action('admin_notices', 'mp_site_health_render_admin_notice');
