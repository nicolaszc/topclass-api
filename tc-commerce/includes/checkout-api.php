<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $config    = mp_commerce_get_config();
    $namespace = $config['api_namespace'];

    register_rest_route($namespace, '/checkout/pending-confirmations', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_commerce_rest_pending_confirmations',
        'permission_callback' => 'mp_commerce_verify_secret_permission',
    ));

    register_rest_route($namespace, '/checkout/create-order', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_commerce_rest_create_order',
        'permission_callback' => 'mp_commerce_verify_secret_permission',
    ));

    register_rest_route($namespace, '/checkout/confirm-payment', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_commerce_rest_confirm_payment',
        'permission_callback' => 'mp_commerce_verify_secret_permission',
    ));

    register_rest_route($namespace, '/checkout/order-status', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_commerce_rest_order_status',
        'permission_callback' => 'mp_commerce_verify_secret_permission',
    ));
});

/**
 * Finds completed service orders for an email where customer V°B° is still pending
 * AND either the provider confirmed the service OR vb_gate_hours have elapsed.
 *
 * @param string $email Customer billing email.
 * @return array<int, array<string, mixed>>
 */
function mp_commerce_find_pending_confirmations_for_email($email) {
    $clean_email = sanitize_email(strtolower(trim((string) $email)));
    if ($clean_email === '' || !function_exists('wc_get_orders')) {
        return array();
    }

    $config    = mp_commerce_get_config();
    $threshold = $config['vb_gate_hours'] * HOUR_IN_SECONDS;
    $now       = time();

    $orders = wc_get_orders(array(
        'status'        => array('completed'),
        'billing_email' => $clean_email,
        'limit'         => 20,
        'orderby'       => 'date',
        'order'         => 'DESC',
        'meta_query'    => array(
            array(
                'key'     => '_mp_has_service',
                'value'   => '1',
                'compare' => '=',
            ),
            array(
                'key'     => '_mp_vb_customer_status',
                'value'   => 'pending',
                'compare' => '=',
            ),
        ),
    ));

    if (!is_array($orders) || empty($orders)) {
        return array();
    }

    $pending = array();
    foreach ($orders as $order) {
        if (!$order instanceof WC_Order) {
            continue;
        }

        // Extra case-insensitive guard in case DB collation differs.
        if (strtolower((string) $order->get_billing_email()) !== $clean_email) {
            continue;
        }

        $order_id        = (int) $order->get_id();
        $vendor_status   = (string) $order->get_meta('_mp_vb_vendor_status', true);
        $customer_status = (string) $order->get_meta('_mp_vb_customer_status', true);

        if ($customer_status !== 'pending') {
            continue;
        }

        $paid_at_meta = (int) $order->get_meta('_mp_paid_at', true);
        $created_dt   = $order->get_date_created();
        $paid_ts      = $paid_at_meta > 0
            ? $paid_at_meta
            : ($created_dt ? (int) $created_dt->getTimestamp() : 0);

        $is_vendor_done = ($vendor_status === 'confirmed');
        $is_past_grace  = ($paid_ts > 0 && ($now - $paid_ts) >= $threshold);

        if (!$is_vendor_done && !$is_past_grace) {
            continue;
        }

        $provider_name = (string) $order->get_meta('_mp_service_provider_name', true);
        $service_label = (string) $order->get_meta('_mp_service_label', true);

        $pending[] = array(
            'orderId'      => $order_id,
            'orderNumber'  => (string) $order->get_order_number(),
            'paidAt'       => $paid_ts > 0 ? gmdate('c', $paid_ts) : '',
            'providerName' => $provider_name !== '' ? $provider_name : 'Modelo',
            'serviceLabel' => $service_label !== '' ? $service_label : 'Servicio',
            'total'        => (int) round((float) $order->get_total()),
            'token'        => mp_commerce_build_confirm_token($order_id, 'customer'),
        );
    }

    return $pending;
}

/**
 * POST /wp-json/mp/v1/checkout/pending-confirmations
 */
function mp_commerce_rest_pending_confirmations($request) {
    $params = $request->get_json_params();
    if (!is_array($params)) {
        $params = array();
    }

    $email = isset($params['email']) ? sanitize_email((string) $params['email']) : '';
    if ($email === '' || !is_email($email)) {
        return new WP_REST_Response(array(
            'pending' => array(),
        ), 200);
    }

    $pending = mp_commerce_find_pending_confirmations_for_email($email);
    return new WP_REST_Response(array(
        'pending' => $pending,
    ), 200);
}

