<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $config    = mp_commerce_get_config();
    $namespace = $config['api_namespace'];

    $routes = array(
        '/auth/login'       => 'mp_commerce_rest_auth_login',
        '/auth/register'    => 'mp_commerce_rest_auth_register',
        '/auth/claim-order' => 'mp_commerce_rest_auth_claim_order',
        '/auth/me'          => 'mp_commerce_rest_auth_me',
        '/auth/profile'     => 'mp_commerce_rest_auth_profile',
        '/auth/password'    => 'mp_commerce_rest_auth_password',
        '/auth/my-content'  => 'mp_commerce_rest_auth_my_content',
        '/auth/my-orders'   => 'mp_commerce_rest_auth_my_orders',
    );

    foreach ($routes as $path => $callback) {
        register_rest_route($namespace, $path, array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => $callback,
            'permission_callback' => 'mp_commerce_verify_secret_permission',
        ));
    }
});

/**
 * Formats a WP_User into a safe frontend payload (no password hash or internal meta).
 *
 * @param WP_User $user User instance.
 * @return array<string, mixed>
 */
function mp_commerce_format_user_payload($user) {
    $user_id   = (int) $user->ID;
    $roles     = is_array($user->roles) ? array_values($user->roles) : array();
    $is_admin  = user_can($user, 'manage_options');
    $is_staff  = !$is_admin && (
        user_can($user, 'mp_manage_messaging')
        || user_can($user, 'mp_manage_billing')
        || user_can($user, 'mp_manage_payouts')
        || user_can($user, 'mp_manage_campaigns')
        || user_can($user, 'mp_view_platform_readonly')
    );
    $vendor_id = absint(get_user_meta($user_id, '_wcpv_active_vendor', true));
    $is_vendor = ($vendor_id > 0 || in_array('wc_product_vendors_admin_vendor', $roles, true));

    $first = trim((string) get_user_meta($user_id, 'first_name', true));
    $last  = trim((string) get_user_meta($user_id, 'last_name', true));
    $phone = trim((string) get_user_meta($user_id, 'billing_phone', true));

    $display = trim($first . ' ' . $last);
    if ($display === '') {
        $display = trim((string) $user->display_name);
    }

    $wp_admin_url = null;
    if ($is_admin || $is_staff) {
        $wp_admin_url = admin_url();
    } elseif ($is_vendor) {
        $wp_admin_url = admin_url('profile.php');
    }

    return array(
        'id'          => $user_id,
        'email'       => (string) $user->user_email,
        'firstName'   => $first,
        'lastName'    => $last,
        'displayName' => $display !== '' ? $display : (string) $user->user_login,
        'phone'       => $phone,
        'roles'       => $roles,
        'isAdmin'     => $is_admin,
        'isVendor'    => $is_vendor,
        'wpAdminUrl'  => $wp_admin_url,
    );
}

/**
 * Collects unique content product IDs contained in a WooCommerce order.
 *
 * @param WC_Order $order Order instance.
 * @return array<int, int>
 */
function mp_commerce_get_order_content_product_ids($order) {
    if (!$order instanceof WC_Order) {
        return array();
    }

    $ids = array();
    foreach ($order->get_items() as $item) {
        if (!$item instanceof WC_Order_Item_Product) {
            continue;
        }
        $pid  = absint($item->get_product_id());
        $kind = (string) $item->get_meta('_mp_item_kind', true);
        if ($pid < 1 || $kind === 'service') {
            continue;
        }
        if (get_post_meta($pid, '_mp_managed_service_product', true) === '1') {
            continue;
        }
        if (!in_array($pid, $ids, true)) {
            $ids[] = $pid;
        }
    }

    return $ids;
}

/**
 * POST /wp-json/mp/v1/auth/login
 */
