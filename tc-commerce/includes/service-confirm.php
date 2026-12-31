<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $config    = mp_commerce_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/service-confirm', array(
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'mp_commerce_rest_get_service_confirm',
            'permission_callback' => '__return_true',
        ),
        array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'mp_commerce_rest_post_service_confirm',
            'permission_callback' => '__return_true',
        ),
    ));
});

/**
 * Generates an HMAC token scoped to an order and participant role ('customer' | 'vendor').
 */
function mp_commerce_build_confirm_token($order_id, $role) {
    $order_id = absint($order_id);
    $role     = ($role === 'vendor') ? 'vendor' : 'customer';

    if ($order_id < 1 || !function_exists('wc_get_order')) {
        return '';
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        return '';
    }

    $meta_key = '_mp_vb_' . $role . '_secret';
    $secret   = (string) $order->get_meta($meta_key, true);

    if ($secret === '') {
        try {
            $secret = bin2hex(random_bytes(24));
        } catch (Exception $e) {
            $secret = wp_generate_password(48, false, false);
        }
        $order->update_meta_data($meta_key, $secret);
        $order->save();
    }

    $payload = $order_id . '|' . $role . '|' . $secret;
    return hash_hmac('sha256', $payload, wp_salt('auth'));
}

/**
 * Validates an incoming HMAC confirmation token.
 */
function mp_commerce_verify_confirm_token($order_id, $role, $token) {
    $order_id = absint($order_id);
    $role     = ($role === 'vendor' || $role === 'customer') ? $role : '';
    $token    = trim((string) $token);

    if ($order_id < 1 || $role === '' || $token === '') {
        return false;
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        return false;
    }

    $secret = (string) $order->get_meta('_mp_vb_' . $role . '_secret', true);
    if ($secret === '') {
        return false;
    }

    $expected = hash_hmac('sha256', $order_id . '|' . $role . '|' . $secret, wp_salt('auth'));
    return hash_equals($expected, $token);
}

/**
 * Builds the frontend confirmation URL for either participant role.
 */
function mp_commerce_get_confirm_url($order_id, $role, $origin = '') {
    $order_id = absint($order_id);
    $role     = ($role === 'vendor') ? 'vendor' : 'customer';
    $base     = mp_commerce_resolve_origin_url($origin);
    $token    = mp_commerce_build_confirm_token($order_id, $role);

    return add_query_arg(
        array(
            'order' => $order_id,
            'role'  => $role,
            'token' => $token,
        ),
        $base . '/confirmar-servicio'
    );
}

/**
 * Returns (and hardens) the private directory used for dispute evidence files.
 * Files are NEVER stored in the WP Media Library or public CDN.
 */
function mp_commerce_get_evidence_dir() {
    $dir = WP_CONTENT_DIR . '/uploads/mp-private-evidence';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }

    $htaccess = $dir . '/.htaccess';
    if (!file_exists($htaccess)) {
        $rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
        @file_put_contents($htaccess, $rules);
    }

    $index = $dir . '/index.php';
    if (!file_exists($index)) {
        @file_put_contents($index, "<?php\n// Silence is golden.\n");
    }

    return $dir;
}

/**
 * Validates and saves a private dispute evidence upload.
 *
 * @param int                  $order_id Order ID.
 * @param string               $role     'customer' | 'vendor'.
 * @param array<string, mixed> $file     Entry from $_FILES.
 * @return array<string, mixed>|WP_Error
 */
