<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns full table name for the immutable sales payout ledger.
 */
function mp_payouts_ledger_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_payout_ledger';
}

/**
 * Returns full table name for vendor payout batches.
 */
function mp_payouts_batches_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_payout_batches';
}

/**
 * Creates or upgrades payout tables via dbDelta.
 */
function mp_payouts_upgrade_db() {
    global $wpdb;

    $ledger_table  = mp_payouts_ledger_table();
    $batches_table = mp_payouts_batches_table();
    $charset       = $wpdb->get_charset_collate();

    $sql_ledger = "CREATE TABLE {$ledger_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        order_item_id bigint(20) unsigned NOT NULL,
        vendor_id bigint(20) unsigned NOT NULL,
        item_kind varchar(24) NOT NULL DEFAULT 'content',
        item_title varchar(255) NOT NULL DEFAULT '',
        currency char(3) NOT NULL DEFAULT 'CLP',
        gross_amount int(11) NOT NULL DEFAULT 0,
        commission_pct decimal(5,2) NOT NULL DEFAULT 0.00,
        commission_amount int(11) NOT NULL DEFAULT 0,
        net_amount int(11) NOT NULL DEFAULT 0,
        status varchar(24) NOT NULL DEFAULT 'holding',
        paid_at datetime NOT NULL,
        vb_released_at datetime NULL,
        eligible_at datetime NULL,
        batch_id bigint(20) unsigned NOT NULL DEFAULT 0,
        freeze_reason text NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY order_item (order_id, order_item_id),
        KEY vendor_status (vendor_id, status),
        KEY status_eligible (status, eligible_at),
        KEY batch_id (batch_id)
    ) {$charset};";

    $sql_batches = "CREATE TABLE {$batches_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        batch_code varchar(32) NOT NULL,
        vendor_id bigint(20) unsigned NOT NULL,
        entries_count int(11) NOT NULL DEFAULT 0,
        gross_total int(11) NOT NULL DEFAULT 0,
        commission_total int(11) NOT NULL DEFAULT 0,
        net_subtotal int(11) NOT NULL DEFAULT 0,
        billing_netting_amount int(11) NOT NULL DEFAULT 0,
        billing_cycle_ids text NULL,
        payout_total int(11) NOT NULL DEFAULT 0,
        bank_snapshot_json longtext NULL,
        status varchar(24) NOT NULL DEFAULT 'pending',
        transfer_ref varchar(128) NOT NULL DEFAULT '',
        notes text NULL,
        paid_at datetime NULL,
        created_by bigint(20) unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY batch_code (batch_code),
        KEY vendor_status (vendor_id, status)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_ledger);
    dbDelta($sql_batches);

    update_option('mp_payouts_db_version', MP_PAYOUTS_DB_VERSION, false);
}

/**
 * Runs DB upgrade automatically if plugin code was updated via rsync.
 */
function mp_payouts_maybe_upgrade_db() {
    if (get_option('mp_payouts_db_version') !== MP_PAYOUTS_DB_VERSION) {
        mp_payouts_upgrade_db();
    }
}
add_action('plugins_loaded', 'mp_payouts_maybe_upgrade_db', 5);

/**
 * Inserts a ledger entry if (order_id, order_item_id) does not yet exist; returns existing or inserted row ID.
 */
