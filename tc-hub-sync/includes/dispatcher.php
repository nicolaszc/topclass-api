<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Appends a sync event entry into the 100-item ring buffer option.
 */
function mp_hub_sync_log($event, $target, $status, $message) {
    $logs = get_option(MP_HUB_SYNC_LOGS_OPTION, array());
    if (!is_array($logs)) {
        $logs = array();
    }

    array_unshift($logs, array(
        'time'    => current_time('mysql'),
        'event'   => sanitize_key((string) $event),
        'target'  => sanitize_text_field((string) $target),
        'status'  => sanitize_key((string) $status),
        'message' => sanitize_text_field((string) $message),
    ));

    if (count($logs) > 100) {
        $logs = array_slice($logs, 0, 100);
    }

    update_option(MP_HUB_SYNC_LOGS_OPTION, $logs, false);
}

/**
 * Returns recent sync logs.
 *
 * @return array<int, array<string, string>>
 */
function mp_hub_sync_get_logs() {
    $logs = get_option(MP_HUB_SYNC_LOGS_OPTION, array());
    return is_array($logs) ? $logs : array();
}

/**
 * Sends a signed JSON request to a sibling/hub WordPress REST endpoint.
 *
 * @return array{ok: bool, status: int, body?: mixed, error?: string, dryRun?: bool}
 */