function mp_commerce_store_private_evidence($order_id, $role, $file) {
    if (!is_array($file) || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return new WP_Error('no_file', 'No file provided.');
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return new WP_Error('upload_error', 'No se pudo subir el archivo de evidencia.', array('status' => 400));
    }

    $config    = mp_commerce_get_config();
    $max_bytes = (int) $config['evidence_max_bytes'];
    $size      = isset($file['size']) ? (int) $file['size'] : 0;

    if ($size <= 0 || $size > $max_bytes) {
        return new WP_Error('file_too_large', 'El archivo no debe superar los 10 MB.', array('status' => 400));
    }

    $tmp_name      = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
    $original_name = isset($file['name']) ? sanitize_file_name((string) $file['name']) : 'evidencia';

    if ($tmp_name === '' || !is_uploaded_file($tmp_name)) {
        return new WP_Error('invalid_upload', 'Archivo de evidencia inválido.', array('status' => 400));
    }

    $allowed_mimes = $config['evidence_allowed_mimes'];
    $checked       = wp_check_filetype_and_ext($tmp_name, $original_name, $allowed_mimes);
    $ext           = !empty($checked['ext']) ? strtolower((string) $checked['ext']) : '';
    $mime          = !empty($checked['type']) ? strtolower((string) $checked['type']) : '';

    // Inspect real MIME bytes via finfo as an additional defense.
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $tmp_name);
            finfo_close($finfo);
            if (is_string($detected) && $detected !== '') {
                $detected_lower = strtolower($detected);
                $valid_values   = array_values($allowed_mimes);
                if ($detected_lower === 'audio/x-m4a') {
                    $detected_lower = 'audio/mp4';
                }
                if (!in_array($detected_lower, $valid_values, true)) {
                    return new WP_Error(
                        'invalid_file_type',
                        'Tipo de archivo no permitido. Usa imagen, audio o PDF (máx. 10 MB).',
                        array('status' => 400)
                    );
                }
                if ($mime === '') {
                    $mime = $detected_lower;
                }
            }
        }
    }

    if ($ext === '' || $mime === '' || !isset($allowed_mimes[$ext])) {
        return new WP_Error(
            'invalid_file_type',
            'Tipo de archivo no permitido. Usa imagen, audio o PDF (máx. 10 MB).',
            array('status' => 400)
        );
    }

    try {
        $rand = bin2hex(random_bytes(8));
    } catch (Exception $e) {
        $rand = wp_generate_password(16, false, false);
    }

    $safe_role = ($role === 'vendor') ? 'vendor' : 'customer';
    $filename  = sprintf('order-%d-%s-%s.%s', absint($order_id), $safe_role, $rand, $ext);
    $dest_dir  = mp_commerce_get_evidence_dir();
    $dest_path = $dest_dir . '/' . $filename;

    if (!@move_uploaded_file($tmp_name, $dest_path)) {
        return new WP_Error('file_save_failed', 'No se pudo guardar el archivo de evidencia.', array('status' => 500));
    }

    @chmod($dest_path, 0640);

    return array(
        'file'         => $filename,
        'originalName' => $original_name,
        'mime'         => $mime,
        'size'         => $size,
        'uploadedAt'   => gmdate('c'),
    );
}

/**
 * Admin-only authenticated download handler for private evidence attachments.
 */
function mp_commerce_handle_download_evidence() {
    if (!current_user_can('manage_options')) {
        wp_die('No tienes permisos para acceder a este archivo.', 403);
    }

    $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
    $role     = isset($_GET['role']) ? sanitize_key((string) $_GET['role']) : '';
    $nonce    = isset($_GET['_wpnonce']) ? (string) $_GET['_wpnonce'] : '';

    if ($order_id < 1 || !in_array($role, array('customer', 'vendor'), true)) {
        wp_die('Parámetros inválidos.', 400);
    }

    if (!wp_verify_nonce($nonce, 'mp_download_evidence_' . $order_id . '_' . $role)) {
        wp_die('Enlace expirado o inválido.', 403);
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        wp_die('Orden no encontrada.', 404);
    }

    $evidence = $order->get_meta('_mp_vb_' . $role . '_evidence', true);
    if (!is_array($evidence) || empty($evidence['file'])) {
        wp_die('No hay archivo adjunto para esta orden.', 404);
    }

    $basename = basename((string) $evidence['file']);
    $dir      = realpath(mp_commerce_get_evidence_dir());
    $fullpath = $dir ? realpath($dir . '/' . $basename) : false;

    if (!$dir || !$fullpath || strpos($fullpath, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullpath)) {
        wp_die('El archivo ya no se encuentra disponible.', 404);
    }

    $mime          = !empty($evidence['mime']) ? (string) $evidence['mime'] : 'application/octet-stream';
    $download_name = !empty($evidence['originalName']) ? sanitize_file_name((string) $evidence['originalName']) : $basename;

    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $download_name . '"');
    header('Content-Length: ' . filesize($fullpath));
    readfile($fullpath);
    exit;
}
add_action('admin_post_mp_commerce_download_evidence', 'mp_commerce_handle_download_evidence');

/**
 * Shared decision recorder used by both REST endpoint and WP Admin metabox.
 *
 * @param WC_Order                  $order      Order instance.
 * @param string                    $role       'customer' | 'vendor'.
 * @param string                    $action     'confirm' | 'dispute'.
 * @param string                    $note       Optional/required explanation text.
 * @param array<string, mixed>|null $file_array Optional $_FILES['evidence'] array.
 * @param array<string, mixed>      $context    Optional metadata (ip, actor).
 * @return array<string, mixed>|WP_Error
 */
