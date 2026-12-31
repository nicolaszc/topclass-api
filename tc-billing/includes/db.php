<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns full table name for monthly billing cycles.
 */
function mp_billing_cycles_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_billing_cycles';
}

/**
 * Returns full table name for recurring / installment extra charges.
 */
function mp_billing_recurring_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_billing_recurring_extras';
}

/**
 * Creates or upgrades billing tables via dbDelta.
 */
function mp_billing_upgrade_db() {
    global $wpdb;

    $cycles_table    = mp_billing_cycles_table();
    $recurring_table = mp_billing_recurring_table();
    $charset         = $wpdb->get_charset_collate();

    $sql_cycles = "CREATE TABLE {$cycles_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        vendor_id bigint(20) unsigned NOT NULL,
        period char(7) NOT NULL,
        due_date date NOT NULL,
        original_due_date date NOT NULL,
        base_fee int(11) NOT NULL DEFAULT 0,
        extras_json longtext NULL,
        extras_total int(11) NOT NULL DEFAULT 0,
        late_fee int(11) NOT NULL DEFAULT 0,
        total_amount int(11) NOT NULL DEFAULT 0,
        status varchar(24) NOT NULL DEFAULT 'upcoming',
        deferred_at datetime NULL,
        defer_days smallint(5) unsigned NOT NULL DEFAULT 0,
        paid_at datetime NULL,
        payment_method varchar(32) NOT NULL DEFAULT '',
        mp_preference_id varchar(128) NOT NULL DEFAULT '',
        mp_payment_id varchar(128) NOT NULL DEFAULT '',
        notes text NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY vendor_period (vendor_id, period),
        KEY status_due (status, due_date),
        KEY vendor_status (vendor_id, status)
    ) {$charset};";

    $sql_recurring = "CREATE TABLE {$recurring_table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        vendor_id bigint(20) unsigned NOT NULL,
        category varchar(32) NOT NULL DEFAULT 'otro',
        label varchar(191) NOT NULL,
        amount int(11) NOT NULL DEFAULT 0,
        installments_total smallint(5) unsigned NOT NULL DEFAULT 1,
        installments_billed smallint(5) unsigned NOT NULL DEFAULT 0,
        active tinyint(1) NOT NULL DEFAULT 1,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY vendor_active (vendor_id, active)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_cycles);
    dbDelta($sql_recurring);

    update_option('mp_billing_db_version', MP_BILLING_DB_VERSION, false);
}

/**
 * Runs DB upgrade automatically if plugin code was updated via rsync.
 */
function mp_billing_maybe_upgrade_db() {
    if (get_option('mp_billing_db_version') !== MP_BILLING_DB_VERSION) {
        mp_billing_upgrade_db();
    }
}
add_action('plugins_loaded', 'mp_billing_maybe_upgrade_db', 5);

/**
 * Fetches a single billing cycle by ID.
 */
function mp_billing_db_get_cycle($cycle_id) {
    global $wpdb;
    $cycle_id = absint($cycle_id);
    if ($cycle_id < 1) {
        return null;
    }

    $table = mp_billing_cycles_table();
    $row   = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $cycle_id));
    return is_object($row) ? $row : null;
}

/**
 * Fetches a single billing cycle by vendor ID and period (YYYY-MM).
 */
function mp_billing_db_get_cycle_by_vendor_period($vendor_id, $period) {
    global $wpdb;
    $vendor_id = absint($vendor_id);
    $period    = trim((string) $period);
    if ($vendor_id < 1 || !preg_match('/^\d{4}-\d{2}$/', $period)) {
        return null;
    }

    $table = mp_billing_cycles_table();
    $row   = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM {$table} WHERE vendor_id = %d AND period = %s LIMIT 1", $vendor_id, $period)
    );
    return is_object($row) ? $row : null;
}

/**
 * Fetches all billing cycles for a vendor ordered by period descending.
 *
 * @return object[]
 */
function mp_billing_db_get_vendor_cycles($vendor_id, $limit = 36) {
    global $wpdb;
    $vendor_id = absint($vendor_id);
    $limit     = max(1, min(120, absint($limit)));
    if ($vendor_id < 1) {
        return array();
    }

    $table = mp_billing_cycles_table();
    $rows  = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM {$table} WHERE vendor_id = %d ORDER BY period DESC, id DESC LIMIT %d", $vendor_id, $limit)
    );
    return is_array($rows) ? $rows : array();
}

/**
 * Fetches the oldest unpaid/unwaived cycle for a vendor, or null if all clear.
 */
function mp_billing_db_get_oldest_unpaid_cycle($vendor_id) {
    global $wpdb;
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return null;
    }

    $table = mp_billing_cycles_table();
    $row   = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$table} WHERE vendor_id = %d AND status NOT IN ('paid', 'waived') ORDER BY due_date ASC, id ASC LIMIT 1",
            $vendor_id
        )
    );
    return is_object($row) ? $row : null;
}

/**
 * Inserts a billing cycle row and returns its ID (or 0 on failure).
 */
