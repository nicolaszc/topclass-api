<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Replaces {{placeholder}} tokens inside a text string.
 */
function mp_messaging_interpolate($text, $vars = array()) {
    $output = (string) $text;
    if (!is_array($vars) || empty($vars)) {
        return $output;
    }

    $replacements = array();
    foreach ($vars as $key => $value) {
        $clean_key = trim((string) $key);
        if ($clean_key === '') {
            continue;
        }
        $replacements['{{' . $clean_key . '}}'] = is_scalar($value) ? (string) $value : '';
    }

    return strtr($output, $replacements);
}

/**
 * Renders a message template with interpolated variables.
 *
 * @return array{id: int, title: string, subject: string, body: string, channels: string[], category_slug: string}|null
 */
function mp_messaging_render_template($template_id, $vars = array()) {
    $template_id = absint($template_id);
    if ($template_id < 1) {
        return null;
    }

    $post = get_post($template_id);
    if (!$post instanceof WP_Post || $post->post_type !== 'mp_message_template') {
        return null;
    }

    if (!isset($vars['sitio'])) {
        $site_name = trim((string) get_bloginfo('name'));
        $vars['sitio'] = $site_name !== '' ? $site_name : 'Plataforma';
    }

    $raw_subject = (string) get_post_meta($template_id, '_mp_msg_subject', true);
    $raw_body    = (string) get_post_meta($template_id, '_mp_msg_body', true);
    $channels    = get_post_meta($template_id, '_mp_msg_channels', true);
    $channels    = is_array($channels) ? $channels : array();

    $category_slug = '';
    $terms         = wp_get_object_terms($template_id, 'mp_msg_category', array('orderby' => 'parent', 'order' => 'DESC'));
    if (is_array($terms) && !empty($terms) && isset($terms[0]->slug)) {
        $category_slug = (string) $terms[0]->slug;
    }

    return array(
        'id'            => (int) $post->ID,
        'title'         => (string) $post->post_title,
        'subject'       => mp_messaging_interpolate($raw_subject, $vars),
        'body'          => mp_messaging_interpolate($raw_body, $vars),
        'channels'      => $channels,
        'category_slug' => $category_slug,
    );
}

/**
 * Resolves a user's normalized phone digits from provider or billing metadata.
 */
function mp_messaging_get_user_phone($user_id) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return '';
    }

    $candidates = array(
        get_user_meta($user_id, 'provider_phone', true),
        get_user_meta($user_id, 'vendor_phone', true),
        get_user_meta($user_id, 'billing_phone', true),
    );

    foreach ($candidates as $raw) {
        if (!is_scalar($raw)) {
            continue;
        }
        $digits = function_exists('mp_site_normalize_phone')
            ? mp_site_normalize_phone($raw)
            : preg_replace('/\D+/', '', (string) $raw);
        if (is_string($digits) && strlen($digits) >= 8) {
            return $digits;
        }
    }

    return '';
}

/**
 * Resolves a user's display name for logs and templates.
 */
function mp_messaging_get_user_name($user) {
    if (!$user instanceof WP_User) {
        return '';
    }

    $full = trim($user->first_name . ' ' . $user->last_name);
    return $full !== '' ? $full : trim((string) $user->display_name);
}

/**
 * Builds a pre-filled WhatsApp wa.me URL.
 */
function mp_messaging_build_wa_url($phone, $text) {
    $digits = preg_replace('/\D+/', '', (string) $phone);
    if (!is_string($digits) || $digits === '') {
        return '';
    }

    return 'https://wa.me/' . $digits . '?text=' . rawurlencode((string) $text);
}

/**
 * Builds a pre-filled Telegram URL (direct username or share link).
 */
function mp_messaging_build_telegram_url($text, $username = '') {
    $clean = ltrim(trim((string) $username), '@');
    if ($clean !== '' && preg_match('/^[A-Za-z0-9_]{3,32}$/', $clean)) {
        return 'https://t.me/' . $clean . '?text=' . rawurlencode((string) $text);
    }

    return 'https://t.me/share/url?text=' . rawurlencode((string) $text);
}

/**
 * Wraps plain-text message body into clean HTML with clickable URLs for email delivery.
 */