function mp_payouts_db_insert_ledger($data) {
    global $wpdb;
    $table         = mp_payouts_ledger_table();
    $order_id      = absint($data['order_id'] ?? 0);
    $order_item_id = absint($data['order_item_id'] ?? 0);

    if ($order_id < 1 || $order_item_id < 1) {
        return 0;
    }

    $existing_id = $wpdb->get_var(
        $wpdb->prepare("SELECT id FROM {$table} WHERE order_id = %d AND order_item_id = %d LIMIT 1", $order_id, $order_item_id)
    );
    if ($existing_id) {
        return (int) $existing_id;
    }

    $now = current_time('mysql');
    $row = array(
        'order_id'          => $order_id,
        'order_item_id'     => $order_item_id,
        'vendor_id'         => absint($data['vendor_id'] ?? 0),
        'item_kind'         => sanitize_key((string) ($data['item_kind'] ?? 'content')),
        'item_title'        => mb_substr(sanitize_text_field((string) ($data['item_title'] ?? '')), 0, 255),
        'currency'          => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($data['currency'] ?? 'CLP')), 0, 3)) ?: 'CLP',
        'gross_amount'      => max(0, (int) ($data['gross_amount'] ?? 0)),
        'commission_pct'    => (float) ($data['commission_pct'] ?? 0),
        'commission_amount' => max(0, (int) ($data['commission_amount'] ?? 0)),
        'net_amount'        => max(0, (int) ($data['net_amount'] ?? 0)),
        'status'            => sanitize_key((string) ($data['status'] ?? 'holding')),
        'paid_at'           => (string) ($data['paid_at'] ?? $now),
        'vb_released_at'    => !empty($data['vb_released_at']) ? (string) $data['vb_released_at'] : null,
        'eligible_at'       => !empty($data['eligible_at']) ? (string) $data['eligible_at'] : null,
        'batch_id'          => absint($data['batch_id'] ?? 0),
        'freeze_reason'     => !empty($data['freeze_reason']) ? (string) $data['freeze_reason'] : null,
        'created_at'        => $now,
        'updated_at'        => $now,
    );

    $formats = array('%d', '%d', '%d', '%s', '%s', '%s', '%d', '%f', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s');
    $ok      = $wpdb->insert($table, $row, $formats);

    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Fetches a single ledger entry by ID.
 */
function mp_payouts_db_get_ledger($id) {
    global $wpdb;
    $id = absint($id);
    if ($id < 1) {
        return null;
    }

    $table = mp_payouts_ledger_table();
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id));
    return is_object($row) ? $row : null;
}

/**
 * Updates a ledger entry by ID.
 */
function mp_payouts_db_update_ledger($id, $fields) {
    global $wpdb;
    $id = absint($id);
    if ($id < 1 || !is_array($fields) || empty($fields)) {
        return false;
    }

    $fields['updated_at'] = current_time('mysql');

    $int_cols   = array('order_id', 'order_item_id', 'vendor_id', 'gross_amount', 'commission_amount', 'net_amount', 'batch_id');
    $float_cols = array('commission_pct');
    $formats    = array();
    foreach ($fields as $col => $val) {
        if (in_array($col, $int_cols, true)) {
            $formats[] = '%d';
        } elseif (in_array($col, $float_cols, true)) {
            $formats[] = '%f';
        } else {
            $formats[] = '%s';
        }
    }

    return $wpdb->update(mp_payouts_ledger_table(), $fields, array('id' => $id), $formats, array('%d')) !== false;
}

/**
 * Queries ledger entries with optional filters.
 *
 * @return object[]
 */
function mp_payouts_db_get_ledger_entries($args = array()) {
    global $wpdb;
    $args = wp_parse_args($args, array(
        'vendor_id' => 0,
        'order_id'  => 0,
        'batch_id'  => 0,
        'status'    => '',
        'item_kind' => '',
        'limit'     => 100,
        'offset'    => 0,
    ));

    $table  = mp_payouts_ledger_table();
    $where  = array('1=1');
    $params = array();

    if (absint($args['vendor_id']) > 0) {
        $where[]  = 'vendor_id = %d';
        $params[] = absint($args['vendor_id']);
    }
    if (absint($args['order_id']) > 0) {
        $where[]  = 'order_id = %d';
        $params[] = absint($args['order_id']);
    }
    if (absint($args['batch_id']) > 0) {
        $where[]  = 'batch_id = %d';
        $params[] = absint($args['batch_id']);
    }
    if ($args['status'] !== '') {
        $where[]  = 'status = %s';
        $params[] = sanitize_key((string) $args['status']);
    }
    if ($args['item_kind'] !== '') {
        $where[]  = 'item_kind = %s';
        $params[] = sanitize_key((string) $args['item_kind']);
    }

    $limit    = max(1, min(500, absint($args['limit'])));
    $offset   = max(0, absint($args['offset']));
    $sql      = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT %d OFFSET %d';
    $params[] = $limit;
    $params[] = $offset;

    $rows = $wpdb->get_results($wpdb->prepare($sql, $params));
    return is_array($rows) ? $rows : array();
}