function mp_commerce_record_vb_decision($order, $role, $action, $note = '', $file_array = null, $context = array()) {
    if (!$order instanceof WC_Order) {
        return new WP_Error('order_not_found', 'Orden no encontrada.', array('status' => 404));
    }

    $role   = ($role === 'vendor') ? 'vendor' : 'customer';
    $action = strtolower(trim((string) $action));
    if (!in_array($action, array('confirm', 'dispute'), true)) {
        return new WP_Error('invalid_action', 'Acción inválida.', array('status' => 400));
    }

    $status_key   = '_mp_vb_' . $role . '_status';
    $at_key       = '_mp_vb_' . $role . '_at';
    $note_key     = '_mp_vb_' . $role . '_note';
    $ip_key       = '_mp_vb_' . $role . '_ip';
    $evidence_key = '_mp_vb_' . $role . '_evidence';

    $current_status = (string) $order->get_meta($status_key, true);
    if ($current_status === '') {
        $current_status = 'pending';
    }

    if ($current_status !== 'pending') {
        if ($action === 'confirm' && $current_status === 'confirmed') {
            return array(
                'ok'              => true,
                'alreadyResolved' => true,
                'status'          => 'confirmed',
                'role'            => $role,
            );
        }
        return new WP_Error(
            'already_resolved',
            'Este servicio ya fue registrado previamente.',
            array('status' => 409)
        );
    }

    $clean_note = sanitize_textarea_field(wp_strip_all_tags((string) $note));
    $note_len   = function_exists('mb_strlen') ? mb_strlen(trim($clean_note)) : strlen(trim($clean_note));

    if ($action === 'dispute' && $note_len < 10) {
        return new WP_Error(
            'note_required',
            'Cuéntanos brevemente qué ocurrió (mínimo 10 caracteres).',
            array('status' => 400)
        );
    }

    $evidence_meta = null;
    if ($action === 'dispute' && is_array($file_array) && isset($file_array['error']) && (int) $file_array['error'] !== UPLOAD_ERR_NO_FILE) {
        $stored = mp_commerce_store_private_evidence($order->get_id(), $role, $file_array);
        if (is_wp_error($stored)) {
            return $stored;
        }
        $evidence_meta = $stored;
    }

    $new_status = ($action === 'confirm') ? 'confirmed' : 'disputed';
    $now_iso    = gmdate('c');
    $ip         = isset($context['ip']) ? sanitize_text_field((string) $context['ip']) : '';
    $actor      = isset($context['actor']) ? sanitize_text_field((string) $context['actor']) : $role;

    $order->update_meta_data($status_key, $new_status);
    $order->update_meta_data($at_key, $now_iso);
    if ($clean_note !== '') {
        $order->update_meta_data($note_key, $clean_note);
    }
    if ($ip !== '') {
        $order->update_meta_data($ip_key, $ip);
    }
    if ($evidence_meta !== null) {
        $order->update_meta_data($evidence_key, $evidence_meta);
    }
    $order->save();

    $role_label = ($role === 'vendor') ? 'Modelo' : 'Cliente';
    if ($new_status === 'confirmed') {
        $order->add_order_note(sprintf('%s dio V°B° al servicio (vía %s).', $role_label, $actor));
        do_action('mp_commerce_service_confirmed', $order, $role);
    } else {
        $order->add_order_note(sprintf(
            '%s reportó disconformidad/incidencia (vía %s): %s%s',
            $role_label,
            $actor,
            $clean_note,
            $evidence_meta ? ' [Adjunto privado cargado]' : ''
        ));
        mp_commerce_send_dispute_admin_alert($order, $role, $clean_note, $evidence_meta !== null);
    }

    return array(
        'ok'          => true,
        'status'      => $new_status,
        'role'        => $role,
        'resolvedAt'  => $now_iso,
        'hasEvidence' => $evidence_meta !== null,
    );
}

/**
 * Returns sanitized, role-scoped confirmation context (NEVER exposes opposite party notes/evidence).
 */