/**
 * Resolves a single checkout line item authoritatively against WooCommerce.
 * Never trusts client-provided prices.
 *
 * @param array<string, mixed> $raw_item Raw item payload from Next.js.
 * @return array<string, mixed>|WP_Error
 */
function mp_commerce_resolve_checkout_item($raw_item) {
    if (!is_array($raw_item)) {
        return new WP_Error('invalid_item', 'Item inválido.', array('status' => 400));
    }

    $kind         = isset($raw_item['kind']) ? strtolower(trim((string) $raw_item['kind'])) : '';
    $product_id   = isset($raw_item['productId']) ? absint($raw_item['productId']) : 0;
    $variation_id = isset($raw_item['variationId']) ? absint($raw_item['variationId']) : 0;
    $provider_id  = isset($raw_item['providerId']) ? absint($raw_item['providerId']) : 0;
    $option_id    = isset($raw_item['optionId']) ? sanitize_title((string) $raw_item['optionId']) : '';

    if ($kind === 'service') {
        if ($provider_id < 1 && $product_id > 0) {
            $provider_id = absint(get_post_meta($product_id, '_mp_provider_id', true));
        }

        if ($option_id === '') {
            $option_id = '1-hora';
        }

        $wc_product = null;
        if ($variation_id > 0) {
            $candidate = wc_get_product($variation_id);
            if ($candidate instanceof WC_Product_Variation && $candidate->get_status() === 'publish') {
                $wc_product = $candidate;
                if ($product_id < 1) {
                    $product_id = (int) $candidate->get_parent_id();
                }
            }
        }

        if (!$wc_product && $provider_id > 0) {
            $map = get_user_meta($provider_id, '_mp_service_options_map', true);
            if (!is_array($map) || empty($map['variations'][$option_id])) {
                if (function_exists('mp_providers_sync_managed_service_product')) {
                    mp_providers_sync_managed_service_product('user_' . $provider_id);
                    $map = get_user_meta($provider_id, '_mp_service_options_map', true);
                }
            }

            if (is_array($map)) {
                $mapped_product_id   = isset($map['product_id']) ? absint($map['product_id']) : 0;
                $mapped_variation_id = isset($map['variations'][$option_id]) ? absint($map['variations'][$option_id]) : 0;

                if ($mapped_variation_id > 0) {
                    $candidate = wc_get_product($mapped_variation_id);
                    if ($candidate instanceof WC_Product && $candidate->get_status() === 'publish') {
                        $wc_product   = $candidate;
                        $product_id   = $mapped_product_id > 0 ? $mapped_product_id : $product_id;
                        $variation_id = $mapped_variation_id;
                    }
                }
            }
        }

        if (!$wc_product && $product_id > 0) {
            $candidate = wc_get_product($product_id);
            if ($candidate instanceof WC_Product && $candidate->get_status() === 'publish' && !$candidate->is_type('variable')) {
                $wc_product = $candidate;
            }
        }

        if (!$wc_product instanceof WC_Product) {
            return new WP_Error(
                'service_unavailable',
                'La tarifa del servicio seleccionado ya no está disponible.',
                array('status' => 400)
            );
        }

        $unit_price = (int) round((float) $wc_product->get_price());
        if ($unit_price <= 0) {
            return new WP_Error(
                'invalid_service_price',
                'El precio del servicio no es válido.',
                array('status' => 400)
            );
        }

        if ($provider_id < 1) {
            $parent_id   = $wc_product instanceof WC_Product_Variation ? (int) $wc_product->get_parent_id() : (int) $wc_product->get_id();
            $provider_id = absint(get_post_meta($parent_id, '_mp_provider_id', true));
        }

        $provider_name = mp_commerce_get_provider_name($provider_id);
        $rate_label    = $wc_product instanceof WC_Product_Variation
            ? (string) get_post_meta($wc_product->get_id(), '_mp_rate_label', true)
            : '';

        if ($rate_label === '') {
            $rate_label = $option_id === '1-hora' ? '1 hora' : ucwords(str_replace('-', ' ', $option_id));
        }

        $title = $provider_name !== ''
            ? sprintf('Servicio – %s (%s)', $provider_name, $rate_label)
            : sprintf('Servicio (%s)', $rate_label);

        return array(
            'kind'          => 'service',
            'product'       => $wc_product,
            'productId'     => $product_id > 0 ? $product_id : (int) $wc_product->get_id(),
            'variationId'   => $wc_product instanceof WC_Product_Variation ? (int) $wc_product->get_id() : null,
            'providerId'    => $provider_id,
            'providerName'  => $provider_name,
            'serviceLabel'  => $rate_label,
            'title'         => $title,
            'unitPrice'     => $unit_price,
            'quantity'      => 1,
        );
    }

    if ($kind === 'content') {
        if ($product_id < 1) {
            return new WP_Error('invalid_content_product', 'Producto de contenido inválido.', array('status' => 400));
        }

        $wc_product = wc_get_product($product_id);
        if (!$wc_product instanceof WC_Product || $wc_product->get_status() !== 'publish') {
            return new WP_Error('content_unavailable', 'El contenido seleccionado ya no está disponible.', array('status' => 400));
        }

        if (get_post_meta($product_id, '_mp_managed_service_product', true) === '1') {
            return new WP_Error('invalid_content_product', 'El producto no corresponde a contenido digital.', array('status' => 400));
        }

        // Anti-transfer guard: require processed private video before allowing purchase.
        $allow_unprocessed = defined('MP_ALLOW_UNPROCESSED_CONTENT') && MP_ALLOW_UNPROCESSED_CONTENT;
        if (!$allow_unprocessed && function_exists('mp_media_is_product_video_ready') && !mp_media_is_product_video_ready($product_id)) {
            return new WP_Error(
                'content_not_ready',
                'Este contenido aún está procesándose y no está disponible para compra.',
                array('status' => 400)
            );
        }

        $unit_price = (int) round((float) $wc_product->get_price());
        if ($unit_price <= 0) {
            return new WP_Error('invalid_content_price', 'El precio del contenido no es válido.', array('status' => 400));
        }

        return array(
            'kind'         => 'content',
            'product'      => $wc_product,
            'productId'    => (int) $wc_product->get_id(),
            'variationId'  => null,
            'providerId'   => $provider_id > 0 ? $provider_id : (int) get_post_field('post_author', $product_id),
            'providerName' => '',
            'serviceLabel' => '',
            'title'        => html_entity_decode((string) $wc_product->get_name(), ENT_QUOTES, 'UTF-8'),
            'unitPrice'    => $unit_price,
            'quantity'     => 1,
        );
    }

    return new WP_Error('invalid_item_kind', 'Tipo de item no soportado.', array('status' => 400));
}