/**
 * Fetches all ledger entries linked to a specific WooCommerce order ID.
 *
 * @return object[]
 */
function mp_payouts_db_get_ledger_by_order($order_id) {
    return mp_payouts_db_get_ledger_entries(array(
        'order_id' => absint($order_id),
        'limit'    => 100,
    ));
}

/**
 * Fetches all eligible ledger entries ready to be batched for a vendor.
 *
 * @return object[]
 */
function mp_payouts_db_get_eligible_for_vendor($vendor_id) {
    return mp_payouts_db_get_ledger_entries(array(
        'vendor_id' => absint($vendor_id),
        'status'    => 'eligible',
        'limit'     => 500,
    ));
}

/**
 * Inserts a payout batch row and returns its ID.
 */
function mp_payouts_db_insert_batch($data) {
    global $wpdb;
    $now = current_time('mysql');

    $row = array(
        'batch_code'             => sanitize_text_field((string) ($data['batch_code'] ?? '')),
        'vendor_id'              => absint($data['vendor_id'] ?? 0),
        'entries_count'          => absint($data['entries_count'] ?? 0),
        'gross_total'            => max(0, (int) ($data['gross_total'] ?? 0)),
        'commission_total'       => max(0, (int) ($data['commission_total'] ?? 0)),
        'net_subtotal'           => max(0, (int) ($data['net_subtotal'] ?? 0)),
        'billing_netting_amount' => max(0, (int) ($data['billing_netting_amount'] ?? 0)),
        'billing_cycle_ids'      => isset($data['billing_cycle_ids']) ? (string) $data['billing_cycle_ids'] : '[]',
        'payout_total'           => max(0, (int) ($data['payout_total'] ?? 0)),
        'bank_snapshot_json'     => isset($data['bank_snapshot_json']) ? (string) $data['bank_snapshot_json'] : '{}',
        'status'                 => sanitize_key((string) ($data['status'] ?? 'pending')),
        'transfer_ref'           => sanitize_text_field((string) ($data['transfer_ref'] ?? '')),
        'notes'                  => isset($data['notes']) ? (string) $data['notes'] : '',
        'paid_at'                => !empty($data['paid_at']) ? (string) $data['paid_at'] : null,
        'created_by'             => absint($data['created_by'] ?? get_current_user_id()),
        'created_at'             => $now,
        'updated_at'             => $now,
    );

    $formats = array('%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s');
    $ok      = $wpdb->insert(mp_payouts_batches_table(), $row, $formats);
    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Fetches a payout batch by ID.
 */
function mp_payouts_db_get_batch($batch_id) {
    global $wpdb;
    $batch_id = absint($batch_id);
    if ($batch_id < 1) {
        return null;
    }

    $table = mp_payouts_batches_table();
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $batch_id));
    return is_object($row) ? $row : null;
}

/**
 * Updates a payout batch by ID.
 */
function mp_payouts_db_update_batch($batch_id, $fields) {
    global $wpdb;
    $batch_id = absint($batch_id);
    if ($batch_id < 1 || !is_array($fields) || empty($fields)) {
        return false;
    }

    $fields['updated_at'] = current_time('mysql');

    $int_cols = array('vendor_id', 'entries_count', 'gross_total', 'commission_total', 'net_subtotal', 'billing_netting_amount', 'payout_total', 'created_by');
    $formats  = array();
    foreach ($fields as $col => $val) {
        $formats[] = in_array($col, $int_cols, true) ? '%d' : '%s';
    }

    return $wpdb->update(mp_payouts_batches_table(), $fields, array('id' => $batch_id), $formats, array('%d')) !== false;
}

/**
 * Queries payout batches with optional filters.
 *
 * @return object[]
 */
function mp_payouts_db_get_batches($args = array()) {
    global $wpdb;
    $args = wp_parse_args($args, array(
        'vendor_id' => 0,
        'status'    => '',
        'limit'     => 100,
    ));

    $table  = mp_payouts_batches_table();
    $where  = array('1=1');
    $params = array();

    if (absint($args['vendor_id']) > 0) {
        $where[]  = 'vendor_id = %d';
        $params[] = absint($args['vendor_id']);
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
