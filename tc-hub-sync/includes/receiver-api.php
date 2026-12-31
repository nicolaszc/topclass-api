<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Verifies the shared secret header `X-MP-Sync-Secret` using constant-time comparison.
 */
function mp_hub_sync_verify_secret($request) {
    $expected = mp_hub_sync_get_secret();
    if ($expected === '') {
        return new WP_Error('sync_secret_missing', 'Sync secret is not configured on receiver.', array('status' => 403));
    }

    $provided = trim((string) $request->get_header('X-MP-Sync-Secret'));
    if ($provided === '' || !hash_equals($expected, $provided)) {
        return new WP_Error('sync_forbidden', 'Invalid sync secret.', array('status' => 403));
    }

    return true;
}

/**
 * Registers cross-site Hub Sync REST receiver endpoints.
 */
add_action('rest_api_init', function () {
    register_rest_route('mp/v1/hub-sync', '/ping', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'mp_hub_sync_rest_ping',
        'permission_callback' => 'mp_hub_sync_verify_secret',
    ));

    register_rest_route('mp/v1/hub-sync', '/upsert-customer', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_hub_sync_rest_upsert_customer',
        'permission_callback' => 'mp_hub_sync_verify_secret',
    ));

    register_rest_route('mp/v1/hub-sync', '/upsert-vendor', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'mp_hub_sync_rest_upsert_vendor',
        'permission_callback' => 'mp_hub_sync_verify_secret',
    ));
});

/**
 * GET /wp-json/mp/v1/hub-sync/ping
 */
function mp_hub_sync_rest_ping() {
    return new WP_REST_Response(array(
        'ok'            => true,
        'siteUrl'       => home_url('/'),
        'hasBuddyPress' => function_exists('buddypress'),
        'hasGroups'     => function_exists('groups_join_group'),
    ), 200);
}

/**
 * Resolves a BuddyPress group ID by numeric ID or slug.
 */
function mp_hub_sync_resolve_bp_group_id($group_id = 0, $group_slug = '') {
    $gid = absint($group_id);
    if ($gid > 0) {
        return $gid;
    }

    $slug = sanitize_title((string) $group_slug);
    if ($slug !== '' && function_exists('groups_get_id')) {
        return absint(groups_get_id($slug));
    }

    return 0;
}

/**
 * Generates a unique sanitized username from email or preferred login.
 */
function mp_hub_sync_unique_username($preferred, $email) {
    $base = sanitize_user($preferred !== '' ? $preferred : strstr($email, '@', true), true);
    if ($base === '') {
        $base = 'member';
    }

    $candidate = $base;
    $suffix    = 1;
    while (username_exists($candidate)) {
        $candidate = $base . $suffix;
        $suffix++;
    }

    return $candidate;
}

/**
 * POST /wp-json/mp/v1/hub-sync/upsert-customer
 * Idempotently creates or updates a customer user without downgrading higher roles.
 */
function mp_hub_sync_rest_upsert_customer($request) {
    $params     = $request->get_json_params();
    $email      = isset($params['email']) ? sanitize_email(strtolower(trim((string) $params['email']))) : '';
    $first_name = isset($params['firstName']) ? sanitize_text_field((string) $params['firstName']) : '';
    $last_name  = isset($params['lastName']) ? sanitize_text_field((string) $params['lastName']) : '';
    $phone      = isset($params['phone']) ? sanitize_text_field((string) $params['phone']) : '';
    $group_id   = isset($params['groupId']) ? absint($params['groupId']) : 0;
    $group_slug = isset($params['groupSlug']) ? sanitize_title((string) $params['groupSlug']) : '';

    if ($email === '' || !is_email($email)) {
        return new WP_Error('invalid_email', 'Valid email is required.', array('status' => 400));
    }

    $user    = get_user_by('email', $email);
    $created = false;

    if (!$user instanceof WP_User) {
        $username = mp_hub_sync_unique_username('', $email);
        $pass     = wp_generate_password(24, true, true);
        $role     = get_role('customer') ? 'customer' : 'subscriber';

        $user_id = wp_insert_user(array(
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $pass,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => trim($first_name . ' ' . $last_name) ?: $username,
            'role'         => $role,
        ));

        if (is_wp_error($user_id)) {
            return new WP_Error('upsert_failed', $user_id->get_error_message(), array('status' => 500));
        }

        $user    = get_user_by('id', absint($user_id));
        $created = true;
    } else {
        $updates = array('ID' => $user->ID);
        if ($first_name !== '') {
            $updates['first_name'] = $first_name;
        }
        if ($last_name !== '') {
            $updates['last_name'] = $last_name;
        }
        $display = trim($first_name . ' ' . $last_name);
        if ($display !== '') {
            $updates['display_name'] = $display;
        }
        wp_update_user($updates);
    }

    if ($user instanceof WP_User) {
        if ($first_name !== '') {
            update_user_meta($user->ID, 'billing_first_name', $first_name);
        }
        if ($last_name !== '') {
            update_user_meta($user->ID, 'billing_last_name', $last_name);
        }
        if ($phone !== '') {
            update_user_meta($user->ID, 'billing_phone', $phone);
        }
        update_user_meta($user->ID, 'billing_email', $email);
    }

    $joined_group = false;
    $resolved_gid = mp_hub_sync_resolve_bp_group_id($group_id, $group_slug);
    if ($user instanceof WP_User && $resolved_gid > 0 && function_exists('groups_join_group')) {
        $joined_group = (bool) groups_join_group($resolved_gid, $user->ID);
    }

    return new WP_REST_Response(array(
        'ok'          => true,
        'userId'      => $user instanceof WP_User ? (int) $user->ID : 0,
        'created'     => $created,
        'groupId'     => $resolved_gid,
        'joinedGroup' => $joined_group,
    ), $created ? 201 : 200);
}