/**
 * POST /wp-json/mp/v1/checkout/create-order
 */
function mp_commerce_rest_create_order($request) {
    if (!function_exists('wc_create_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce no está activo.', array('status' => 500));
    }

    $params = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_payload', 'Payload inválido.', array('status' => 400));
    }

    $email      = isset($params['email']) ? sanitize_email(strtolower(trim((string) $params['email']))) : '';
    $first_name = isset($params['firstName']) ? sanitize_text_field((string) $params['firstName']) : '';
    $last_name  = isset($params['lastName']) ? sanitize_text_field((string) $params['lastName']) : '';
    $phone      = isset($params['phone']) ? sanitize_text_field((string) $params['phone']) : '';
    $raw_items  = isset($params['items']) && is_array($params['items']) ? $params['items'] : array();
    $origin_url = mp_commerce_resolve_origin_url(isset($params['originUrl']) ? (string) $params['originUrl'] : '');

    if ($email === '' || !is_email($email)) {
        return new WP_Error('invalid_email', 'Ingresa un correo electrónico válido.', array('status' => 400));
    }

    $name_len = function_exists('mb_strlen') ? mb_strlen($first_name) : strlen($first_name);
    if ($name_len < 2 || $name_len > 80) {
        return new WP_Error('invalid_name', 'Ingresa tu nombre (entre 2 y 80 caracteres).', array('status' => 400));
    }

    if (empty($raw_items)) {
        return new WP_Error('empty_cart', 'Tu carrito está vacío.', array('status' => 400));
    }

    // Server-side enforcement of Pending Service V°B° gate.
    $pending_confirmations = mp_commerce_find_pending_confirmations_for_email($email);
    if (!empty($pending_confirmations)) {
        return new WP_REST_Response(array(
            'code'    => 'pending_service_confirmation',
            'message' => 'Tienes un servicio anterior pendiente de confirmación antes de realizar una nueva compra.',
            'pending' => $pending_confirmations,
        ), 409);
    }

    $resolved_items        = array();
    $has_service           = false;
    $has_content           = false;
    $service_provider_id   = 0;
    $service_provider_name = '';
    $service_label         = '';

    foreach ($raw_items as $raw_item) {
        $resolved = mp_commerce_resolve_checkout_item($raw_item);
        if (is_wp_error($resolved)) {
            return $resolved;
        }

        $resolved_items[] = $resolved;
        if ($resolved['kind'] === 'service') {
            $has_service           = true;
            $service_provider_id   = (int) $resolved['providerId'];
            $service_provider_name = (string) $resolved['providerName'];
            $service_label         = (string) $resolved['serviceLabel'];
        } else {
            $has_content = true;
        }
    }

    // Link existing user or auto-create customer account.
    $customer_id          = 0;
    $auto_created_account = false;
    $existing_user        = get_user_by('email', $email);

    if ($existing_user instanceof WP_User) {
        $customer_id = (int) $existing_user->ID;
    } elseif (function_exists('wc_create_new_customer')) {
        $generated_pass = wp_generate_password(20, true, true);
        $new_user_id    = wc_create_new_customer($email, '', $generated_pass, array(
            'first_name' => $first_name,
            'last_name'  => $last_name,
        ));
        if (!is_wp_error($new_user_id) && absint($new_user_id) > 0) {
            $customer_id          = absint($new_user_id);
            $auto_created_account = true;
            do_action('mp_commerce_customer_registered', $customer_id, 'checkout_auto');
        }
    }

    $order = wc_create_order(array(
        'status'      => 'pending',
        'customer_id' => $customer_id,
    ));

    if (is_wp_error($order) || !$order instanceof WC_Order) {
        return new WP_Error('order_create_failed', 'No se pudo crear la orden.', array('status' => 500));
    }

    $order->set_currency('CLP');
    $order->set_billing_first_name($first_name);
    $order->set_billing_last_name($last_name);
    $order->set_billing_email($email);
    if ($phone !== '') {
        $order->set_billing_phone($phone);
    }

    $response_items = array();
    foreach ($resolved_items as $item) {
        /** @var WC_Product $wc_product */
        $wc_product = $item['product'];
        $item_id    = $order->add_product($wc_product, 1, array(
            'subtotal' => $item['unitPrice'],
            'total'    => $item['unitPrice'],
        ));

        if ($item_id && function_exists('wc_add_order_item_meta')) {
            wc_add_order_item_meta($item_id, '_mp_item_kind', $item['kind']);
            if (!empty($item['providerId'])) {
                wc_add_order_item_meta($item_id, '_mp_item_provider_id', (int) $item['providerId']);
            }
        }

        $response_items[] = array(
            'productId'   => (int) $item['productId'],
            'variationId' => $item['variationId'] ? (int) $item['variationId'] : null,
            'title'       => (string) $item['title'],
            'quantity'    => 1,
            'unitPrice'   => (int) $item['unitPrice'],
            'kind'        => (string) $item['kind'],
        );
    }

    $order->calculate_totals();

    $order->update_meta_data('_mp_has_service', $has_service ? '1' : '0');
    $order->update_meta_data('_mp_has_content', $has_content ? '1' : '0');
    $order->update_meta_data('_mp_checkout_origin', $origin_url);
    $order->update_meta_data('_mp_auto_created_customer', $auto_created_account ? '1' : '0');

    if ($has_service) {
        $order->update_meta_data('_mp_service_provider_id', $service_provider_id);
        $order->update_meta_data('_mp_service_provider_name', $service_provider_name);
        $order->update_meta_data('_mp_service_label', $service_label);
        $order->update_meta_data('_mp_vb_vendor_status', 'pending');
        $order->update_meta_data('_mp_vb_customer_status', 'pending');
        try {
            $customer_secret = bin2hex(random_bytes(24));
            $vendor_secret   = bin2hex(random_bytes(24));
        } catch (Exception $e) {
            $customer_secret = wp_generate_password(48, false, false);
            $vendor_secret   = wp_generate_password(48, false, false);
        }
        $order->update_meta_data('_mp_vb_customer_secret', $customer_secret);
        $order->update_meta_data('_mp_vb_vendor_secret', $vendor_secret);
    }

    $order->save();

    $total = (int) round((float) $order->get_total());
    if ($total <= 0) {
        $order->delete(true);
        return new WP_Error('invalid_total', 'El total de la orden no es válido.', array('status' => 400));
    }

    $full_customer_name = trim($first_name . ' ' . $last_name);

    return new WP_REST_Response(array(
        'orderId'     => (int) $order->get_id(),
        'orderNumber' => (string) $order->get_order_number(),
        'orderKey'    => (string) $order->get_order_key(),
        'total'       => $total,
        'currency'    => 'CLP',
        'items'       => $response_items,
        'customer'    => array(
            'email' => $email,
            'name'  => $full_customer_name,
        ),
    ), 201);
}