function mp_commerce_rest_auth_login($request) {
    $params   = $request->get_json_params();
    $login    = isset($params['email']) ? trim((string) $params['email']) : '';
    $password = isset($params['password']) ? (string) $params['password'] : '';

    if ($login === '' || $password === '') {
        return new WP_Error('missing_credentials', 'Ingresa tu correo y contraseña.', array('status' => 400));
    }

    $lookup = is_email($login) ? get_user_by('email', sanitize_email($login)) : get_user_by('login', $login);
    $username = $lookup instanceof WP_User ? $lookup->user_login : $login;

    $authenticated = wp_authenticate($username, $password);
    if (is_wp_error($authenticated) || !$authenticated instanceof WP_User) {
        return new WP_Error('invalid_credentials', 'Correo o contraseña incorrectos.', array('status' => 401));
    }

    $user_payload = mp_commerce_format_user_payload($authenticated);
    $response     = array(
        'user' => $user_payload,
    );

    if (!empty($user_payload['wpAdminUrl']) && function_exists('mp_site_create_wp_sso_url')) {
        $response['wpSsoUrl'] = mp_site_create_wp_sso_url($authenticated->ID, $user_payload['wpAdminUrl']);
    }

    return new WP_REST_Response($response, 200);
}

/**
 * POST /wp-json/mp/v1/auth/register
 */
function mp_commerce_rest_auth_register($request) {
    $params     = $request->get_json_params();
    $email      = isset($params['email']) ? sanitize_email(strtolower(trim((string) $params['email']))) : '';
    $password   = isset($params['password']) ? (string) $params['password'] : '';
    $first_name = isset($params['firstName']) ? sanitize_text_field((string) $params['firstName']) : '';
    $last_name  = isset($params['lastName']) ? sanitize_text_field((string) $params['lastName']) : '';

    if ($email === '' || !is_email($email)) {
        return new WP_Error('invalid_email', 'Ingresa un correo electrónico válido.', array('status' => 400));
    }

    $name_len = function_exists('mb_strlen') ? mb_strlen($first_name) : strlen($first_name);
    if ($name_len < 2 || $name_len > 80) {
        return new WP_Error('invalid_name', 'Ingresa tu nombre (mínimo 2 caracteres).', array('status' => 400));
    }

    if (strlen($password) < 8) {
        return new WP_Error('weak_password', 'La contraseña debe tener al menos 8 caracteres.', array('status' => 400));
    }

    if (email_exists($email)) {
        return new WP_Error('email_exists', 'Este correo ya tiene una cuenta. Inicia sesión con tu contraseña.', array('status' => 409));
    }

    if (function_exists('wc_create_new_customer')) {
        $user_id = wc_create_new_customer($email, '', $password, array(
            'first_name' => $first_name,
            'last_name'  => $last_name,
        ));
    } else {
        $user_id = wp_insert_user(array(
            'user_login'   => $email,
            'user_email'   => $email,
            'user_pass'    => $password,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => trim($first_name . ' ' . $last_name),
            'role'         => 'customer',
        ));
    }

    if (is_wp_error($user_id) || absint($user_id) < 1) {
        return new WP_Error(
            'register_failed',
            is_wp_error($user_id) ? $user_id->get_error_message() : 'No se pudo crear tu cuenta.',
            array('status' => 500)
        );
    }

    $user = get_user_by('id', absint($user_id));
    if (!$user instanceof WP_User) {
        return new WP_Error('register_failed', 'No se pudo cargar la cuenta creada.', array('status' => 500));
    }

    update_user_meta($user->ID, 'billing_first_name', $first_name);
    update_user_meta($user->ID, 'billing_last_name', $last_name);
    update_user_meta($user->ID, 'billing_email', $email);

    do_action('mp_commerce_customer_registered', $user->ID, 'register_form');

    return new WP_REST_Response(array(
        'user' => mp_commerce_format_user_payload($user),
    ), 201);
}

/**
 * POST /wp-json/mp/v1/auth/claim-order
 * Exchanges a single-use first-purchase onboarding token for an active session
 * requiring the user to pick their permanent password.
 */
