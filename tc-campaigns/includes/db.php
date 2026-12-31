<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns full table name for campaigns.
 */
function mp_campaigns_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_campaigns';
}

/**
 * Returns full table name for campaign-vendor assignments & opt-in states.
 */
function mp_campaign_vendors_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_campaign_vendors';
}

/**
 * Returns full table name for campaign execution / dispatch logs.
 */
function mp_campaign_runs_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_campaign_runs';
}

/**
 * Creates or upgrades all campaign tables via dbDelta.
 */
function mp_campaigns_upgrade_db() {
    global $wpdb;

    $c_table = mp_campaigns_table();
    $v_table = mp_campaign_vendors_table();
    $r_table = mp_campaign_runs_table();
    $charset = $wpdb->get_charset_collate();

    $sql_c = "CREATE TABLE {$c_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        code varchar(64) NOT NULL,
        name varchar(191) NOT NULL,
        campaign_type varchar(32) NOT NULL DEFAULT 'broadcast_post',
        channels_json text NULL,
        status varchar(24) NOT NULL DEFAULT 'draft',
        periodicity varchar(24) NOT NULL DEFAULT 'daily',
        interval_days smallint(5) unsigned NOT NULL DEFAULT 1,
        posts_per_period smallint(5) unsigned NOT NULL DEFAULT 1,
        schedule_times_json text NULL,
        sequence_json longtext NULL,
        cycles_total smallint(5) unsigned NOT NULL DEFAULT 1,
        cycles_completed smallint(5) unsigned NOT NULL DEFAULT 0,
        current_vendor_cursor int(11) unsigned NOT NULL DEFAULT 0,
        current_slot_index int(11) unsigned NOT NULL DEFAULT 0,
        utm_enabled tinyint(1) NOT NULL DEFAULT 1,
        is_paid tinyint(1) NOT NULL DEFAULT 0,
        price_clp int(11) NOT NULL DEFAULT 0,
        auto_bill_on_accept tinyint(1) NOT NULL DEFAULT 0,
        optin_template_id bigint(20) unsigned NOT NULL DEFAULT 0,
        last_run_slot varchar(32) NOT NULL DEFAULT '',
        total_dispatches int(11) unsigned NOT NULL DEFAULT 0,
        completed_at datetime NULL,
        created_by bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY code (code),
        KEY status (status)
    ) {$charset};";

    $sql_v = "CREATE TABLE {$v_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        campaign_id bigint(20) unsigned NOT NULL,
        vendor_id bigint(20) unsigned NOT NULL,
        enabled tinyint(1) NOT NULL DEFAULT 1,
        optin_token varchar(64) NOT NULL DEFAULT '',
        optin_status varchar(24) NOT NULL DEFAULT 'none',
        optin_at datetime NULL,
        optin_ip varchar(64) NOT NULL DEFAULT '',
        billed_cycle_id bigint(20) unsigned NOT NULL DEFAULT 0,
        dispatches_count int(11) unsigned NOT NULL DEFAULT 0,
        last_dispatched_at datetime NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY camp_vendor (campaign_id, vendor_id),
        KEY vendor_id (vendor_id),
        KEY optin_token (optin_token)
    ) {$charset};";

    $sql_r = "CREATE TABLE {$r_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        campaign_id bigint(20) unsigned NOT NULL,
        vendor_id bigint(20) unsigned NOT NULL DEFAULT 0,
        template_id bigint(20) unsigned NOT NULL DEFAULT 0,
        channel varchar(24) NOT NULL DEFAULT '',
        cycle_number smallint(5) unsigned NOT NULL DEFAULT 1,
        slot_label varchar(64) NOT NULL DEFAULT '',
        external_id varchar(128) NOT NULL DEFAULT '',
        external_url varchar(255) NOT NULL DEFAULT '',
        status varchar(24) NOT NULL DEFAULT '',
        error_message text NULL,
        payload_preview text NULL,
        dispatched_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY camp_dispatched (campaign_id, dispatched_at),
        KEY vendor_id (vendor_id)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_c);
    dbDelta($sql_v);
    dbDelta($sql_r);

    update_option('mp_campaigns_db_version', MP_CAMPAIGNS_DB_VERSION, false);
}