/**
 * POST /wp-json/mp/v1/checkout/confirm-payment
 */
function mp_commerce_rest_confirm_payment($request) {
    if (!function_exists('wc_get_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce no está activo.', array('status' => 500));
    }

    $params = $request->get_json_params();
    if (!is_array($params)) {
        return new WP_Error('invalid_payload', 'Payload inválido.', array('status' => 400));
    }

    $order_id          = isset($params['orderId']) ? absint($params['orderId']) : 0;
    $payment_id        = isset($params['paymentId']) ? sanitize_text_field((string) $params['paymentId']) : '';
    $status            = isset($params['status']) ? strtolower(trim((string) $params['status'])) : '';
    $amount            = isset($params['amount']) ? (int) round((float) $params['amount']) : 0;
    $payment_method    = isset($params['paymentMethod']) ? sanitize_text_field((string) $params['paymentMethod']) : 'mercadopago';
    $raw_status_detail = isset($params['rawStatusDetail']) ? sanitize_text_field((string) $params['rawStatusDetail']) : '';

    if ($order_id < 1 || $payment_id === '') {
        return new WP_Error('missing_fields', 'Faltan datos de pago.', array('status' => 400));
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order) {
        return new WP_Error('order_not_found', 'Orden no encontrada.', array('status' => 404));
    }

    // Idempotency guard for repeated Mercado Pago webhooks.
    if ($order->has_status('completed') && (string) $order->get_transaction_id() === $payment_id) {
        return new WP_REST_Response(array(
            'ok'               => true,
            'alreadyCompleted' => true,
            'orderId'          => $order_id,
            'status'           => 'completed',
        ), 200);
    }

    if ($status !== 'approved') {
        return new WP_Error('payment_not_approved', 'El pago no está aprobado.', array('status' => 400));
    }

    $expected_total = (int) round((float) $order->get_total());
    if ($amount !== $expected_total) {
        $order->add_order_note(sprintf(
            'Alerta de seguridad: pago Mercado Pago %s recibido por monto %s distinto al total %s.',
            $payment_id,
            mp_commerce_format_clp($amount),
            mp_commerce_format_clp($expected_total)
        ));
        $order->save();
        return new WP_Error('amount_mismatch', 'El monto pagado no coincide con el total de la orden.', array('status' => 400));
    }

    $order->set_payment_method('mercadopago');
    $order->set_payment_method_title('Mercado Pago');
    $order->set_transaction_id($payment_id);
    $order->update_meta_data('_mp_mp_payment_id', $payment_id);
    $order->update_meta_data('_mp_mp_payment_method', $payment_method);
    if ($raw_status_detail !== '') {
        $order->update_meta_data('_mp_mp_status_detail', $raw_status_detail);
    }
    $order->update_meta_data('_mp_paid_at', time());

    // Generate single-use 24h onboarding token for auto-created customers buying paid content.
    if (
        $order->get_meta('_mp_has_content', true) === '1'
        && $order->get_meta('_mp_auto_created_customer', true) === '1'
        && (string) $order->get_meta('_mp_onboarding_token', true) === ''
    ) {
        try {
            $onboarding_token = bin2hex(random_bytes(24));
        } catch (Exception $e) {
            $onboarding_token = wp_generate_password(48, false, false);
        }
        $order->update_meta_data('_mp_onboarding_token', $onboarding_token);
        $order->update_meta_data('_mp_onboarding_expires', time() + DAY_IN_SECONDS);
    }

    $order->save();

    $order->payment_complete($payment_id);
    $order->update_status(
        'completed',
        sprintf('Pago aprobado por Mercado Pago (ID: %s, método: %s).', $payment_id, $payment_method)
    );

    /**
     * Triggered once an order is confirmed and marked completed via Mercado Pago.
     *
     * @param WC_Order $order Paid WooCommerce order.
     */
    do_action('mp_commerce_order_paid', $order);

    return new WP_REST_Response(array(
        'ok'      => true,
        'orderId' => $order_id,
        'status'  => 'completed',
    ), 200);
}