function mp_billing_db_insert_cycle($data) {
    global $wpdb;
    $now = current_time('mysql');

    $row = array(
        'vendor_id'         => absint($data['vendor_id'] ?? 0),
        'period'            => (string) ($data['period'] ?? ''),
        'due_date'          => (string) ($data['due_date'] ?? ''),
        'original_due_date' => (string) ($data['original_due_date'] ?? ($data['due_date'] ?? '')),
        'base_fee'          => max(0, (int) ($data['base_fee'] ?? 0)),
        'extras_json'       => isset($data['extras_json']) ? (string) $data['extras_json'] : '[]',
        'extras_total'      => max(0, (int) ($data['extras_total'] ?? 0)),
        'late_fee'          => max(0, (int) ($data['late_fee'] ?? 0)),
        'total_amount'      => max(0, (int) ($data['total_amount'] ?? 0)),
        'status'            => sanitize_key((string) ($data['status'] ?? 'upcoming')),
        'deferred_at'       => !empty($data['deferred_at']) ? (string) $data['deferred_at'] : null,
        'defer_days'        => absint($data['defer_days'] ?? 0),
        'paid_at'           => !empty($data['paid_at']) ? (string) $data['paid_at'] : null,
        'payment_method'    => sanitize_key((string) ($data['payment_method'] ?? '')),
        'mp_preference_id'  => sanitize_text_field((string) ($data['mp_preference_id'] ?? '')),
        'mp_payment_id'     => sanitize_text_field((string) ($data['mp_payment_id'] ?? '')),
        'notes'             => isset($data['notes']) ? (string) $data['notes'] : '',
        'created_at'        => $now,
        'updated_at'        => $now,
    );

    $formats = array('%d', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s');
    $ok      = $wpdb->insert(mp_billing_cycles_table(), $row, $formats);
    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Updates a billing cycle row by ID.
 */
function mp_billing_db_update_cycle($cycle_id, $fields) {
    global $wpdb;
    $cycle_id = absint($cycle_id);
    if ($cycle_id < 1 || !is_array($fields) || empty($fields)) {
        return false;
    }

    $fields['updated_at'] = current_time('mysql');

    $int_cols = array('vendor_id', 'base_fee', 'extras_total', 'late_fee', 'total_amount', 'defer_days');
    $formats  = array();
    foreach ($fields as $col => $val) {
        $formats[] = in_array($col, $int_cols, true) ? '%d' : '%s';
    }

    $updated = $wpdb->update(
        mp_billing_cycles_table(),
        $fields,
        array('id' => $cycle_id),
        $formats,
        array('%d')
    );

    return $updated !== false;
}

/**
 * Fetches recurring/installment extras for a vendor.
 *
 * @return object[]
 */
function mp_billing_db_get_recurring_for_vendor($vendor_id, $active_only = false) {
    global $wpdb;
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return array();
    }

    $table = mp_billing_recurring_table();
    if ($active_only) {
        $sql = $wpdb->prepare(
            "SELECT * FROM {$table} WHERE vendor_id = %d AND active = 1 AND installments_billed < installments_total ORDER BY id ASC",
            $vendor_id
        );
    } else {
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE vendor_id = %d ORDER BY active DESC, id DESC", $vendor_id);
    }

    $rows = $wpdb->get_results($sql);
    return is_array($rows) ? $rows : array();
}

/**
 * Inserts a recurring/installment extra charge and returns its ID.
 */
function mp_billing_db_insert_recurring($data) {
    global $wpdb;
    $row = array(
        'vendor_id'           => absint($data['vendor_id'] ?? 0),
        'category'            => sanitize_key((string) ($data['category'] ?? 'otro')),
        'label'               => mb_substr(sanitize_text_field((string) ($data['label'] ?? '')), 0, 191),
        'amount'              => max(0, (int) ($data['amount'] ?? 0)),
        'installments_total'  => max(1, min(120, absint($data['installments_total'] ?? 1))),
        'installments_billed' => max(0, absint($data['installments_billed'] ?? 0)),
        'active'              => isset($data['active']) ? (int) (bool) $data['active'] : 1,
        'created_at'          => current_time('mysql'),
    );

    $formats = array('%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s');
    $ok      = $wpdb->insert(mp_billing_recurring_table(), $row, $formats);
    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Updates a recurring/installment extra charge by ID.
 */
function mp_billing_db_update_recurring($id, $fields) {
    global $wpdb;
    $id = absint($id);
    if ($id < 1 || !is_array($fields) || empty($fields)) {
        return false;
    }

    $int_cols = array('vendor_id', 'amount', 'installments_total', 'installments_billed', 'active');
    $formats  = array();
    foreach ($fields as $col => $val) {
        $formats[] = in_array($col, $int_cols, true) ? '%d' : '%s';
    }

    return $wpdb->update(mp_billing_recurring_table(), $fields, array('id' => $id), $formats, array('%d')) !== false;
}

/**
 * Deletes a recurring/installment extra charge by ID.
 */
function mp_billing_db_delete_recurring($id, $vendor_id = 0) {
    global $wpdb;
    $id        = absint($id);
    $vendor_id = absint($vendor_id);
    if ($id < 1) {
        return false;
    }

    if ($vendor_id > 0) {
        return $wpdb->delete(mp_billing_recurring_table(), array('id' => $id, 'vendor_id' => $vendor_id), array('%d', '%d')) !== false;
    }

    return $wpdb->delete(mp_billing_recurring_table(), array('id' => $id), array('%d')) !== false;
}