function mp_commerce_build_role_confirm_context($order, $role) {
    $role          = ($role === 'vendor') ? 'vendor' : 'customer';
    $status        = (string) $order->get_meta('_mp_vb_' . $role . '_status', true);
    $resolved_at   = (string) $order->get_meta('_mp_vb_' . $role . '_at', true);
    $provider_name = (string) $order->get_meta('_mp_service_provider_name', true);
    $service_label = (string) $order->get_meta('_mp_service_label', true);
    $paid_at       = (int) $order->get_meta('_mp_paid_at', true);
    $created_dt    = $order->get_date_created();
    $ts            = $paid_at > 0 ? $paid_at : ($created_dt ? (int) $created_dt->getTimestamp() : 0);

    return array(
        'orderId'      => (int) $order->get_id(),
        'orderNumber'  => (string) $order->get_order_number(),
        'role'         => $role,
        'status'       => $status !== '' ? $status : 'pending',
        'resolvedAt'   => $resolved_at !== '' ? $resolved_at : null,
        'providerName' => $provider_name !== '' ? $provider_name : 'Modelo',
        'serviceLabel' => $service_label !== '' ? $service_label : 'Servicio',
        'customerName' => $role === 'vendor' ? (string) $order->get_billing_first_name() : null,
        'total'        => (int) round((float) $order->get_total()),
        'paidAt'       => $ts > 0 ? gmdate('c', $ts) : null,
    );
}

/**
 * GET /wp-json/mp/v1/service-confirm?order=...&role=...&token=...
 */
function mp_commerce_rest_get_service_confirm($request) {
    $order_id = absint($request->get_param('order'));
    $role     = sanitize_key((string) $request->get_param('role'));
    $token    = (string) $request->get_param('token');

    if (!mp_commerce_verify_confirm_token($order_id, $role, $token)) {
        return new WP_Error('invalid_token', 'El enlace de confirmación no es válido o expiró.', array('status' => 403));
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order || $order->get_meta('_mp_has_service', true) !== '1') {
        return new WP_Error('order_not_found', 'Servicio no encontrado.', array('status' => 404));
    }

    return new WP_REST_Response(mp_commerce_build_role_confirm_context($order, $role), 200);
}

/**
 * POST /wp-json/mp/v1/service-confirm (JSON or multipart/form-data)
 */
function mp_commerce_rest_post_service_confirm($request) {
    $params = $request->get_json_params();
    if (!is_array($params) || empty($params)) {
        $params = $request->get_body_params();
    }

    $order_id = isset($params['order']) ? absint($params['order']) : 0;
    $role     = isset($params['role']) ? sanitize_key((string) $params['role']) : '';
    $token    = isset($params['token']) ? (string) $params['token'] : '';
    $action   = isset($params['action']) ? sanitize_key((string) $params['action']) : '';
    $note     = isset($params['note']) ? (string) $params['note'] : '';

    if (!mp_commerce_verify_confirm_token($order_id, $role, $token)) {
        return new WP_Error('invalid_token', 'El enlace de confirmación no es válido o expiró.', array('status' => 403));
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order || $order->get_meta('_mp_has_service', true) !== '1') {
        return new WP_Error('order_not_found', 'Servicio no encontrado.', array('status' => 404));
    }

    $file_params = $request->get_file_params();
    $evidence    = (is_array($file_params) && isset($file_params['evidence'])) ? $file_params['evidence'] : null;

    $remote_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field((string) $_SERVER['REMOTE_ADDR']) : '';

    $result = mp_commerce_record_vb_decision($order, $role, $action, $note, $evidence, array(
        'ip'    => $remote_ip,
        'actor' => 'enlace firmado',
    ));

    if (is_wp_error($result)) {
        return $result;
    }

    return new WP_REST_Response($result, 200);
}

/**
 * Emails the site admin immediately when either party files a dispute.
 */
function mp_commerce_send_dispute_admin_alert($order, $role, $note, $has_evidence) {
    /**
     * Triggered immediately when either party files a dispute/incident.
     * Fires before the email check so push alerts (Telegram/WhatsApp) still run if SMTP is down.
     */
    do_action('mp_commerce_service_disputed', $order, $role, $note, $has_evidence);

    $config = mp_commerce_get_config();
    $to     = $config['admin_alert_email'];
    if ($to === '' || !is_email($to)) {
        return;
    }

    $role_label = ($role === 'vendor') ? 'Modelo' : 'Cliente';
    $order_num  = (string) $order->get_order_number();
    $order_url  = $order->get_edit_order_url();
    $provider   = (string) $order->get_meta('_mp_service_provider_name', true);

    $subject = sprintf('[ALERTA] Reclamo de %s – Orden #%s', $role_label, $order_num);
    $body    = sprintf(
        "Se ha registrado una disconformidad / incidencia en una orden de servicio.\n\nOrden: #%s\nReportado por: %s\nModelo: %s\nCliente: %s (%s)\nEvidencia adjunta: %s\n\nDetalle:\n%s\n\nRevisar orden en WP Admin:\n%s",
        $order_num,
        $role_label,
        $provider !== '' ? $provider : 'N/A',
        (string) $order->get_billing_first_name(),
        (string) $order->get_billing_email(),
        $has_evidence ? 'Sí (almacenada de forma privada en la orden)' : 'No',
        $note,
        $order_url
    );

    wp_mail($to, $subject, $body);
}

