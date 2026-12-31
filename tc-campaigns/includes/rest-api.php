<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers REST API endpoints for onboarding landing, paid campaign opt-in, and optional external outreach bots.
 */
function mp_campaigns_register_rest_routes() {
    $ns = mp_campaigns_get_api_namespace();

    $post_routes = array(
        '/campaigns/invite/validate' => 'mp_campaigns_rest_invite_validate',
        '/campaigns/invite/accept'   => 'mp_campaigns_rest_invite_accept',
        '/campaigns/optin/validate'  => 'mp_campaigns_rest_optin_validate',
        '/campaigns/optin/respond'   => 'mp_campaigns_rest_optin_respond',
        '/campaigns/outreach-ack'    => 'mp_campaigns_rest_outreach_ack',
    );

    foreach ($post_routes as $route => $cb) {
        register_rest_route($ns, $route, array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => $cb,
            'permission_callback' => 'mp_campaigns_verify_secret_permission',
        ));
    }

    register_rest_route($ns, '/campaigns/outreach-queue', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_campaigns_rest_outreach_queue',
        'permission_callback' => 'mp_campaigns_verify_secret_permission',
    ));

    register_rest_route($ns, '/campaigns/landing', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_campaigns_rest_get_landing',
        'permission_callback' => '__return_true',
    ));
}
add_action('rest_api_init', 'mp_campaigns_register_rest_routes');

/**
 * GET /wp-json/mp/v1/campaigns/landing
 */
function mp_campaigns_rest_get_landing() {
    $data = function_exists('mp_campaigns_get_landing_content')
        ? mp_campaigns_get_landing_content(true)
        : array();
    $res = new WP_REST_Response($data, 200);
    $res->header('Cache-Control', 'public, max-age=120');
    return $res;
}

/**
 * POST /wp-json/mp/v1/campaigns/invite/validate
 */
function mp_campaigns_rest_invite_validate($request) {
    $params = $request->get_json_params();
    $token  = isset($params['token']) ? trim((string) $params['token']) : '';
    $user   = mp_campaigns_find_vendor_by_invite_token($token);

    if (!$user instanceof WP_User) {
        return new WP_Error('invalid_token', 'El enlace de activación no es válido o ha expirado.', array('status' => 404));
    }

    $main_id = mp_campaigns_get_vendor_main_image_id($user->ID);
    $image   = $main_id > 0 ? wp_get_attachment_image_url($main_id, 'card-thumb') : null;
    if (!$image && $main_id > 0) {
        $image = wp_get_attachment_url($main_id);
    }

    $status = mp_campaigns_get_vendor_status($user->ID);
    $slug   = mp_campaigns_get_vendor_slug($user);

    return new WP_REST_Response(array(
        'ok'           => true,
        'status'       => $status,
        'name'         => mp_campaigns_get_vendor_display_name($user),
        'username'     => (string) $user->user_login,
        'email'        => (string) $user->user_email,
        'slug'         => $slug,
        'imageUrl'     => $image ?: null,
        'profileUrl'   => mp_campaigns_get_vendor_public_url($user),
        'wpAdminUrl'   => admin_url('profile.php'),
    ), 200);
}

/**
 * POST /wp-json/mp/v1/campaigns/invite/accept
 * Sets the vendor's chosen password, activates & unhides the seeded profile immediately, and notifies admin.
 */