/**
 * Runs DB upgrade automatically if plugin code was updated via rsync.
 */
function mp_campaigns_maybe_upgrade_db() {
    if (get_option('mp_campaigns_db_version') !== MP_CAMPAIGNS_DB_VERSION) {
        mp_campaigns_upgrade_db();
    }
}
add_action('plugins_loaded', 'mp_campaigns_maybe_upgrade_db', 5);

/**
 * Fetches all campaigns ordered by ID descending.
 *
 * @return object[]
 */
function mp_campaigns_db_get_all($status = '') {
    global $wpdb;
    $table = mp_campaigns_table();
    if ($status !== '') {
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status = %s ORDER BY id DESC", sanitize_key($status)));
    } else {
        $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC");
    }
    return is_array($rows) ? $rows : array();
}

/**
 * Fetches a single campaign by ID.
 */
function mp_campaigns_db_get($campaign_id) {
    global $wpdb;
    $campaign_id = absint($campaign_id);
    if ($campaign_id < 1) {
        return null;
    }
    $table = mp_campaigns_table();
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $campaign_id));
    return is_object($row) ? $row : null;
}

/**
 * Inserts or updates a campaign row.
 */
function mp_campaigns_db_save($data, $campaign_id = 0) {
    global $wpdb;
    $table = mp_campaigns_table();
    $now   = current_time('mysql');

    $code = sanitize_title((string) ($data['code'] ?? ''));
    if ($code === '') {
        $code = sanitize_title((string) ($data['name'] ?? 'campaign')) . '-' . wp_rand(100, 999);
    }

    $fields = array(
        'code'                  => substr($code, 0, 64),
        'name'                  => mb_substr(sanitize_text_field((string) ($data['name'] ?? 'Campaña')), 0, 191),
        'campaign_type'         => sanitize_key((string) ($data['campaign_type'] ?? 'broadcast_post')),
        'channels_json'         => isset($data['channels_json']) ? (string) $data['channels_json'] : '["x"]',
        'status'                => sanitize_key((string) ($data['status'] ?? 'draft')),
        'periodicity'           => sanitize_key((string) ($data['periodicity'] ?? 'daily')),
        'interval_days'         => max(1, min(90, absint($data['interval_days'] ?? 1))),
        'posts_per_period'      => max(1, min(12, absint($data['posts_per_period'] ?? 1))),
        'schedule_times_json'   => isset($data['schedule_times_json']) ? (string) $data['schedule_times_json'] : '["09:00"]',
        'sequence_json'         => isset($data['sequence_json']) ? (string) $data['sequence_json'] : '[]',
        'cycles_total'          => max(1, min(365, absint($data['cycles_total'] ?? 1))),
        'utm_enabled'           => !empty($data['utm_enabled']) ? 1 : 0,
        'is_paid'               => !empty($data['is_paid']) ? 1 : 0,
        'price_clp'             => max(0, (int) ($data['price_clp'] ?? 0)),
        'auto_bill_on_accept'   => !empty($data['auto_bill_on_accept']) ? 1 : 0,
        'optin_template_id'     => absint($data['optin_template_id'] ?? 0),
        'updated_at'            => $now,
    );

    if ($campaign_id > 0) {
        $wpdb->update($table, $fields, array('id' => absint($campaign_id)));
        return absint($campaign_id);
    }

    // Ensure unique code on insert.
    $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE code = %s LIMIT 1", $fields['code']));
    if ($exists) {
        $fields['code'] = substr($fields['code'], 0, 56) . '-' . wp_rand(100, 999);
    }

    $fields['cycles_completed']      = 0;
    $fields['current_vendor_cursor'] = 0;
    $fields['current_slot_index']    = 0;
    $fields['last_run_slot']         = '';
    $fields['total_dispatches']      = 0;
    $fields['created_by']            = get_current_user_id();
    $fields['created_at']            = $now;

    $ok = $wpdb->insert($table, $fields);
    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Updates specific columns on a campaign row.
 */
function mp_campaigns_db_update($campaign_id, $fields) {
    global $wpdb;
    $campaign_id = absint($campaign_id);
    if ($campaign_id < 1 || !is_array($fields) || empty($fields)) {
        return false;
    }
    $fields['updated_at'] = current_time('mysql');
    return $wpdb->update(mp_campaigns_table(), $fields, array('id' => $campaign_id)) !== false;
}

/**
 * Deletes a campaign and its vendor assignments (keeps run logs if needed or deletes them cleanly).
 */
function mp_campaigns_db_delete($campaign_id) {
    global $wpdb;
    $campaign_id = absint($campaign_id);
    if ($campaign_id < 1) {
        return false;
    }
    $wpdb->delete(mp_campaign_vendors_table(), array('campaign_id' => $campaign_id), array('%d'));
    $wpdb->delete(mp_campaign_runs_table(), array('campaign_id' => $campaign_id), array('%d'));
    return $wpdb->delete(mp_campaigns_table(), array('id' => $campaign_id), array('%d')) !== false;
}

/**
 * Generates a random 48-char hex token.
 */
function mp_campaigns_generate_token() {
    try {
        return bin2hex(random_bytes(24));
    } catch (Exception $e) {
        return wp_generate_password(48, false, false);
    }
}

/**
 * Assigns a vendor to a campaign (idempotent). Ensures an opt-in token exists.
 */
function mp_campaigns_db_assign_vendor($campaign_id, $vendor_id) {
    global $wpdb;
    $campaign_id = absint($campaign_id);
    $vendor_id   = absint($vendor_id);
    if ($campaign_id < 1 || $vendor_id < 1) {
        return 0;
    }

    $table    = mp_campaign_vendors_table();
    $existing = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$table} WHERE campaign_id = %d AND vendor_id = %d LIMIT 1", $campaign_id, $vendor_id)
    );

    if ($existing) {
        $upd = array('enabled' => 1);
        if (empty($existing->optin_token)) {
            $upd['optin_token'] = mp_campaigns_generate_token();
        }
        $wpdb->update($table, $upd, array('id' => (int) $existing->id));
        return (int) $existing->id;
    }

    $ok = $wpdb->insert($table, array(
        'campaign_id'      => $campaign_id,
        'vendor_id'        => $vendor_id,
        'enabled'          => 1,
        'optin_token'      => mp_campaigns_generate_token(),
        'optin_status'     => 'none',
        'billed_cycle_id'  => 0,
        'dispatches_count' => 0,
        'created_at'       => current_time('mysql'),
    ));

    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Removes a vendor from a campaign.
 */