function mp_commerce_rest_auth_claim_order($request) {
    $params    = $request->get_json_params();
    $order_id  = isset($params['orderId']) ? absint($params['orderId']) : 0;
    $order_key = isset($params['orderKey']) ? (string) $params['orderKey'] : '';
    $token     = isset($params['token']) ? trim((string) $params['token']) : '';

    if ($order_id < 1 || $order_key === '' || $token === '') {
        return new WP_Error('missing_params', 'Enlace de activación incompleto.', array('status' => 400));
    }

    $order = wc_get_order($order_id);
    if (!$order instanceof WC_Order || !hash_equals((string) $order->get_order_key(), $order_key)) {
        return new WP_Error('order_not_found', 'Orden inválida.', array('status' => 404));
    }

    if (!$order->is_paid() && !$order->has_status('completed')) {
        return new WP_Error('order_unpaid', 'Esta orden aún no está pagada.', array('status' => 403));
    }

    $stored_token = (string) $order->get_meta('_mp_onboarding_token', true);
    $expires      = (int) $order->get_meta('_mp_onboarding_expires', true);
    $used         = $order->get_meta('_mp_onboarding_used', true) === '1';

    if ($stored_token === '' || $used || ($expires > 0 && time() > $expires) || !hash_equals($stored_token, $token)) {
        return new WP_Error(
            'invalid_token',
            'Este enlace de primer acceso ya fue utilizado o expiró. Inicia sesión con tu correo.',
            array('status' => 403)
        );
    }

    $user_id = (int) $order->get_customer_id();
    $user    = $user_id > 0 ? get_user_by('id', $user_id) : false;
    if (!$user instanceof WP_User) {
        $email = sanitize_email((string) $order->get_billing_email());
        $user  = $email !== '' ? get_user_by('email', $email) : false;
    }

    if (!$user instanceof WP_User) {
        return new WP_Error('user_not_found', 'No se encontró la cuenta asociada a la compra.', array('status' => 404));
    }

    $order->update_meta_data('_mp_onboarding_used', '1');
    $order->save();

    return new WP_REST_Response(array(
        'user'               => mp_commerce_format_user_payload($user),
        'needsPasswordSetup' => true,
        'contentProductIds'  => mp_commerce_get_order_content_product_ids($order),
    ), 200);
}

/**
 * POST /wp-json/mp/v1/auth/me
 */
function mp_commerce_rest_auth_me($request) {
    $params  = $request->get_json_params();
    $user_id = isset($params['userId']) ? absint($params['userId']) : 0;
    $user    = $user_id > 0 ? get_user_by('id', $user_id) : false;

    if (!$user instanceof WP_User) {
        return new WP_Error('user_not_found', 'Usuario no encontrado.', array('status' => 404));
    }

    return new WP_REST_Response(array(
        'user' => mp_commerce_format_user_payload($user),
    ), 200);
}

/**
 * POST /wp-json/mp/v1/auth/profile
 */
function mp_commerce_rest_auth_profile($request) {
    $params     = $request->get_json_params();
    $user_id    = isset($params['userId']) ? absint($params['userId']) : 0;
    $first_name = isset($params['firstName']) ? sanitize_text_field((string) $params['firstName']) : '';
    $last_name  = isset($params['lastName']) ? sanitize_text_field((string) $params['lastName']) : '';
    $phone      = isset($params['phone']) ? sanitize_text_field((string) $params['phone']) : '';

    $user = $user_id > 0 ? get_user_by('id', $user_id) : false;
    if (!$user instanceof WP_User) {
        return new WP_Error('user_not_found', 'Usuario no encontrado.', array('status' => 404));
    }

    $name_len = function_exists('mb_strlen') ? mb_strlen($first_name) : strlen($first_name);
    if ($name_len < 2 || $name_len > 80) {
        return new WP_Error('invalid_name', 'Ingresa tu nombre (mínimo 2 caracteres).', array('status' => 400));
    }

    $display_name = trim($first_name . ' ' . $last_name);
    wp_update_user(array(
        'ID'           => $user_id,
        'first_name'   => $first_name,
        'last_name'    => $last_name,
        'display_name' => $display_name,
    ));

    update_user_meta($user_id, 'billing_first_name', $first_name);
    update_user_meta($user_id, 'billing_last_name', $last_name);
    update_user_meta($user_id, 'billing_phone', $phone);

    $refreshed = get_user_by('id', $user_id);
    return new WP_REST_Response(array(
        'user' => mp_commerce_format_user_payload($refreshed instanceof WP_User ? $refreshed : $user),
    ), 200);
}

