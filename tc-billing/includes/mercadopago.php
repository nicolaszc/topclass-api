<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Creates a live Mercado Pago Checkout Pro preference for a vendor billing cycle.
 *
 * @return array{preference_id: string, init_point: string}|WP_Error
 */
function mp_billing_create_mp_preference($cycle_id, $vendor_id) {
    $token = mp_billing_get_mp_access_token();
    if ($token === '') {
        return new WP_Error(
            'mp_not_configured',
            'El pago online con Mercado Pago aún no está configurado en el servidor (falta MP_BILLING_ACCESS_TOKEN en wp-config.php).'
        );
    }

    $cycle = mp_billing_recalculate_cycle($cycle_id);
    if (!$cycle) {
        return new WP_Error('cycle_not_found', 'Ciclo de cobro no encontrado.');
    }

    if (absint($cycle->vendor_id) !== absint($vendor_id) && !mp_billing_current_user_can()) {
        return new WP_Error('forbidden', 'No tienes permisos para pagar este ciclo.');
    }

    if (in_array($cycle->status, array('paid', 'waived'), true)) {
        return new WP_Error('already_paid', 'Este ciclo ya se encuentra pagado.');
    }

    $total = (int) $cycle->total_amount;
    if ($total <= 0) {
        return new WP_Error('invalid_amount', 'El total del ciclo debe ser mayor a cero.');
    }

    $user      = get_user_by('id', $cycle->vendor_id);
    $site_name = trim((string) get_bloginfo('name'));
    if ($site_name === '') {
        $site_name = 'Plataforma';
    }

    $items = array();
    if ((int) $cycle->base_fee > 0) {
        $items[] = array(
            'title'       => sprintf('Mensualidad %s (%s)', $site_name, $cycle->period),
            'quantity'    => 1,
            'currency_id' => 'CLP',
            'unit_price'  => (int) $cycle->base_fee,
        );
    }

    $extras = mp_billing_decode_extras($cycle->extras_json);
    foreach ($extras as $extra) {
        if ((int) $extra['amount'] <= 0) {
            continue;
        }
        $items[] = array(
            'title'       => mb_substr((string) $extra['label'], 0, 200),
            'quantity'    => 1,
            'currency_id' => 'CLP',
            'unit_price'  => (int) $extra['amount'],
        );
    }

    if ((int) $cycle->late_fee > 0) {
        $items[] = array(
            'title'       => sprintf('Multa por aplazamiento (%s)', $cycle->period),
            'quantity'    => 1,
            'currency_id' => 'CLP',
            'unit_price'  => (int) $cycle->late_fee,
        );
    }

    if (empty($items)) {
        $items[] = array(
            'title'       => sprintf('Cobro %s (%s)', $site_name, $cycle->period),
            'quantity'    => 1,
            'currency_id' => 'CLP',
            'unit_price'  => $total,
        );
    }

    $return_base = admin_url('profile.php');
    $namespace   = mp_billing_get_api_namespace();

    $payload = array(
        'items'              => $items,
        'external_reference' => 'mp_billing_cycle_' . (int) $cycle->id,
        'notification_url'   => rest_url($namespace . '/billing/mp-webhook'),
        'back_urls'          => array(
            'success' => add_query_arg(array('mp_billing_return' => 'success', 'cycle_id' => (int) $cycle->id), $return_base) . '#mp-vendor-billing-card',
            'pending' => add_query_arg(array('mp_billing_return' => 'pending', 'cycle_id' => (int) $cycle->id), $return_base) . '#mp-vendor-billing-card',
            'failure' => add_query_arg(array('mp_billing_return' => 'failure', 'cycle_id' => (int) $cycle->id), $return_base) . '#mp-vendor-billing-card',
        ),
        'auto_return'        => 'approved',
        'statement_descriptor' => mb_substr(preg_replace('/[^A-Za-z0-9 ]/', '', $site_name), 0, 22),
    );

    if ($user instanceof WP_User && is_email($user->user_email)) {
        $payload['payer'] = array(
            'name'  => mp_billing_get_vendor_display_name($user),
            'email' => (string) $user->user_email,
        );
    }

    $response = wp_remote_post('https://api.mercadopago.com/checkout/preferences', array(
        'timeout' => 15,
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json',
        ),
        'body'    => wp_json_encode($payload),
    ));

    if (is_wp_error($response)) {
        return new WP_Error('mp_http_error', 'Error al conectar con Mercado Pago: ' . $response->get_error_message());
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);

    if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['init_point'])) {
        $detail = is_array($body) && !empty($body['message']) ? (string) $body['message'] : ('HTTP ' . $code);
        return new WP_Error('mp_api_error', 'No se pudo generar el link de pago en Mercado Pago: ' . $detail);
    }

    $pref_id    = !empty($body['id']) ? sanitize_text_field((string) $body['id']) : '';
    $init_point = esc_url_raw((string) $body['init_point']);

    if ($pref_id !== '') {
        mp_billing_db_update_cycle($cycle->id, array(
            'mp_preference_id' => $pref_id,
        ));
    }

    return array(
        'preference_id' => $pref_id,
        'init_point'    => $init_point,
    );
}

/**
 * Authoritatively verifies a Mercado Pago payment ID and marks the linked billing cycle paid.
 *
 * @return array{ok: bool, status: string, message: string, cycle_id: int}
 */