function mp_campaigns_db_unassign_vendor($campaign_id, $vendor_id) {
    global $wpdb;
    return $wpdb->delete(
        mp_campaign_vendors_table(),
        array('campaign_id' => absint($campaign_id), 'vendor_id' => absint($vendor_id)),
        array('%d', '%d')
    ) !== false;
}

/**
 * Fetches assigned vendors for a campaign ordered deterministically by vendor_id ASC.
 *
 * @return object[]
 */
function mp_campaigns_db_get_vendors($campaign_id, $enabled_only = true) {
    global $wpdb;
    $table       = mp_campaign_vendors_table();
    $campaign_id = absint($campaign_id);

    if ($enabled_only) {
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE campaign_id = %d AND enabled = 1 ORDER BY vendor_id ASC", $campaign_id);
    } else {
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE campaign_id = %d ORDER BY vendor_id ASC", $campaign_id);
    }

    $rows = $wpdb->get_results($sql);
    return is_array($rows) ? $rows : array();
}

/**
 * Fetches a single campaign_vendor row by campaign + vendor.
 */
function mp_campaigns_db_get_vendor_row($campaign_id, $vendor_id) {
    global $wpdb;
    $table = mp_campaign_vendors_table();
    $row   = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$table} WHERE campaign_id = %d AND vendor_id = %d LIMIT 1", absint($campaign_id), absint($vendor_id))
    );
    return is_object($row) ? $row : null;
}