/**
 * POST /wp-json/mp/v1/auth/password
 */
function mp_commerce_rest_auth_password($request) {
    $params           = $request->get_json_params();
    $user_id          = isset($params['userId']) ? absint($params['userId']) : 0;
    $current_password = isset($params['currentPassword']) ? (string) $params['currentPassword'] : '';
    $new_password     = isset($params['newPassword']) ? (string) $params['newPassword'] : '';
    $from_onboarding  = !empty($params['fromOnboarding']);

    $user = $user_id > 0 ? get_user_by('id', $user_id) : false;
    if (!$user instanceof WP_User) {
        return new WP_Error('user_not_found', 'Usuario no encontrado.', array('status' => 404));
    }

    if (strlen($new_password) < 8) {
        return new WP_Error('weak_password', 'La nueva contraseña debe tener al menos 8 caracteres.', array('status' => 400));
    }

    if (!$from_onboarding) {
        if ($current_password === '' || !wp_check_password($current_password, $user->user_pass, $user_id)) {
            return new WP_Error('wrong_password', 'Tu contraseña actual no es correcta.', array('status' => 403));
        }
    }

    wp_set_password($new_password, $user_id);

    return new WP_REST_Response(array(
        'ok' => true,
    ), 200);
}

/**
 * Fetches orders belonging to a user by customer_id or billing_email (deduplicated).
 *
 * @param WP_User $user  User instance.
 * @param array   $args  Optional wc_get_orders overrides.
 * @return array<int, WC_Order>
 */
function mp_commerce_get_orders_for_user($user, $args = array()) {
    if (!$user instanceof WP_User || !function_exists('wc_get_orders')) {
        return array();
    }

    $base = array_merge(array(
        'limit'   => 50,
        'orderby' => 'date',
        'order'   => 'DESC',
    ), $args);

    $by_id    = wc_get_orders(array_merge($base, array('customer_id' => (int) $user->ID)));
    $by_email = wc_get_orders(array_merge($base, array('billing_email' => strtolower((string) $user->user_email))));

    $map = array();
    foreach (array_merge(is_array($by_id) ? $by_id : array(), is_array($by_email) ? $by_email : array()) as $order) {
        if ($order instanceof WC_Order) {
            $map[(int) $order->get_id()] = $order;
        }
    }

    krsort($map);
    return array_values($map);
}

/**
 * POST /wp-json/mp/v1/auth/my-content
 */
function mp_commerce_rest_auth_my_content($request) {
    $params  = $request->get_json_params();
    $user_id = isset($params['userId']) ? absint($params['userId']) : 0;
    $user    = $user_id > 0 ? get_user_by('id', $user_id) : false;

    if (!$user instanceof WP_User) {
        return new WP_Error('user_not_found', 'Usuario no encontrado.', array('status' => 404));
    }

    $orders = mp_commerce_get_orders_for_user($user, array(
        'status' => array('completed'),
    ));

    $seen  = array();
    $items = array();

    foreach ($orders as $order) {
        $order_id    = (int) $order->get_id();
        $order_num   = (string) $order->get_order_number();
        $created_dt  = $order->get_date_created();
        $paid_at     = (int) $order->get_meta('_mp_paid_at', true);
        $purchased   = $paid_at > 0 ? gmdate('c', $paid_at) : ($created_dt ? gmdate('c', $created_dt->getTimestamp()) : '');

        foreach (mp_commerce_get_order_content_product_ids($order) as $pid) {
            if (isset($seen[$pid])) {
                continue;
            }
            $seen[$pid] = true;

            $post = get_post($pid);
            if (!$post instanceof WP_Post) {
                continue;
            }

            $creator = function_exists('mp_media_get_product_creator')
                ? mp_media_get_product_creator($pid)
                : array('name' => 'Creadora', 'slug' => '');

            $thumb_id  = get_post_thumbnail_id($pid);
            $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'card-thumb') : null;
            if (!$thumb_url && $thumb_id) {
                $thumb_url = wp_get_attachment_image_url($thumb_id, 'medium');
            }

            $duration_ms = absint(get_post_meta($pid, '_mp_video_duration_ms', true));
            if (!$duration_ms) {
                $duration_ms = absint(get_post_meta($pid, '_topclass_video_duration_ms', true));
            }
            $duration_label = null;
            if ($duration_ms > 0) {
                $sec            = (int) round($duration_ms / 1000);
                $duration_label = floor($sec / 60) . ':' . str_pad((string) ($sec % 60), 2, '0', STR_PAD_LEFT);
            }

            $items[] = array(
                'productId'   => $pid,
                'title'       => html_entity_decode((string) get_the_title($pid), ENT_QUOTES, 'UTF-8'),
                'authorName'  => (string) $creator['name'],
                'authorSlug'  => (string) $creator['slug'],
                'thumb'       => $thumb_url ? esc_url_raw($thumb_url) : null,
                'duration'    => $duration_label,
                'purchasedAt' => $purchased,
                'orderId'     => $order_id,
                'orderNumber' => $order_num,
            );
        }
    }

    return new WP_REST_Response(array(
        'items' => $items,
    ), 200);
}