function mp_billing_verify_and_apply_mp_payment($payment_id, $expected_cycle_id = 0) {
    $token      = mp_billing_get_mp_access_token();
    $payment_id = preg_replace('/\D+/', '', (string) $payment_id);

    if ($token === '' || $payment_id === '') {
        return array(
            'ok'       => false,
            'status'   => 'invalid',
            'message'  => 'Faltan credenciales de Mercado Pago o ID de pago.',
            'cycle_id' => 0,
        );
    }

    $response = wp_remote_get('https://api.mercadopago.com/v1/payments/' . rawurlencode($payment_id), array(
        'timeout' => 15,
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
        ),
    ));

    if (is_wp_error($response)) {
        return array(
            'ok'       => false,
            'status'   => 'http_error',
            'message'  => $response->get_error_message(),
            'cycle_id' => 0,
        );
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode((string) wp_remote_retrieve_body($response), true);

    if ($code < 200 || $code >= 300 || !is_array($body)) {
        return array(
            'ok'       => false,
            'status'   => 'api_error',
            'message'  => 'Mercado Pago HTTP ' . $code,
            'cycle_id' => 0,
        );
    }

    $mp_status = isset($body['status']) ? sanitize_key((string) $body['status']) : '';
    $ext_ref   = isset($body['external_reference']) ? (string) $body['external_reference'] : '';

    if (!preg_match('/^mp_billing_cycle_(\d+)$/', $ext_ref, $matches)) {
        return array(
            'ok'       => false,
            'status'   => 'ignored',
            'message'  => 'El pago no pertenece al módulo de cobros de vendors.',
            'cycle_id' => 0,
        );
    }

    $cycle_id = absint($matches[1]);
    if ($expected_cycle_id > 0 && $cycle_id !== absint($expected_cycle_id)) {
        return array(
            'ok'       => false,
            'status'   => 'mismatch',
            'message'  => 'El pago no coincide con el ciclo indicado.',
            'cycle_id' => $cycle_id,
        );
    }

    $cycle = mp_billing_db_get_cycle($cycle_id);
    if (!$cycle) {
        return array(
            'ok'       => false,
            'status'   => 'not_found',
            'message'  => 'Ciclo de cobro no encontrado.',
            'cycle_id' => $cycle_id,
        );
    }

    if ($mp_status !== 'approved') {
        return array(
            'ok'       => false,
            'status'   => $mp_status,
            'message'  => 'El pago aún no está aprobado (estado: ' . $mp_status . ').',
            'cycle_id' => $cycle_id,
        );
    }

    $paid_amount = isset($body['transaction_amount']) ? (float) $body['transaction_amount'] : 0.0;
    if ($paid_amount + 0.01 < (float) $cycle->total_amount) {
        return array(
            'ok'       => false,
            'status'   => 'amount_mismatch',
            'message'  => 'El monto aprobado es menor al total del ciclo.',
            'cycle_id' => $cycle_id,
        );
    }

    $result = mp_billing_mark_cycle_paid($cycle_id, 'mercadopago', $payment_id);
    if (is_wp_error($result)) {
        return array(
            'ok'       => false,
            'status'   => 'error',
            'message'  => $result->get_error_message(),
            'cycle_id' => $cycle_id,
        );
    }

    return array(
        'ok'       => true,
        'status'   => 'approved',
        'message'  => 'Pago aprobado y registrado correctamente.',
        'cycle_id' => $cycle_id,
    );
}

/**
 * Registers the Mercado Pago webhook endpoint for vendor billing cycles.
 */
function mp_billing_register_rest_routes() {
    $namespace = mp_billing_get_api_namespace();

    register_rest_route($namespace, '/billing/mp-webhook', array(
        'methods'             => array(WP_REST_Server::CREATABLE, WP_REST_Server::READABLE),
        'callback'            => 'mp_billing_rest_mp_webhook',
        'permission_callback' => '__return_true',
    ));
}
add_action('rest_api_init', 'mp_billing_register_rest_routes');

/**
 * Handles incoming Mercado Pago IPN/webhook notifications authoritatively.
 */
function mp_billing_rest_mp_webhook($request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
        $params = array();
    }

    $topic = '';
    if (!empty($params['type'])) {
        $topic = sanitize_key((string) $params['type']);
    } elseif ($request->get_param('type')) {
        $topic = sanitize_key((string) $request->get_param('type'));
    } elseif ($request->get_param('topic')) {
        $topic = sanitize_key((string) $request->get_param('topic'));
    }

    $payment_id = '';
    if (!empty($params['data']['id'])) {
        $payment_id = (string) $params['data']['id'];
    } elseif ($request->get_param('data_id')) {
        $payment_id = (string) $request->get_param('data_id');
    } elseif ($request->get_param('id')) {
        $payment_id = (string) $request->get_param('id');
    }

    if ($topic !== '' && $topic !== 'payment') {
        return new WP_REST_Response(array('ok' => true, 'ignored' => $topic), 200);
    }

    if ($payment_id === '') {
        return new WP_REST_Response(array('ok' => true, 'ignored' => 'missing_payment_id'), 200);
    }

    $result = mp_billing_verify_and_apply_mp_payment($payment_id);
    return new WP_REST_Response($result, 200);
}
