<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('MP_SITE_REMINDERS_OPTION')) {
    define('MP_SITE_REMINDERS_OPTION', 'mp_site_payment_reminders');
}

if (!defined('MP_SITE_ALERT_COOLDOWNS_OPTION')) {
    define('MP_SITE_ALERT_COOLDOWNS_OPTION', 'mp_site_alert_cooldowns');
}

if (!defined('MP_SITE_REMINDERS_CRON_HOOK')) {
    define('MP_SITE_REMINDERS_CRON_HOOK', 'mp_site_daily_payment_reminders');
}

/**
 * Returns Telegram & WhatsApp (CallMeBot) alert channel config strictly from wp-config.php.
 * No tokens or API keys are ever stored in the database.
 */
function mp_site_get_alert_channels_config() {
    $tg_token = defined('MP_ALERT_TELEGRAM_BOT_TOKEN') ? trim((string) MP_ALERT_TELEGRAM_BOT_TOKEN) : '';
    $tg_chat  = defined('MP_ALERT_TELEGRAM_CHAT_ID') ? trim((string) MP_ALERT_TELEGRAM_CHAT_ID) : '';

    $wa_phone = defined('MP_ALERT_WHATSAPP_PHONE') ? preg_replace('/[^0-9+]/', '', (string) MP_ALERT_WHATSAPP_PHONE) : '';
    $wa_key   = defined('MP_ALERT_WHATSAPP_APIKEY') ? trim((string) MP_ALERT_WHATSAPP_APIKEY) : '';

    $tg_enabled = ($tg_token !== '' && $tg_chat !== '');
    $wa_enabled = ($wa_phone !== '' && $wa_key !== '');

    return array(
        'any_enabled' => ($tg_enabled || $wa_enabled),
        'telegram'    => array(
            'enabled' => $tg_enabled,
            'token'   => $tg_token,
            'chat_id' => $tg_chat,
        ),
        'whatsapp'    => array(
            'enabled' => $wa_enabled,
            'phone'   => $wa_phone,
            'apikey'  => $wa_key,
        ),
    );
}

/**
 * Sends a push alert to all configured admin channels (Telegram and/or WhatsApp CallMeBot)
 * with per-event cooldown protection to prevent notification spam.
 *
 * @param string $event_key        Unique event identifier for throttling.
 * @param string $title            Short alert title.
 * @param string $message          Alert body text.
 * @param int    $cooldown_seconds Minimum seconds between identical alerts (0 = no cooldown).
 * @return array{ok: bool, sent: string[], errors: string[], throttled: bool}
 */
function mp_site_send_admin_alert($event_key, $title, $message, $cooldown_seconds = 21600) {
    $channels = mp_site_get_alert_channels_config();
    if (!$channels['any_enabled']) {
        return array(
            'ok'        => false,
            'sent'      => array(),
            'errors'    => array('No hay canales configurados en wp-config.php (Telegram o WhatsApp CallMeBot).'),
            'throttled' => false,
        );
    }

    $event_key        = sanitize_key((string) $event_key);
    $cooldown_seconds = max(0, (int) $cooldown_seconds);
    $cooldowns        = get_option(MP_SITE_ALERT_COOLDOWNS_OPTION, array());
    if (!is_array($cooldowns)) {
        $cooldowns = array();
    }

    $now = time();
    if ($cooldown_seconds > 0 && $event_key !== '' && isset($cooldowns[$event_key])) {
        if (($now - (int) $cooldowns[$event_key]) < $cooldown_seconds) {
            return array(
                'ok'        => true,
                'sent'      => array(),
                'errors'    => array(),
                'throttled' => true,
            );
        }
    }

    $site_name = trim((string) get_bloginfo('name'));
    if ($site_name === '') {
        $site_name = 'TopClassClub';
    }
    $text = sprintf("[%s] %s\n\n%s", $site_name, trim((string) $title), trim((string) $message));

    $sent   = array();
    $errors = array();

    // 1. Telegram Bot API
    if ($channels['telegram']['enabled']) {
        $tg_url = sprintf('https://api.telegram.org/bot%s/sendMessage', $channels['telegram']['token']);
        $res    = wp_remote_post($tg_url, array(
            'timeout' => 10,
            'body'    => array(
                'chat_id'                  => $channels['telegram']['chat_id'],
                'text'                     => $text,
                'disable_web_page_preview' => 'true',
            ),
        ));
        if (is_wp_error($res)) {
            $errors[] = 'Telegram: ' . $res->get_error_message();
        } else {
            $code = (int) wp_remote_retrieve_response_code($res);
            if ($code >= 200 && $code < 300) {
                $sent[] = 'Telegram';
            } else {
                $errors[] = 'Telegram HTTP ' . $code;
            }
        }
    }

    // 2. WhatsApp via CallMeBot
    if ($channels['whatsapp']['enabled']) {
        $wa_url = add_query_arg(
            array(
                'phone'  => $channels['whatsapp']['phone'],
                'text'   => $text,
                'apikey' => $channels['whatsapp']['apikey'],
            ),
            'https://api.callmebot.com/whatsapp.php'
        );
        $res = wp_remote_get($wa_url, array('timeout' => 10));
        if (is_wp_error($res)) {
            $errors[] = 'WhatsApp: ' . $res->get_error_message();
        } else {
            $code = (int) wp_remote_retrieve_response_code($res);
            if ($code >= 200 && $code < 300) {
                $sent[] = 'WhatsApp';
            } else {
                $errors[] = 'WhatsApp HTTP ' . $code;
            }
        }
    }

    if (!empty($sent) && $cooldown_seconds > 0 && $event_key !== '') {
        $cooldowns[$event_key] = $now;
        update_option(MP_SITE_ALERT_COOLDOWNS_OPTION, $cooldowns, false);
    }

    return array(
        'ok'        => !empty($sent),
        'sent'      => $sent,
        'errors'    => $errors,
        'throttled' => false,
    );
}