function mp_messaging_format_email_html($body, $subject = '') {
    $escaped = esc_html((string) $body);
    $linked  = make_clickable($escaped);
    $content = nl2br($linked);

    return '<!DOCTYPE html><html><body style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;font-size:15px;line-height:1.55;color:#1f2937;background:#f9fafb;padding:24px;">'
        . '<div style="max-width:580px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;padding:24px;">'
        . ($subject !== '' ? '<h2 style="margin:0 0 16px;font-size:18px;color:#111827;">' . esc_html($subject) . '</h2>' : '')
        . '<div>' . $content . '</div>'
        . '</div></body></html>';
}

/**
 * Dispatches a template message to a WordPress user over the requested channel and records the log.
 *
 * @param int                  $template_id       Template post ID.
 * @param int                  $recipient_user_id Target WP user ID.
 * @param string               $channel           email | whatsapp | telegram.
 * @param array<string, mixed> $vars              Template interpolation variables.
 * @param array<string, mixed> $context           Logging context (context_module, context_ref, manual_logged).
 * @return array{ok: bool, log_id: int, status: string, error: string, rendered: array|null, wa_url: string, tg_url: string}
 */
function mp_messaging_send($template_id, $recipient_user_id, $channel, $vars = array(), $context = array()) {
    $channel           = sanitize_key((string) $channel);
    $recipient_user_id = absint($recipient_user_id);
    $context_module    = isset($context['context_module']) ? sanitize_key((string) $context['context_module']) : '';
    $context_ref       = isset($context['context_ref']) ? (string) $context['context_ref'] : '';
    $manual_logged     = !empty($context['manual_logged']);

    $user = $recipient_user_id > 0 ? get_user_by('id', $recipient_user_id) : false;
    if (!$user instanceof WP_User) {
        return array(
            'ok'       => false,
            'log_id'   => 0,
            'status'   => 'error',
            'error'    => 'Usuario destinatario no encontrado.',
            'rendered' => null,
            'wa_url'   => '',
            'tg_url'   => '',
        );
    }

    $recipient_name = mp_messaging_get_user_name($user);
    if (!isset($vars['nombre'])) {
        $vars['nombre'] = $recipient_name;
    }
    if (!isset($vars['usuario'])) {
        $vars['usuario'] = (string) $user->user_login;
    }
    if (!isset($vars['link_landing_acceso']) && function_exists('mp_site_get_landing_access_url')) {
        $vars['link_landing_acceso'] = mp_site_get_landing_access_url($user);
    }

    // Generate single-use 72h SSO links only when the template actually uses them.
    $raw_tpl_combined = (string) get_post_meta($template_id, '_mp_msg_subject', true)
        . ' '
        . (string) get_post_meta($template_id, '_mp_msg_body', true);

    if (!isset($vars['link_panel']) && strpos($raw_tpl_combined, '{{link_panel}}') !== false) {
        $panel_url          = admin_url('profile.php');
        $vars['link_panel'] = function_exists('mp_site_create_wp_sso_url')
            ? mp_site_create_wp_sso_url($user->ID, $panel_url, 72 * HOUR_IN_SECONDS)
            : $panel_url;
    }

    if (!isset($vars['link_pago_directo']) && strpos($raw_tpl_combined, '{{link_pago_directo}}') !== false) {
        $pay_url                   = admin_url('profile.php#mp-vendor-billing-card');
        $vars['link_pago_directo'] = function_exists('mp_site_create_wp_sso_url')
            ? mp_site_create_wp_sso_url($user->ID, $pay_url, 72 * HOUR_IN_SECONDS)
            : $pay_url;
    }

    $rendered = mp_messaging_render_template($template_id, $vars);
    if (!$rendered) {
        return array(
            'ok'       => false,
            'log_id'   => 0,
            'status'   => 'error',
            'error'    => 'Plantilla de mensaje no encontrada.',
            'rendered' => null,
            'wa_url'   => '',
            'tg_url'   => '',
        );
    }

    $ok      = false;
    $status  = 'error';
    $error   = '';
    $contact = '';
    $wa_url  = '';
    $tg_url  = '';

    if ($channel === 'email') {
        $contact = sanitize_email((string) $user->user_email);
        if ($contact === '' || !is_email($contact)) {
            $error = 'El usuario no tiene un email válido.';
        } else {
            $subject = $rendered['subject'] !== '' ? $rendered['subject'] : $rendered['title'];
            $html    = mp_messaging_format_email_html($rendered['body'], $subject);
            $headers = array('Content-Type: text/html; charset=UTF-8');
            $sent    = wp_mail($contact, $subject, $html, $headers);
            if ($sent) {
                $ok     = true;
                $status = 'sent';
            } else {
                $error = 'wp_mail() no pudo enviar el correo.';
            }
        }
    } elseif ($channel === 'whatsapp') {
        $contact = mp_messaging_get_user_phone($recipient_user_id);
        $wa_url  = mp_messaging_build_wa_url($contact, $rendered['body']);

        /**
         * Hook for automated WhatsApp API providers (e.g. Meta Cloud API / Evolution API).
         * Return true on success, WP_Error/string on failure, or null if no provider is hooked.
         */
        $dispatch_result = apply_filters('mp_messaging_dispatch_whatsapp', null, $user, $contact, $rendered, $context);
        if ($dispatch_result === true) {
            $ok     = true;
            $status = 'sent';
        } elseif (is_wp_error($dispatch_result)) {
            $error = $dispatch_result->get_error_message();
        } elseif (is_string($dispatch_result) && $dispatch_result !== '') {
            $error = $dispatch_result;
        } elseif ($manual_logged) {
            if ($wa_url === '') {
                $error = 'El usuario no tiene teléfono registrado para WhatsApp.';
            } else {
                $ok     = true;
                $status = 'manual_wa';
            }
        } else {
            $error = 'No hay integración automática de WhatsApp conectada aún.';
        }
    } elseif ($channel === 'telegram') {
        $tg_username = trim((string) get_user_meta($recipient_user_id, 'provider_telegram', true));
        $contact     = $tg_username !== '' ? $tg_username : mp_messaging_get_user_phone($recipient_user_id);
        $tg_url      = mp_messaging_build_telegram_url($rendered['body'], $tg_username);

        /**
         * Hook for automated Telegram Bot/MTProto dispatchers (campaigns module).
         * Return true on success, WP_Error/string on failure, or null if no provider is hooked.
         */
        $dispatch_result = apply_filters('mp_messaging_dispatch_telegram', null, $user, $contact, $rendered, $context);
        if ($dispatch_result === true) {
            $ok     = true;
            $status = 'sent';
        } elseif (is_wp_error($dispatch_result)) {
            $error = $dispatch_result->get_error_message();
        } elseif (is_string($dispatch_result) && $dispatch_result !== '') {
            $error = $dispatch_result;
        } elseif ($manual_logged) {
            $ok     = true;
            $status = 'manual_tg';
        } else {
            $error = 'No hay integración automática de Telegram conectada aún.';
        }
    } elseif ($channel === 'x') {
        $contact = 'X';
        /**
         * Hook for automated X (Twitter) API publishing via tc-campaigns.
         * Return true on success, WP_Error/string on failure, or null if not hooked.
         */
        $dispatch_result = apply_filters('mp_messaging_dispatch_x', null, $user, $rendered, $context);
        if ($dispatch_result === true) {
            $ok     = true;
            $status = 'sent';
        } elseif (is_wp_error($dispatch_result)) {
            $error = $dispatch_result->get_error_message();
        } elseif (is_string($dispatch_result) && $dispatch_result !== '') {
            $error = $dispatch_result;
        } else {
            $error = 'No hay integración automática de X conectada aún.';
        }
    } else {
        $error = 'Canal de mensajería no soportado.';
    }

    $log_id = mp_messaging_insert_log(array(
        'template_id'       => $rendered['id'],
        'template_title'    => $rendered['title'],
        'category_slug'     => $rendered['category_slug'],
        'recipient_user_id' => $recipient_user_id,
        'recipient_name'    => $recipient_name,
        'recipient_contact' => $contact,
        'channel'           => $channel,
        'context_module'    => $context_module,
        'context_ref'       => $context_ref,
        'subject'           => $rendered['subject'],
        'body_preview'      => $rendered['body'],
        'status'            => $status,
        'error_message'     => $error,
    ));

    return array(
        'ok'       => $ok,
        'log_id'   => $log_id,
        'status'   => $status,
        'error'    => $error,
        'rendered' => $rendered,
        'wa_url'   => $wa_url,
        'tg_url'   => $tg_url,
    );
}