/**
 * Sends symmetrical V°B° / incident confirmation emails to customer and provider when paid.
 *
 * @param WC_Order $order Paid WooCommerce order.
 */
function mp_commerce_send_vb_emails_on_paid($order) {
    if (!$order instanceof WC_Order) {
        return;
    }

    if ($order->get_meta('_mp_has_service', true) !== '1') {
        return;
    }

    if ($order->get_meta('_mp_vb_emails_sent', true) === '1') {
        return;
    }

    $order_id      = (int) $order->get_id();
    $order_num     = (string) $order->get_order_number();
    $origin        = (string) $order->get_meta('_mp_checkout_origin', true);
    $provider_id   = absint($order->get_meta('_mp_service_provider_id', true));
    $provider_name = (string) $order->get_meta('_mp_service_provider_name', true);
    $service_label = (string) $order->get_meta('_mp_service_label', true);
    $total_fmt     = mp_commerce_format_clp($order->get_total());
    $headers       = array('Content-Type: text/html; charset=UTF-8');

    $customer_email = sanitize_email((string) $order->get_billing_email());
    $customer_name  = trim((string) $order->get_billing_first_name());
    if ($customer_email !== '' && is_email($customer_email)) {
        $customer_url = mp_commerce_get_confirm_url($order_id, 'customer', $origin);
        $subject      = sprintf('Pago confirmado #%s – Confirma tu servicio', $order_num);
        $html         = sprintf(
            '<div style="font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;color:#111;">' .
            '<h2 style="margin-top:0;">¡Gracias por tu compra%s!</h2>' .
            '<p>Tu pago de <strong>%s</strong> correspondiente al servicio <strong>%s (%s)</strong> quedó confirmado.</p>' .
            '<p>Una vez finalizado el encuentro, por favor danos tu V°B° para cerrar el servicio o avísanos si hubo algún inconveniente:</p>' .
            '<p style="margin:24px 0;"><a href="%s" style="background:#eb0063;color:#fff;padding:12px 22px;border-radius:999px;text-decoration:none;font-weight:600;display:inline-block;">Confirmar o reportar servicio</a></p>' .
            '<p style="font-size:12px;color:#666;">Este enlace es personal y privado. Orden #%s.</p>' .
            '</div>',
            $customer_name !== '' ? ', ' . esc_html($customer_name) : '',
            esc_html($total_fmt),
            esc_html($provider_name !== '' ? $provider_name : 'Modelo'),
            esc_html($service_label !== '' ? $service_label : 'Servicio'),
            esc_url($customer_url),
            esc_html($order_num)
        );
        wp_mail($customer_email, $subject, $html, $headers);
    }

    if ($provider_id > 0) {
        $provider_user = get_user_by('id', $provider_id);
        if ($provider_user instanceof WP_User && is_email($provider_user->user_email)) {
            $vendor_url = mp_commerce_get_confirm_url($order_id, 'vendor', $origin);
            $subject    = sprintf('Nuevo servicio pagado #%s – %s', $order_num, $service_label !== '' ? $service_label : 'Servicio');
            $html       = sprintf(
                '<div style="font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;color:#111;">' .
                '<h2 style="margin-top:0;">¡Tienes un nuevo servicio pagado!</h2>' .
                '<p>Cliente: <strong>%s</strong><br/>Tarifa: <strong>%s</strong><br/>Monto: <strong>%s</strong></p>' .
                '<p>Cuando termines el servicio, confirma que se realizó o reporta cualquier incidencia desde el enlace privado (también disponible en tu panel de órdenes en WP Admin):</p>' .
                '<p style="margin:24px 0;"><a href="%s" style="background:#eb0063;color:#fff;padding:12px 22px;border-radius:999px;text-decoration:none;font-weight:600;display:inline-block;">Confirmar servicio realizado / Reportar</a></p>' .
                '<p style="font-size:12px;color:#666;">Orden #%s. Tu reporte es confidencial y solo el administrador puede revisarlo.</p>' .
                '</div>',
                esc_html($customer_name !== '' ? $customer_name : 'Cliente'),
                esc_html($service_label !== '' ? $service_label : 'Servicio'),
                esc_html($total_fmt),
                esc_url($vendor_url),
                esc_html($order_num)
            );
            wp_mail($provider_user->user_email, $subject, $html, $headers);
        }
    }

    $order->update_meta_data('_mp_vb_emails_sent', '1');
    $order->save();
}
add_action('mp_commerce_order_paid', 'mp_commerce_send_vb_emails_on_paid', 10, 1);