/**
 * Fires a push alert (with 6h cooldown) whenever wp_mail fails.
 */
add_action('wp_mail_failed', function ($wp_error) {
    if (!$wp_error instanceof WP_Error) {
        return;
    }
    mp_site_send_admin_alert(
        'smtp_mail_failed',
        'Fallo de envío de correo (SMTP)',
        $wp_error->get_error_message(),
        21600
    );
}, 20);

/**
 * Fires an immediate push alert when either party files a service dispute.
 */
add_action('mp_commerce_service_disputed', function ($order, $role, $note, $has_evidence) {
    if (!$order instanceof WC_Order) {
        return;
    }
    $role_label = ($role === 'vendor') ? 'Modelo' : 'Cliente';
    $order_num  = (string) $order->get_order_number();
    $provider   = (string) $order->get_meta('_mp_service_provider_name', true);
    $snippet    = function_exists('mb_substr') ? mb_substr(trim((string) $note), 0, 280) : substr(trim((string) $note), 0, 280);

    $msg = sprintf(
        "Reportado por: %s\nModelo: %s\nEvidencia: %s\n\n%s\n\n%s",
        $role_label,
        $provider !== '' ? $provider : 'N/A',
        $has_evidence ? 'Sí (adjunto privado)' : 'No',
        $snippet,
        $order->get_edit_order_url()
    );

    mp_site_send_admin_alert(
        'dispute_' . $order->get_id() . '_' . $role,
        sprintf('Reclamo de %s – Orden #%s', $role_label, $order_num),
        $msg,
        0
    );
}, 10, 4);

/**
 * Allowed periodicity labels for payment renewal reminders.
 */
function mp_site_get_reminder_periodicity_options() {
    return array(
        'monthly'    => 'Mensual',
        'quarterly'  => 'Trimestral',
        'semiannual' => 'Semestral',
        'annual'     => 'Anual',
        'once'       => 'Único',
    );
}

/**
 * Returns sanitized payment renewal reminders from wp_options.
 *
 * @return array<int, array<string, mixed>>
 */
function mp_site_get_payment_reminders() {
    $raw = get_option(MP_SITE_REMINDERS_OPTION, array());
    if (!is_array($raw)) {
        return array();
    }
    return mp_site_sanitize_payment_reminders($raw);
}

/**
 * Sanitizes a list of payment renewal reminder rows.
 *
 * @param array<int, mixed> $raw_rows Raw form/option rows.
 * @return array<int, array<string, mixed>>
 */
function mp_site_sanitize_payment_reminders($raw_rows) {
    if (!is_array($raw_rows)) {
        return array();
    }

    $allowed_periods = array_keys(mp_site_get_reminder_periodicity_options());
    $clean           = array();

    foreach ($raw_rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $name = isset($row['name']) ? sanitize_text_field((string) wp_unslash($row['name'])) : '';
        if ($name === '') {
            continue;
        }

        $provider = isset($row['provider']) ? sanitize_text_field((string) wp_unslash($row['provider'])) : '';
        $date_raw = isset($row['nextDueDate']) ? trim((string) wp_unslash($row['nextDueDate'])) : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_raw)) {
            $date_raw = wp_date('Y-m-d');
        }

        $periodicity = isset($row['periodicity']) ? sanitize_key((string) wp_unslash($row['periodicity'])) : 'monthly';
        if (!in_array($periodicity, $allowed_periods, true)) {
            $periodicity = 'monthly';
        }

        $remind_days = isset($row['remindDaysBefore']) ? absint($row['remindDaysBefore']) : 7;
        $remind_days = max(1, min(90, $remind_days));

        $amount = isset($row['amount']) ? sanitize_text_field((string) wp_unslash($row['amount'])) : '';
        $active = !empty($row['active']);

        $id = isset($row['id']) ? sanitize_key((string) wp_unslash($row['id'])) : '';
        if ($id === '') {
            $id = 'rem_' . substr(md5($name . '|' . $date_raw . '|' . wp_rand()), 0, 10);
        }

        $clean[] = array(
            'id'               => $id,
            'name'             => $name,
            'provider'         => $provider,
            'nextDueDate'      => $date_raw,
            'periodicity'      => $periodicity,
            'remindDaysBefore' => $remind_days,
            'amount'           => $amount,
            'active'           => $active,
        );
    }

    return $clean;
}