/**
 * Fetches a campaign_vendor row by its opt-in token.
 */
function mp_campaigns_db_get_vendor_by_token($token) {
    global $wpdb;
    $token = trim((string) $token);
    if ($token === '') {
        return null;
    }
    $table = mp_campaign_vendors_table();
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE optin_token = %s LIMIT 1", $token));
    return is_object($row) ? $row : null;
}

/**
 * Fetches all campaign assignments for a specific vendor.
 *
 * @return object[]
 */
function mp_campaigns_db_get_assignments_for_vendor($vendor_id) {
    global $wpdb;
    $table = mp_campaign_vendors_table();
    $rows  = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM {$table} WHERE vendor_id = %d AND enabled = 1 ORDER BY campaign_id ASC", absint($vendor_id))
    );
    return is_array($rows) ? $rows : array();
}

/**
 * Updates specific columns on a campaign_vendor row.
 */
function mp_campaigns_db_update_vendor_row($id, $fields) {
    global $wpdb;
    $id = absint($id);
    if ($id < 1 || !is_array($fields) || empty($fields)) {
        return false;
    }
    return $wpdb->update(mp_campaign_vendors_table(), $fields, array('id' => $id)) !== false;
}

/**
 * Inserts a campaign run log record.
 */
function mp_campaigns_db_insert_run($data) {
    global $wpdb;
    $row = array(
        'campaign_id'     => absint($data['campaign_id'] ?? 0),
        'vendor_id'       => absint($data['vendor_id'] ?? 0),
        'template_id'     => absint($data['template_id'] ?? 0),
        'channel'         => sanitize_key((string) ($data['channel'] ?? '')),
        'cycle_number'    => max(1, absint($data['cycle_number'] ?? 1)),
        'slot_label'      => mb_substr(sanitize_text_field((string) ($data['slot_label'] ?? '')), 0, 64),
        'external_id'     => mb_substr(sanitize_text_field((string) ($data['external_id'] ?? '')), 0, 128),
        'external_url'    => mb_substr(esc_url_raw((string) ($data['external_url'] ?? '')), 0, 255),
        'status'          => sanitize_key((string) ($data['status'] ?? '')),
        'error_message'   => isset($data['error_message']) && $data['error_message'] !== '' ? mb_substr(sanitize_text_field((string) $data['error_message']), 0, 1000) : null,
        'payload_preview' => isset($data['payload_preview']) ? mb_substr((string) $data['payload_preview'], 0, 2000) : '',
        'dispatched_at'   => current_time('mysql'),
    );
    $ok = $wpdb->insert(mp_campaign_runs_table(), $row);
    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Queries recent campaign runs with optional filters.
 *
 * @return object[]
 */
function mp_campaigns_db_get_runs($args = array()) {
    global $wpdb;
    $args = wp_parse_args($args, array(
        'campaign_id' => 0,
        'channel'     => '',
        'status'      => '',
        'limit'       => 100,
    ));

    $table  = mp_campaign_runs_table();
    $where  = array('1=1');
    $params = array();

    if (absint($args['campaign_id']) > 0) {
        $where[]  = 'campaign_id = %d';
        $params[] = absint($args['campaign_id']);
    }
    if ($args['channel'] !== '') {
        $where[]  = 'channel = %s';
        $params[] = sanitize_key((string) $args['channel']);
    }
    if ($args['status'] !== '') {
        $where[]  = 'status = %s';
        $params[] = sanitize_key((string) $args['status']);
    }

    $limit    = max(1, min(500, absint($args['limit'])));
    $sql      = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT %d';
    $params[] = $limit;

    $rows = $wpdb->get_results($wpdb->prepare($sql, $params));
    return is_array($rows) ? $rows : array();
}