/**
 * Sends a direct content-access email to the buyer when paid videos are included.
 * Prefills email (or attaches single-use onboarding token for first-time buyers).
 *
 * @param WC_Order $order Paid WooCommerce order.
 */
function mp_commerce_send_content_email_on_paid($order) {
    if (!$order instanceof WC_Order) {
        return;
    }

    if ($order->get_meta('_mp_has_content', true) !== '1') {
        return;
    }

    if ($order->get_meta('_mp_content_email_sent', true) === '1') {
        return;
    }

    $customer_email = sanitize_email((string) $order->get_billing_email());
    if ($customer_email === '' || !is_email($customer_email)) {
        return;
    }

    $content_ids = function_exists('mp_commerce_get_order_content_product_ids')
        ? mp_commerce_get_order_content_product_ids($order)
        : array();
    if (empty($content_ids)) {
        return;
    }

    $order_id      = (int) $order->get_id();
    $order_num     = (string) $order->get_order_number();
    $origin        = mp_commerce_resolve_origin_url((string) $order->get_meta('_mp_checkout_origin', true));
    $customer_name = trim((string) $order->get_billing_first_name());
    $tok           = (string) $order->get_meta('_mp_onboarding_token', true);
    $tok_used      = $order->get_meta('_mp_onboarding_used', true) === '1';
    $has_claim     = ($tok !== '' && !$tok_used);

    $items_html = '';
    foreach ($content_ids as $pid) {
        $title = html_entity_decode((string) get_the_title($pid), ENT_QUOTES, 'UTF-8');
        if ($has_claim) {
            $link = add_query_arg(
                array(
                    'claim' => '1',
                    'order' => $order_id,
                    'key'   => (string) $order->get_order_key(),
                    'token' => $tok,
                    'next'  => '/mi-cuenta/ver/' . $pid,
                ),
                $origin . '/mi-cuenta'
            );
        } else {
            $link = add_query_arg(
                array(
                    'openAuth' => '1',
                    'email'    => $customer_email,
                    'next'     => '/mi-cuenta/ver/' . $pid,
                ),
                $origin . '/mi-cuenta/ver/' . $pid
            );
        }

        $items_html .= sprintf(
            '<li style="margin:8px 0;"><strong>%s</strong> — <a href="%s" style="color:#eb0063;font-weight:600;">Ver video</a></li>',
            esc_html($title),
            esc_url($link)
        );
    }

    $intro_note = $has_claim
        ? 'Creamos tu cuenta automáticamente. Al abrir cualquiera de los enlaces entrarás directo para definir tu contraseña personal:'
        : 'Inicia sesión con tu correo (lo dejamos precargado en el enlace) para ver tu contenido de inmediato:';

    $subject = sprintf('Tu contenido está listo – Orden #%s', $order_num);
    $html    = sprintf(
        '<div style="font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;color:#111;">' .
        '<h2 style="margin-top:0;">¡Disfruta tu contenido%s!</h2>' .
        '<p>%s</p>' .
        '<ul style="padding-left:18px;">%s</ul>' .
        '<p style="font-size:12px;color:#666;margin-top:24px;">Orden #%s. También puedes acceder en cualquier momento desde el ícono de usuario en el sitio.</p>' .
        '</div>',
        $customer_name !== '' ? ', ' . esc_html($customer_name) : '',
        esc_html($intro_note),
        $items_html,
        esc_html($order_num)
    );

    wp_mail($customer_email, $subject, $html, array('Content-Type: text/html; charset=UTF-8'));
    $order->update_meta_data('_mp_content_email_sent', '1');
    $order->save();
}
add_action('mp_commerce_order_paid', 'mp_commerce_send_content_email_on_paid', 20, 1);