function mp_campaigns_rest_invite_accept($request) {
    $params   = $request->get_json_params();
    $token    = isset($params['token']) ? trim((string) $params['token']) : '';
    $password = isset($params['password']) ? (string) $params['password'] : '';
    $accepted = !empty($params['accepted']);

    if (!$accepted) {
        return new WP_Error('terms_required', 'Debes aceptar explícitamente la activación de tu perfil.', array('status' => 400));
    }

    if (strlen($password) < 6) {
        return new WP_Error('weak_password', 'La contraseña debe tener al menos 6 caracteres.', array('status' => 400));
    }

    $user = mp_campaigns_find_vendor_by_invite_token($token);
    if (!$user instanceof WP_User) {
        return new WP_Error('invalid_token', 'El enlace de activación no es válido.', array('status' => 404));
    }

    wp_set_password($password, $user->ID);
    mp_campaigns_set_vendor_status($user->ID, 'active');

    $ip = isset($params['ip']) ? sanitize_text_field((string) $params['ip']) : '';
    update_user_meta($user->ID, '_mp_vendor_activated_at', current_time('mysql'));
    if ($ip !== '') {
        update_user_meta($user->ID, '_mp_vendor_activated_ip', $ip);
    }

    // Rotate token so the original onboarding link cannot be reused to overwrite password.
    update_user_meta($user->ID, '_mp_vendor_invite_token', mp_campaigns_generate_token());

    $name = mp_campaigns_get_vendor_display_name($user);
    if (function_exists('mp_site_send_admin_alert')) {
        mp_site_send_admin_alert(
            'vendor_activated_' . $user->ID,
            'Nueva vendor activó su perfil',
            sprintf("Vendor: %s\nEmail: %s\nPerfil público: %s", $name, $user->user_email, mp_campaigns_get_vendor_public_url($user)),
            0
        );
    }

    $wp_admin_url = admin_url('profile.php');
    $wp_sso_url   = function_exists('mp_site_create_wp_sso_url')
        ? mp_site_create_wp_sso_url($user->ID, $wp_admin_url)
        : $wp_admin_url;

    return new WP_REST_Response(array(
        'ok'         => true,
        'name'       => $name,
        'username'   => (string) $user->user_login,
        'slug'       => mp_campaigns_get_vendor_slug($user),
        'profileUrl' => mp_campaigns_get_vendor_public_url($user),
        'wpAdminUrl' => $wp_admin_url,
        'wpSsoUrl'   => $wp_sso_url,
    ), 200);
}

/**
 * POST /wp-json/mp/v1/campaigns/optin/validate
 */
function mp_campaigns_rest_optin_validate($request) {
    $params = $request->get_json_params();
    $token  = isset($params['token']) ? trim((string) $params['token']) : '';
    $cv     = mp_campaigns_db_get_vendor_by_token($token);

    if (!$cv) {
        return new WP_Error('invalid_token', 'El enlace de invitación a campaña no es válido.', array('status' => 404));
    }

    $campaign = mp_campaigns_db_get((int) $cv->campaign_id);
    if (!$campaign) {
        return new WP_Error('campaign_not_found', 'Campaña no encontrada.', array('status' => 404));
    }

    return new WP_REST_Response(array(
        'ok'            => true,
        'campaignName'  => (string) $campaign->name,
        'campaignCode'  => (string) $campaign->code,
        'vendorName'    => mp_campaigns_get_vendor_display_name($cv->vendor_id),
        'isPaid'        => (bool) $campaign->is_paid,
        'priceClp'      => (int) $campaign->price_clp,
        'priceLabel'    => mp_campaigns_format_clp($campaign->price_clp),
        'cyclesTotal'   => (int) $campaign->cycles_total,
        'optinStatus'   => (string) $cv->optin_status,
    ), 200);
}

/**
 * POST /wp-json/mp/v1/campaigns/optin/respond
 * Records boolean accept/decline decision and optionally bills into tc-billing immediately.
 */
function mp_campaigns_rest_optin_respond($request) {
    $params   = $request->get_json_params();
    $token    = isset($params['token']) ? trim((string) $params['token']) : '';
    $decision = isset($params['decision']) ? sanitize_key((string) $params['decision']) : '';

    if (!in_array($decision, array('accepted', 'declined'), true)) {
        return new WP_Error('invalid_decision', 'Debes indicar si aceptas o rechazas la participación.', array('status' => 400));
    }

    $cv = mp_campaigns_db_get_vendor_by_token($token);
    if (!$cv) {
        return new WP_Error('invalid_token', 'El enlace de campaña no es válido.', array('status' => 404));
    }

    $campaign = mp_campaigns_db_get((int) $cv->campaign_id);
    if (!$campaign) {
        return new WP_Error('campaign_not_found', 'Campaña no encontrada.', array('status' => 404));
    }

    $ip = isset($params['ip']) ? sanitize_text_field((string) $params['ip']) : '';
    mp_campaigns_db_update_vendor_row($cv->id, array(
        'optin_status' => $decision,
        'optin_at'     => current_time('mysql'),
        'optin_ip'     => $ip,
    ));

    $billed_cycle_id = (int) $cv->billed_cycle_id;
    if ($decision === 'accepted' && !empty($campaign->is_paid) && !empty($campaign->auto_bill_on_accept) && $billed_cycle_id < 1) {
        $bill_res = mp_campaigns_charge_optin_to_billing($campaign->id, $cv->vendor_id);
        if (!is_wp_error($bill_res)) {
            $billed_cycle_id = (int) $bill_res;
        }
    }

    $vendor_name = mp_campaigns_get_vendor_display_name($cv->vendor_id);
    if (function_exists('mp_site_send_admin_alert')) {
        mp_site_send_admin_alert(
            'campaign_optin_' . $cv->id . '_' . $decision,
            $decision === 'accepted' ? 'Vendor aceptó campaña' : 'Vendor rechazó campaña',
            sprintf("Campaña: %s\nVendor: %s\nMonto: %s", $campaign->name, $vendor_name, mp_campaigns_format_clp($campaign->price_clp)),
            0
        );
    }

    return new WP_REST_Response(array(
        'ok'            => true,
        'decision'      => $decision,
        'billedCycleId' => $billed_cycle_id > 0 ? $billed_cycle_id : null,
    ), 200);
}

