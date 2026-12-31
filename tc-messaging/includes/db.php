<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns the full table name for message send logs.
 */
function mp_messaging_logs_table() {
    global $wpdb;
    return $wpdb->prefix . 'mp_message_logs';
}

/**
 * Creates or upgrades the message logs table using dbDelta.
 */
function mp_messaging_upgrade_db() {
    global $wpdb;

    $table   = mp_messaging_logs_table();
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        template_id bigint(20) unsigned NOT NULL DEFAULT 0,
        template_title varchar(191) NOT NULL DEFAULT '',
        category_slug varchar(100) NOT NULL DEFAULT '',
        recipient_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        recipient_name varchar(191) NOT NULL DEFAULT '',
        recipient_contact varchar(191) NOT NULL DEFAULT '',
        channel varchar(32) NOT NULL DEFAULT '',
        context_module varchar(64) NOT NULL DEFAULT '',
        context_ref varchar(128) NOT NULL DEFAULT '',
        subject varchar(255) NOT NULL DEFAULT '',
        body_preview text NOT NULL,
        status varchar(32) NOT NULL DEFAULT '',
        error_message text NULL,
        sent_by bigint(20) unsigned NOT NULL DEFAULT 0,
        sent_at datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY recipient_sent (recipient_user_id, sent_at),
        KEY context_lookup (context_module, context_ref, channel),
        KEY template_id (template_id),
        KEY sent_at (sent_at)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    update_option('mp_messaging_db_version', MP_MESSAGING_DB_VERSION, false);
}

/**
 * Runs DB upgrade automatically if plugin code was updated via rsync.
 */
function mp_messaging_maybe_upgrade_db() {
    if (get_option('mp_messaging_db_version') !== MP_MESSAGING_DB_VERSION) {
        mp_messaging_upgrade_db();
    }
}
add_action('plugins_loaded', 'mp_messaging_maybe_upgrade_db', 5);

/**
 * Inserts a new log record and returns its inserted ID (or 0 on failure).
 */
function mp_messaging_insert_log($data) {
    global $wpdb;

    if (!is_array($data)) {
        return 0;
    }

    $row = array(
        'template_id'       => isset($data['template_id']) ? absint($data['template_id']) : 0,
        'template_title'    => isset($data['template_title']) ? mb_substr(sanitize_text_field((string) $data['template_title']), 0, 191) : '',
        'category_slug'     => isset($data['category_slug']) ? mb_substr(sanitize_title((string) $data['category_slug']), 0, 100) : '',
        'recipient_user_id' => isset($data['recipient_user_id']) ? absint($data['recipient_user_id']) : 0,
        'recipient_name'    => isset($data['recipient_name']) ? mb_substr(sanitize_text_field((string) $data['recipient_name']), 0, 191) : '',
        'recipient_contact' => isset($data['recipient_contact']) ? mb_substr(sanitize_text_field((string) $data['recipient_contact']), 0, 191) : '',
        'channel'           => isset($data['channel']) ? sanitize_key((string) $data['channel']) : '',
        'context_module'    => isset($data['context_module']) ? sanitize_key((string) $data['context_module']) : '',
        'context_ref'       => isset($data['context_ref']) ? mb_substr(sanitize_text_field((string) $data['context_ref']), 0, 128) : '',
        'subject'           => isset($data['subject']) ? mb_substr(sanitize_text_field((string) $data['subject']), 0, 255) : '',
        'body_preview'      => isset($data['body_preview']) ? mb_substr((string) $data['body_preview'], 0, 2000) : '',
        'status'            => isset($data['status']) ? sanitize_key((string) $data['status']) : '',
        'error_message'     => isset($data['error_message']) && $data['error_message'] !== '' ? mb_substr(sanitize_text_field((string) $data['error_message']), 0, 1000) : null,
        'sent_by'           => isset($data['sent_by']) ? absint($data['sent_by']) : get_current_user_id(),
        'sent_at'           => isset($data['sent_at']) && $data['sent_at'] !== '' ? (string) $data['sent_at'] : current_time('mysql'),
    );

    $formats = array('%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s');
    $ok      = $wpdb->insert(mp_messaging_logs_table(), $row, $formats);

    return $ok ? (int) $wpdb->insert_id : 0;
}

/**
 * Queries message logs with optional filters.
 *
 * @param array<string, mixed> $args Query arguments.
 * @return array<int, object>
 */
function mp_messaging_get_logs($args = array()) {
    global $wpdb;

    $defaults = array(
        'recipient_user_id' => 0,
        'context_module'    => '',
        'context_ref'       => '',
        'channel'           => '',
        'status'            => '',
        'limit'             => 50,
        'offset'            => 0,
    );
    $args = wp_parse_args($args, $defaults);

    $table  = mp_messaging_logs_table();
    $where  = array('1=1');
    $params = array();

    if (absint($args['recipient_user_id']) > 0) {
        $where[]  = 'recipient_user_id = %d';
        $params[] = absint($args['recipient_user_id']);
    }
    if ($args['context_module'] !== '') {
        $where[]  = 'context_module = %s';
        $params[] = sanitize_key((string) $args['context_module']);
    }
    if ($args['context_ref'] !== '') {
        $where[]  = 'context_ref = %s';
        $params[] = (string) $args['context_ref'];
    }
    if ($args['channel'] !== '') {
        $where[]  = 'channel = %s';
        $params[] = sanitize_key((string) $args['channel']);
    }
    if ($args['status'] !== '') {
        $where[]  = 'status = %s';
        $params[] = sanitize_key((string) $args['status']);
    }

    $limit  = max(1, min(500, absint($args['limit'])));
    $offset = max(0, absint($args['offset']));

    $sql      = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . ' ORDER BY sent_at DESC, id DESC LIMIT %d OFFSET %d';
    $params[] = $limit;
    $params[] = $offset;

    $prepared = $wpdb->prepare($sql, $params);
    $rows     = $wpdb->get_results($prepared);

    return is_array($rows) ? $rows : array();
}

/**
 * Returns the most recent message log entry for a user (optionally scoped to a module).
 */
function mp_messaging_get_last_log_for_user($user_id, $context_module = '') {
    $rows = mp_messaging_get_logs(array(
        'recipient_user_id' => absint($user_id),
        'context_module'    => $context_module,
        'limit'             => 1,
    ));

    return !empty($rows) ? $rows[0] : null;
}

/**
 * Checks whether a message with the given context and channel was already successfully logged/sent.
 */
function mp_messaging_already_sent($context_module, $context_ref, $channel, $template_id = 0) {
    global $wpdb;

    $table  = mp_messaging_logs_table();
    $where  = array(
        'context_module = %s',
        'context_ref = %s',
        'channel = %s',
        "status IN ('sent', 'manual_wa', 'manual_tg')",
    );
    $params = array(
        sanitize_key((string) $context_module),
        (string) $context_ref,
        sanitize_key((string) $channel),
    );

    if (absint($template_id) > 0) {
        $where[]  = 'template_id = %d';
        $params[] = absint($template_id);
    }

    $sql   = "SELECT id FROM {$table} WHERE " . implode(' AND ', $where) . ' LIMIT 1';
    $found = $wpdb->get_var($wpdb->prepare($sql, $params));

    return !empty($found);
}