function mp_hub_sync_remote_request($base_url, $path, $method = 'POST', $payload = null, $force_live = false) {
    $base_url = rtrim(trim((string) $base_url), '/');
    if ($base_url === '') {
        return array('ok' => false, 'status' => 0, 'error' => 'URL destino no configurada.');
    }

    $settings = mp_hub_sync_get_settings();
    if (!$force_live && !empty($settings['dry_run'])) {
        return array(
            'ok'     => true,
            'status' => 200,
            'dryRun' => true,
            'body'   => array('dryRun' => true, 'url' => $base_url . $path),
        );
    }

    $secret = mp_hub_sync_get_secret();
    if ($secret === '') {
        return array('ok' => false, 'status' => 0, 'error' => 'Secret compartido (MP_HUB_SYNC_SECRET) no configurado.');
    }

    $args = array(
        'method'  => $method,
        'timeout' => 10,
        'headers' => array(
            'X-MP-Sync-Secret' => $secret,
            'Content-Type'     => 'application/json',
        ),
    );
    if ($payload !== null && $method !== 'GET') {
        $args['body'] = wp_json_encode($payload);
    }

    $res = wp_remote_request($base_url . $path, $args);
    if (is_wp_error($res)) {
        return array(
            'ok'     => false,
            'status' => 0,
            'error'  => $res->get_error_message(),
        );
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = json_decode((string) wp_remote_retrieve_body($res), true);

    if ($code >= 200 && $code < 300) {
        return array('ok' => true, 'status' => $code, 'body' => $body);
    }

    $err_msg = is_array($body) && !empty($body['message']) ? (string) $body['message'] : ('HTTP ' . $code);
    return array('ok' => false, 'status' => $code, 'error' => $err_msg, 'body' => $body);
}

/**
 * Pushes a customer record to both the sibling marketplace site and BuddyPress root.
 *
 * @return array{ok: int, failed: int, dryRun: bool}
 */
function mp_hub_sync_push_customer($user_id, $source = 'auto_checkout', $force = false) {
    $settings = mp_hub_sync_get_settings();
    if (!$force && empty($settings['enabled'])) {
        return array('ok' => 0, 'failed' => 0, 'dryRun' => !empty($settings['dry_run']));
    }

    $user = get_user_by('id', absint($user_id));
    if (!$user instanceof WP_User || empty($user->user_email)) {
        return array('ok' => 0, 'failed' => 1, 'dryRun' => !empty($settings['dry_run']));
    }

    $payload = array(
        'email'     => (string) $user->user_email,
        'firstName' => trim((string) get_user_meta($user->ID, 'first_name', true)),
        'lastName'  => trim((string) get_user_meta($user->ID, 'last_name', true)),
        'phone'     => trim((string) get_user_meta($user->ID, 'billing_phone', true)),
        'source'    => sanitize_key((string) $source),
        'sourceUrl' => home_url('/'),
    );

    $targets = array();
    if (!empty($settings['sibling_site_url'])) {
        $targets[] = array(
            'label'   => 'sibling',
            'url'     => $settings['sibling_site_url'],
            'payload' => $payload,
        );
    }
    if (!empty($settings['buddypress_url'])) {
        $bp_payload = $payload;
        if (!empty($settings['bp_customer_group_id'])) {
            $bp_payload['groupId'] = absint($settings['bp_customer_group_id']);
        }
        $targets[] = array(
            'label'   => 'buddypress',
            'url'     => $settings['buddypress_url'],
            'payload' => $bp_payload,
        );
    }

    $ok     = 0;
    $failed = 0;
    foreach ($targets as $t) {
        $res = mp_hub_sync_remote_request($t['url'], '/wp-json/mp/v1/hub-sync/upsert-customer', 'POST', $t['payload']);
        if (!empty($res['ok'])) {
            $ok++;
            $msg = !empty($res['dryRun'])
                ? sprintf('[DRY-RUN] Cliente %s (%s)', $user->user_email, $source)
                : sprintf('Cliente %s sincronizado (%s)', $user->user_email, $source);
            mp_hub_sync_log('customer_sync', $t['label'], !empty($res['dryRun']) ? 'dry_run' : 'ok', $msg);
        } else {
            $failed++;
            mp_hub_sync_log('customer_sync', $t['label'], 'error', $user->user_email . ': ' . (string) ($res['error'] ?? 'Error'));
        }
    }

    return array('ok' => $ok, 'failed' => $failed, 'dryRun' => !empty($settings['dry_run']));
}

/**
 * Automatically fires when a customer registers or is auto-created at checkout.
 */
add_action('mp_commerce_customer_registered', function ($user_id, $source = 'checkout_auto') {
    mp_hub_sync_push_customer($user_id, $source, false);
}, 10, 2);

/**
 * Pushes an active vendor user to BuddyPress and assigns them to the configured site group.
 *
 * @return array{ok: bool, skipped?: bool, dryRun?: bool, error?: string}
 */
function mp_hub_sync_push_vendor($user_id, $force = false) {
    $settings = mp_hub_sync_get_settings();
    if (!$force && empty($settings['enabled'])) {
        return array('ok' => false, 'skipped' => true, 'error' => 'Sync deshabilitado.');
    }

    $user = get_user_by('id', absint($user_id));
    if (!$user instanceof WP_User || empty($user->user_email)) {
        return array('ok' => false, 'error' => 'Usuario vendor inválido.');
    }

    // Never push hidden/pending seeded vendors to BuddyPress community groups.
    if (function_exists('mp_site_is_provider_hidden') && mp_site_is_provider_hidden($user)) {
        return array('ok' => false, 'skipped' => true, 'error' => 'Vendor pendiente/oculta.');
    }

    $bp_url = (string) ($settings['buddypress_url'] ?? '');
    if ($bp_url === '') {
        return array('ok' => false, 'error' => 'URL de BuddyPress no configurada.');
    }

    $slug    = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);
    $first   = trim((string) $user->first_name);
    $last    = trim((string) $user->last_name);
    $display = trim($first . ' ' . $last) ?: (string) $user->display_name;

    $payload = array(
        'email'       => (string) $user->user_email,
        'slug'        => $slug,
        'firstName'   => $first,
        'lastName'    => $last,
        'displayName' => $display,
        'groupId'     => absint($settings['bp_vendor_group_id'] ?? 0),
        'groupSlug'   => (string) ($settings['bp_vendor_group_slug'] ?? ''),
        'sourceUrl'   => home_url('/'),
    );

    $res = mp_hub_sync_remote_request($bp_url, '/wp-json/mp/v1/hub-sync/upsert-vendor', 'POST', $payload);
    if (!empty($res['ok'])) {
        $msg = !empty($res['dryRun'])
            ? sprintf('[DRY-RUN] Vendor %s -> grupo %s', $user->user_email, $payload['groupSlug'] !== '' ? $payload['groupSlug'] : ('#' . $payload['groupId']))
            : sprintf('Vendor %s sincronizada en BuddyPress', $user->user_email);
        mp_hub_sync_log('vendor_sync', 'buddypress', !empty($res['dryRun']) ? 'dry_run' : 'ok', $msg);
        return array('ok' => true, 'dryRun' => !empty($res['dryRun']));
    }

    mp_hub_sync_log('vendor_sync', 'buddypress', 'error', $user->user_email . ': ' . (string) ($res['error'] ?? 'Error'));
    return array('ok' => false, 'error' => (string) ($res['error'] ?? 'Error'));
}