/**
 * POST /wp-json/mp/v1/auth/my-orders
 */
function mp_commerce_rest_auth_my_orders($request) {
    $params  = $request->get_json_params();
    $user_id = isset($params['userId']) ? absint($params['userId']) : 0;
    $user    = $user_id > 0 ? get_user_by('id', $user_id) : false;

    if (!$user instanceof WP_User) {
        return new WP_Error('user_not_found', 'Usuario no encontrado.', array('status' => 404));
    }

    $orders  = mp_commerce_get_orders_for_user($user);
    $payload = array();

    foreach ($orders as $order) {
        $order_id    = (int) $order->get_id();
        $status      = (string) $order->get_status();
        $is_paid     = $order->is_paid() || $status === 'completed';
        $has_service = $order->get_meta('_mp_has_service', true) === '1';
        $has_content = $order->get_meta('_mp_has_content', true) === '1';
        $created_dt  = $order->get_date_created();

        $vb_status = '';
        $confirm_url = null;
        if ($has_service && $is_paid) {
            $vb_status = (string) $order->get_meta('_mp_vb_customer_status', true);
            if ($vb_status === '') {
                $vb_status = 'pending';
            }
            if ($vb_status === 'pending' && function_exists('mp_commerce_get_confirm_url')) {
                $origin      = (string) $order->get_meta('_mp_checkout_origin', true);
                $confirm_url = mp_commerce_get_confirm_url($order_id, 'customer', $origin);
            }
        }

        $items = array();
        foreach ($order->get_items() as $order_item) {
            if (!$order_item instanceof WC_Order_Item_Product) {
                continue;
            }
            $kind    = (string) $order_item->get_meta('_mp_item_kind', true);
            $items[] = array(
                'productId' => (int) $order_item->get_product_id(),
                'title'     => (string) $order_item->get_name(),
                'unitPrice' => (int) round((float) $order_item->get_total()),
                'kind'      => $kind === 'service' ? 'service' : 'content',
            );
        }

        $payload[] = array(
            'orderId'          => $order_id,
            'orderNumber'      => (string) $order->get_order_number(),
            'status'           => $status,
            'isPaid'           => $is_paid,
            'createdAt'        => $created_dt ? gmdate('c', $created_dt->getTimestamp()) : '',
            'total'            => (int) round((float) $order->get_total()),
            'currency'         => (string) $order->get_currency(),
            'hasService'       => $has_service,
            'hasContent'       => $has_content,
            'providerName'     => (string) $order->get_meta('_mp_service_provider_name', true),
            'serviceLabel'     => (string) $order->get_meta('_mp_service_label', true),
            'customerVbStatus' => $vb_status !== '' ? $vb_status : null,
            'confirmUrl'       => $confirm_url,
            'items'            => $items,
        );
    }

    return new WP_REST_Response(array(
        'orders' => $payload,
    ), 200);
}