/**
 * GET /wp-json/mp/v1/campaigns/outreach-queue?campaign_id=...
 * Exposes pending 1-to-1 Telegram outreach messages for optional external scripts (e.g. Telethon / n8n).
 */
function mp_campaigns_rest_outreach_queue($request) {
    $campaign_id = absint($request->get_param('campaign_id'));
    $campaign    = $campaign_id > 0 ? mp_campaigns_db_get($campaign_id) : null;
    if (!$campaign) {
        return new WP_Error('campaign_not_found', 'Campaña no encontrada.', array('status' => 404));
    }

    $tpl_id = absint($campaign->optin_template_id);
    if ($tpl_id < 1 && function_exists('mp_messaging_get_template_by_trigger')) {
        $tpl_id = mp_messaging_get_template_by_trigger(!empty($campaign->is_paid) ? 'campaign_optin' : 'campaign_invite');
    }

    $rows  = mp_campaigns_db_get_vendors($campaign_id, true);
    $queue = array();

    foreach ($rows as $row) {
        if ($row->optin_status === 'invited' || $row->optin_status === 'accepted' || $row->optin_status === 'declined') {
            continue;
        }
        $vid   = (int) $row->vendor_id;
        $promo = mp_campaigns_get_vendor_promo($vid);
        $phone = function_exists('mp_messaging_get_user_phone') ? mp_messaging_get_user_phone($vid) : '';
        $vars  = mp_campaigns_build_vendor_vars($vid, $campaign, $row);
        $body  = ($tpl_id > 0 && function_exists('mp_messaging_interpolate'))
            ? mp_messaging_interpolate((string) get_post_meta($tpl_id, '_mp_msg_body', true), $vars)
            : '';

        $queue[] = array(
            'campaignVendorId' => (int) $row->id,
            'vendorId'         => $vid,
            'name'             => $vars['nombre'],
            'telegram'         => $promo['telegram'],
            'phone'            => $phone,
            'onboardingStatus' => mp_campaigns_get_vendor_status($vid),
            'message'          => $body,
        );
    }

    return new WP_REST_Response(array('queue' => $queue), 200);
}

/**
 * POST /wp-json/mp/v1/campaigns/outreach-ack
 * Marks an external outreach item as invited after an automated script sends it.
 */
function mp_campaigns_rest_outreach_ack($request) {
    $params  = $request->get_json_params();
    $cv_id   = isset($params['campaignVendorId']) ? absint($params['campaignVendorId']) : 0;
    $channel = isset($params['channel']) ? sanitize_key((string) $params['channel']) : 'telegram';
    $status  = isset($params['status']) ? sanitize_key((string) $params['status']) : 'sent';

    if ($cv_id < 1) {
        return new WP_Error('invalid_id', 'ID de asignación inválido.', array('status' => 400));
    }

    if ($status === 'sent') {
        mp_campaigns_db_update_vendor_row($cv_id, array(
            'optin_status'       => 'invited',
            'last_dispatched_at' => current_time('mysql'),
        ));
    }

    return new WP_REST_Response(array('ok' => true, 'channel' => $channel), 200);
}