/**
 * GET /wp-json/mp/v1/checkout/order-status?order_id=...&order_key=...
 */
function mp_commerce_rest_order_status($request) {
    if (!function_exists('wc_get_order')) {
        return new WP_Error('woocommerce_missing', 'WooCommerce no está activo.', array('status' => 500));
    }

    $order_id  = absint($request->get_param('order_id'));
    $order_key = (string) $request->get_param('order_key');

    if ($order_id < 1 || $order_key === '') {
        return new WP_Error('missing_params', 'Faltan parámetros de orden.', array('status' => 400));
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order || !hash_equals((string) $order->get_order_key(), $order_key)) {
        return new WP_Error('order_not_found', 'Orden no encontrada.', array('status' => 404));
    }

    $status      = (string) $order->get_status();
    $is_paid     = $order->is_paid() || $status === 'completed';
    $has_service = $order->get_meta('_mp_has_service', true) === '1';
    $has_content = $order->get_meta('_mp_has_content', true) === '1';

    $items = array();
    foreach ($order->get_items() as $order_item) {
        if (!$order_item instanceof WC_Order_Item_Product) {
            continue;
        }
        $kind    = (string) $order_item->get_meta('_mp_item_kind', true);
        $items[] = array(
            'title'     => (string) $order_item->get_name(),
            'quantity'  => (int) $order_item->get_quantity(),
            'unitPrice' => (int) round((float) $order_item->get_total()),
            'kind'      => $kind === 'service' ? 'service' : 'content',
        );
    }

    $content_ids = function_exists('mp_commerce_get_order_content_product_ids')
        ? mp_commerce_get_order_content_product_ids($order)
        : array();
    $auto_created     = $order->get_meta('_mp_auto_created_customer', true) === '1';
    $onboarding_token = null;
    if ($is_paid && $has_content && $auto_created) {
        $stored_tok = (string) $order->get_meta('_mp_onboarding_token', true);
        $tok_exp    = (int) $order->get_meta('_mp_onboarding_expires', true);
        $tok_used   = $order->get_meta('_mp_onboarding_used', true) === '1';
        if ($stored_tok !== '' && !$tok_used && ($tok_exp === 0 || time() <= $tok_exp)) {
            $onboarding_token = $stored_tok;
        }
    }

    $payload = array(
        'orderId'             => (int) $order->get_id(),
        'orderNumber'         => (string) $order->get_order_number(),
        'status'              => $status,
        'isPaid'              => $is_paid,
        'total'               => (int) round((float) $order->get_total()),
        'currency'            => (string) $order->get_currency(),
        'hasService'          => $has_service,
        'hasContent'          => $has_content,
        'providerName'        => (string) $order->get_meta('_mp_service_provider_name', true),
        'serviceLabel'        => (string) $order->get_meta('_mp_service_label', true),
        'customerEmail'       => (string) $order->get_billing_email(),
        'contentProductIds'   => $content_ids,
        'autoCreatedCustomer' => $auto_created,
        'onboardingToken'     => $onboarding_token,
        'items'               => $items,
    );

    if ($has_service && $is_paid && function_exists('mp_commerce_get_confirm_url')) {
        $origin                       = (string) $order->get_meta('_mp_checkout_origin', true);
        $payload['customerConfirmUrl'] = mp_commerce_get_confirm_url($order_id, 'customer', $origin);
    }

    return new WP_REST_Response($payload, 200);
}
