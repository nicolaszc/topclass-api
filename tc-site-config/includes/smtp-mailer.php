<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MP_SITE_MAIL_FAILURE_OPTION')) {
    define('MP_SITE_MAIL_FAILURE_OPTION', 'mp_site_last_mail_failure');
}

/**
 * Returns SMTP configuration sourced exclusively from wp-config.php constants.
 * No credentials are ever stored in the database.
 */
function mp_site_get_smtp_config() {
    $host   = defined('MP_SMTP_HOST') ? trim((string) MP_SMTP_HOST) : '';
    $port   = defined('MP_SMTP_PORT') ? absint(MP_SMTP_PORT) : 465;
    if ($port < 1) {
        $port = 465;
    }

    if (defined('MP_SMTP_SECURE')) {
        $secure = strtolower(trim((string) MP_SMTP_SECURE));
    } elseif ($port === 465) {
        $secure = 'ssl';
    } elseif ($port === 587) {
        $secure = 'tls';
    } else {
        $secure = '';
    }

    if (!in_array($secure, array('ssl', 'tls', ''), true)) {
        $secure = '';
    }

    $user = defined('MP_SMTP_USER') ? trim((string) MP_SMTP_USER) : '';
    $pass = defined('MP_SMTP_PASS') ? (string) MP_SMTP_PASS : '';
    $from = defined('MP_SMTP_FROM') ? sanitize_email((string) MP_SMTP_FROM) : '';

    if ($from === '' && $user !== '' && is_email($user)) {
        $from = $user;
    }

    $from_name = defined('MP_SMTP_FROM_NAME')
        ? trim((string) MP_SMTP_FROM_NAME)
        : (string) get_bloginfo('name');

    return array(
        'enabled'   => ($host !== ''),
        'host'      => $host,
        'port'      => $port,
        'secure'    => $secure,
        'user'      => $user,
        'pass'      => $pass,
        'from'      => $from,
        'from_name' => $from_name !== '' ? $from_name : 'TopClassClub',
    );
}

/**
 * Configures WordPress's bundled PHPMailer instance for SMTP delivery.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
 */
function mp_site_configure_phpmailer($phpmailer) {
    $cfg = mp_site_get_smtp_config();
    if (!$cfg['enabled']) {
        return;
    }

    $phpmailer->isSMTP();
    $phpmailer->Host        = $cfg['host'];
    $phpmailer->Port        = (int) $cfg['port'];
    $phpmailer->SMTPAuth    = ($cfg['user'] !== '' || $cfg['pass'] !== '');
    $phpmailer->Username    = $cfg['user'];
    $phpmailer->Password    = $cfg['pass'];
    $phpmailer->SMTPSecure  = $cfg['secure'];
    $phpmailer->SMTPAutoTLS = ($cfg['secure'] !== '');
    $phpmailer->CharSet     = 'UTF-8';
    $phpmailer->Timeout     = 15;

    if ($cfg['from'] !== '' && is_email($cfg['from'])) {
        try {
            $phpmailer->setFrom($cfg['from'], $cfg['from_name'], false);
        } catch (Exception $e) {
            // Leave existing From untouched if PHPMailer rejects it.
        }
    }
}
add_action('phpmailer_init', 'mp_site_configure_phpmailer', 20);

/**
 * Aligns WordPress / WooCommerce default From email when SMTP is enabled.
 */
function mp_site_filter_mail_from($original) {
    $cfg = mp_site_get_smtp_config();
    if ($cfg['enabled'] && $cfg['from'] !== '' && is_email($cfg['from'])) {
        return $cfg['from'];
    }
    return $original;
}
add_filter('wp_mail_from', 'mp_site_filter_mail_from', 20);

/**
 * Aligns WordPress / WooCommerce default From name when SMTP is enabled.
 */
function mp_site_filter_mail_from_name($original) {
    $cfg = mp_site_get_smtp_config();
    if ($cfg['enabled'] && $cfg['from_name'] !== '') {
        return $cfg['from_name'];
    }
    return $original;
}
add_filter('wp_mail_from_name', 'mp_site_filter_mail_from_name', 20);