/**
 * Advances a YYYY-MM-DD due date by one billing period.
 * Returns null for 'once' (caller should mark active = false).
 */
function mp_site_advance_reminder_date($date_str, $periodicity) {
    if ($periodicity === 'once') {
        return null;
    }

    try {
        $dt = new DateTimeImmutable($date_str, wp_timezone());
    } catch (Exception $e) {
        $dt = new DateTimeImmutable('today', wp_timezone());
    }

    switch ($periodicity) {
        case 'quarterly':
            $next = $dt->modify('+3 months');
            break;
        case 'semiannual':
            $next = $dt->modify('+6 months');
            break;
        case 'annual':
            $next = $dt->modify('+1 year');
            break;
        case 'monthly':
        default:
            $next = $dt->modify('+1 month');
            break;
    }

    return $next->format('Y-m-d');
}

/**
 * Evaluates all payment reminders against today's date in the site timezone.
 *
 * @return array<int, array<string, mixed>>
 */
function mp_site_evaluate_payment_reminders() {
    $reminders = mp_site_get_payment_reminders();
    if (empty($reminders)) {
        return array();
    }

    $today = new DateTimeImmutable('today', wp_timezone());
    $out   = array();

    foreach ($reminders as $item) {
        $state     = 'inactive';
        $days_left = null;

        if (!empty($item['active'])) {
            try {
                $due       = new DateTimeImmutable($item['nextDueDate'], wp_timezone());
                $diff      = $today->diff($due);
                $days_left = (int) $diff->format('%r%a');
            } catch (Exception $e) {
                $days_left = 0;
            }

            if ($days_left <= 0) {
                $state = 'overdue';
            } elseif ($days_left <= (int) $item['remindDaysBefore']) {
                $state = 'due_soon';
            } else {
                $state = 'ok';
            }
        }

        $item['daysLeft'] = $days_left;
        $item['state']    = $state;
        $out[]            = $item;
    }

    return $out;
}

/**
 * Schedules the daily WP-Cron job for payment reminders.
 */
add_action('init', function () {
    if (!wp_next_scheduled(MP_SITE_REMINDERS_CRON_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', MP_SITE_REMINDERS_CRON_HOOK);
    }
});

/**
 * Daily cron handler: sends push alert and admin email for overdue or due-soon services.
 */
function mp_site_run_payment_reminders_check() {
    $evaluated = mp_site_evaluate_payment_reminders();
    if (empty($evaluated)) {
        return;
    }

    $admin_email = sanitize_email((string) get_option('admin_email'));
    $cooldowns   = get_option(MP_SITE_ALERT_COOLDOWNS_OPTION, array());
    if (!is_array($cooldowns)) {
        $cooldowns = array();
    }

    $now = time();
    foreach ($evaluated as $item) {
        if ($item['state'] !== 'overdue' && $item['state'] !== 'due_soon') {
            continue;
        }

        $event_key = 'reminder_' . $item['id'];
        $days_text = $item['daysLeft'] < 0
            ? sprintf('Vencido hace %d día(s)', abs((int) $item['daysLeft']))
            : ($item['daysLeft'] === 0 ? 'Vence HOY' : sprintf('Vence en %d día(s)', (int) $item['daysLeft']));

        $title = $item['state'] === 'overdue'
            ? sprintf('Pago vencido: %s', $item['name'])
            : sprintf('Recordatorio de pago: %s', $item['name']);

        $lines = array(
            sprintf('Servicio: %s', $item['name']),
            $item['provider'] !== '' ? sprintf('Proveedor: %s', $item['provider']) : '',
            sprintf('Fecha límite: %s (%s)', $item['nextDueDate'], $days_text),
            $item['amount'] !== '' ? sprintf('Monto ref.: %s', $item['amount']) : '',
            'Panel: ' . admin_url('admin.php?page=mp-site-config&tab=health'),
        );
        $message = implode("\n", array_filter($lines));

        // 24h cooldown per service reminder (shared guard for push + email).
        $last_sent = isset($cooldowns[$event_key]) ? (int) $cooldowns[$event_key] : 0;
        if (($now - $last_sent) < DAY_IN_SECONDS) {
            continue;
        }

        mp_site_send_admin_alert($event_key, $title, $message, DAY_IN_SECONDS);

        if ($admin_email !== '' && is_email($admin_email)) {
            wp_mail($admin_email, '[' . get_bloginfo('name') . '] ' . $title, $message);
        }

        $cooldowns[$event_key] = $now;
    }

    update_option(MP_SITE_ALERT_COOLDOWNS_OPTION, $cooldowns, false);
}
add_action(MP_SITE_REMINDERS_CRON_HOOK, 'mp_site_run_payment_reminders_check');