/**
 * POST /wp-json/mp/v1/hub-sync/upsert-vendor
 * Idempotently creates or updates a vendor user in BuddyPress and assigns them to their site group.
 */
function mp_hub_sync_rest_upsert_vendor($request) {
    $params     = $request->get_json_params();
    $email      = isset($params['email']) ? sanitize_email(strtolower(trim((string) $params['email']))) : '';
    $slug       = isset($params['slug']) ? sanitize_title((string) $params['slug']) : '';
    $first_name = isset($params['firstName']) ? sanitize_text_field((string) $params['firstName']) : '';
    $last_name  = isset($params['lastName']) ? sanitize_text_field((string) $params['lastName']) : '';
    $display    = isset($params['displayName']) ? sanitize_text_field((string) $params['displayName']) : '';
    $group_id   = isset($params['groupId']) ? absint($params['groupId']) : 0;
    $group_slug = isset($params['groupSlug']) ? sanitize_title((string) $params['groupSlug']) : '';

    if ($email === '' || !is_email($email)) {
        return new WP_Error('invalid_email', 'Valid email is required.', array('status' => 400));
    }

    $user    = get_user_by('email', $email);
    $created = false;

    if (!$user instanceof WP_User && $slug !== '') {
        $user = get_user_by('login', $slug);
    }

    $final_display = $display !== '' ? $display : (trim($first_name . ' ' . $last_name) ?: $slug);

    if (!$user instanceof WP_User) {
        $username = mp_hub_sync_unique_username($slug, $email);
        $pass     = wp_generate_password(24, true, true);

        $user_id = wp_insert_user(array(
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $pass,
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'display_name' => $final_display !== '' ? $final_display : $username,
            'role'         => 'subscriber',
        ));

        if (is_wp_error($user_id)) {
            return new WP_Error('upsert_failed', $user_id->get_error_message(), array('status' => 500));
        }

        $user    = get_user_by('id', absint($user_id));
        $created = true;
    } else {
        $updates = array('ID' => $user->ID);
        if ($first_name !== '') {
            $updates['first_name'] = $first_name;
        }
        if ($last_name !== '') {
            $updates['last_name'] = $last_name;
        }
        if ($final_display !== '') {
            $updates['display_name'] = $final_display;
        }
        wp_update_user($updates);
    }

    if ($user instanceof WP_User && !empty($params['sourceUrl'])) {
        update_user_meta($user->ID, '_mp_hub_source_site', esc_url_raw((string) $params['sourceUrl']));
    }
    if ($user instanceof WP_User && $slug !== '') {
        update_user_meta($user->ID, '_mp_hub_vendor_slug', $slug);
    }

    $joined_group = false;
    $resolved_gid = mp_hub_sync_resolve_bp_group_id($group_id, $group_slug);
    if ($user instanceof WP_User && $resolved_gid > 0 && function_exists('groups_join_group')) {
        $joined_group = (bool) groups_join_group($resolved_gid, $user->ID);
    }

    return new WP_REST_Response(array(
        'ok'          => true,
        'userId'      => $user instanceof WP_User ? (int) $user->ID : 0,
        'created'     => $created,
        'groupId'     => $resolved_gid,
        'joinedGroup' => $joined_group,
    ), $created ? 201 : 200);
}