/**
 * Returns the most recent persisted wp_mail failure, or null when healthy.
 *
 * @return array{at: string, message: string}|null
 */
function mp_site_get_last_mail_failure() {
    $stored = get_option(MP_SITE_MAIL_FAILURE_OPTION, null);
    if (!is_array($stored) || empty($stored['message'])) {
        return null;
    }

    return array(
        'at'      => isset($stored['at']) ? (string) $stored['at'] : '',
        'message' => (string) $stored['message'],
    );
}

/**
 * Clears the persisted wp_mail failure flag.
 */
function mp_site_clear_mail_failure() {
    delete_option(MP_SITE_MAIL_FAILURE_OPTION);
}
add_action('wp_mail_succeeded', 'mp_site_clear_mail_failure');

/**
 * Captures the most recent wp_mail failure message for admin test diagnostics
 * and persists it so the global health monitor surfaces delivery outages.
 *
 * @param WP_Error $wp_error Error reported by wp_mail.
 */
function mp_site_capture_mail_error($wp_error) {
    if ($wp_error instanceof WP_Error) {
        $message                            = (string) $wp_error->get_error_message();
        $GLOBALS['mp_site_last_mail_error'] = $message;
        update_option(
            MP_SITE_MAIL_FAILURE_OPTION,
            array(
                'at'      => gmdate('c'),
                'message' => $message,
            ),
            false
        );
    }
}
add_action('wp_mail_failed', 'mp_site_capture_mail_error');

/**
 * Sends a diagnostic HTML test email via wp_mail().
 *
 * @param string $to_email Recipient email address.
 * @return array{ok: bool, error: string}
 */
function mp_site_send_test_email($to_email) {
    $clean_to = sanitize_email((string) $to_email);
    if ($clean_to === '' || !is_email($clean_to)) {
        return array(
            'ok'    => false,
            'error' => 'Ingresa un correo de destino válido.',
        );
    }

    $cfg                                = mp_site_get_smtp_config();
    $GLOBALS['mp_site_last_mail_error'] = '';

    $site_name = (string) get_bloginfo('name');
    $subject   = sprintf('[Prueba SMTP] %s', $site_name !== '' ? $site_name : 'TopClassClub');
    $mode_text = $cfg['enabled']
        ? sprintf('SMTP (%s:%d / %s)', $cfg['host'], $cfg['port'], $cfg['secure'] !== '' ? $cfg['secure'] : 'sin cifrado')
        : 'PHP mail() por defecto (sin MP_SMTP_HOST configurado)';

    $html = sprintf(
        '<div style="font-family:sans-serif;max-width:520px;margin:0 auto;padding:24px;color:#111;">' .
        '<h2 style="margin-top:0;">Prueba de correo exitosa</h2>' .
        '<p>Este es un mensaje de prueba enviado desde <strong>%s</strong>.</p>' .
        '<p style="font-size:13px;color:#444;">Transporte: <code>%s</code><br/>Remitente: <code>%s</code><br/>Fecha: %s</p>' .
        '</div>',
        esc_html($site_name !== '' ? $site_name : 'WordPress'),
        esc_html($mode_text),
        esc_html($cfg['from'] !== '' ? $cfg['from'] : 'default'),
        esc_html(wp_date('d/m/Y H:i:s'))
    );

    $sent = wp_mail($clean_to, $subject, $html, array('Content-Type: text/html; charset=UTF-8'));

    if (!$sent) {
        $error = isset($GLOBALS['mp_site_last_mail_error']) ? trim((string) $GLOBALS['mp_site_last_mail_error']) : '';
        return array(
            'ok'    => false,
            'error' => $error !== '' ? $error : 'wp_mail() devolvió false sin detalle.',
        );
    }

    mp_site_clear_mail_failure();

    return array(
        'ok'    => true,
        'error' => '',
    );
}