/**
 * Batch-syncs all active vendors into BuddyPress and their configured group.
 *
 * @return array{total: int, ok: int, skipped: int, failed: int, dryRun: bool}
 */
function mp_hub_sync_run_vendors_batch($manual = false) {
    $settings = mp_hub_sync_get_settings();
    if (!$manual && (empty($settings['enabled']) || empty($settings['cron_enabled']))) {
        return array('total' => 0, 'ok' => 0, 'skipped' => 0, 'failed' => 0, 'dryRun' => !empty($settings['dry_run']));
    }

    $role_name = defined('MP_PROVIDER_ROLE') ? (string) MP_PROVIDER_ROLE : 'wc_product_vendors_admin_vendor';
    $users     = get_users(array('role' => $role_name, 'orderby' => 'ID', 'order' => 'ASC'));

    $stats = array(
        'total'   => count($users),
        'ok'      => 0,
        'skipped' => 0,
        'failed'  => 0,
        'dryRun'  => !empty($settings['dry_run']),
    );

    foreach ($users as $user) {
        $res = mp_hub_sync_push_vendor($user->ID, $manual);
        if (!empty($res['ok'])) {
            $stats['ok']++;
        } elseif (!empty($res['skipped'])) {
            $stats['skipped']++;
        } else {
            $stats['failed']++;
        }
    }

    return $stats;
}
add_action(MP_HUB_SYNC_CRON_HOOK, function () {
    mp_hub_sync_run_vendors_batch(false);
});

/**
 * Manual backfill syncing existing customer users to sibling site and BuddyPress.
 *
 * @return array{total: int, ok: int, failed: int, dryRun: bool}
 */
function mp_hub_sync_run_customers_batch($limit = 100) {
    $settings = mp_hub_sync_get_settings();
    $users    = get_users(array(
        'role'    => 'customer',
        'number'  => max(1, min(500, absint($limit))),
        'orderby' => 'ID',
        'order'   => 'DESC',
    ));

    $stats = array(
        'total'  => count($users),
        'ok'     => 0,
        'failed' => 0,
        'dryRun' => !empty($settings['dry_run']),
    );

    foreach ($users as $user) {
        $res = mp_hub_sync_push_customer($user->ID, 'manual_batch', true);
        $stats['ok']     += (int) $res['ok'];
        $stats['failed'] += (int) $res['failed'];
    }

    return $stats;
}

/**
 * Schedules or clears the vendor BuddyPress sync cron based on settings.
 */
function mp_hub_sync_reschedule_cron($settings) {
    $existing = wp_next_scheduled(MP_HUB_SYNC_CRON_HOOK);
    if ($existing) {
        wp_unschedule_event($existing, MP_HUB_SYNC_CRON_HOOK);
    }

    if (!empty($settings['enabled']) && !empty($settings['cron_enabled'])) {
        $rec = in_array($settings['cron_recurrence'] ?? '', array('hourly', 'twicedaily', 'daily'), true)
            ? (string) $settings['cron_recurrence']
            : 'twicedaily';
        wp_schedule_event(time() + 300, $rec, MP_HUB_SYNC_CRON_HOOK);
    }
}
