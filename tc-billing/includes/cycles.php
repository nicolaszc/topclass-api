<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns billing configuration for a specific vendor.
 *
 * @return array{enabled: bool, start_date: string, billing_day: int, custom_fee: int|null, effective_fee: int, first_paid_anchored: bool}
 */
function mp_billing_get_vendor_profile($vendor_id) {
    $vendor_id = absint($vendor_id);
    $settings  = mp_billing_get_settings();
    $user      = $vendor_id > 0 ? get_user_by('id', $vendor_id) : false;

    $enabled_raw = get_user_meta($vendor_id, '_mp_billing_enabled', true);
    $enabled     = ($enabled_raw === '' || $enabled_raw === '1' || $enabled_raw === true || $enabled_raw === 1);

    $start_date = trim((string) get_user_meta($vendor_id, '_mp_billing_start_date', true));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
        if ($user instanceof WP_User && !empty($user->user_registered)) {
            $ts         = strtotime($user->user_registered);
            $start_date = $ts ? gmdate('Y-m-d', $ts) : current_time('Y-m-d');
        } else {
            $start_date = current_time('Y-m-d');
        }
    }

    $billing_day = absint(get_user_meta($vendor_id, '_mp_billing_day', true));
    if ($billing_day < 1 || $billing_day > 31) {
        $billing_day = (int) substr($start_date, 8, 2);
        $billing_day = max(1, min(31, $billing_day));
    }

    $custom_raw = get_user_meta($vendor_id, '_mp_billing_custom_fee', true);
    $custom_fee = ($custom_raw !== '' && is_numeric($custom_raw)) ? max(0, (int) $custom_raw) : null;

    $effective_fee = $custom_fee !== null ? $custom_fee : (int) $settings['global_fee'];

    return array(
        'enabled'             => $enabled,
        'start_date'          => $start_date,
        'billing_day'         => $billing_day,
        'custom_fee'          => $custom_fee,
        'effective_fee'       => $effective_fee,
        'first_paid_anchored' => (get_user_meta($vendor_id, '_mp_billing_first_paid_anchored', true) === '1'),
    );
}

/**
 * Saves individual vendor billing settings.
 */
function mp_billing_save_vendor_profile($vendor_id, $data) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1 || !is_array($data)) {
        return false;
    }

    $enabled = !empty($data['enabled']) ? '1' : '0';
    update_user_meta($vendor_id, '_mp_billing_enabled', $enabled);

    if (isset($data['start_date'])) {
        $raw_date = trim((string) $data['start_date']);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw_date)) {
            $day = max(1, min(31, (int) substr($raw_date, 8, 2)));
            update_user_meta($vendor_id, '_mp_billing_start_date', $raw_date);
            update_user_meta($vendor_id, '_mp_billing_day', $day);
            update_user_meta($vendor_id, '_mp_billing_first_paid_anchored', '1');
        }
    }

    if (array_key_exists('custom_fee', $data)) {
        $raw_fee = trim((string) $data['custom_fee']);
        if ($raw_fee === '') {
            delete_user_meta($vendor_id, '_mp_billing_custom_fee');
        } else {
            $fee = max(0, (int) preg_replace('/\D+/', '', $raw_fee));
            update_user_meta($vendor_id, '_mp_billing_custom_fee', (string) $fee);
        }
    }

    return true;
}

/**
 * Computes a valid YYYY-MM-DD due date clamping the billing day to the month's length (handles 29/30/31).
 */
function mp_billing_compute_due_date($year, $month, $day) {
    $year  = (int) $year;
    $month = max(1, min(12, (int) $month));
    $day   = max(1, min(31, (int) $day));

    $days_in_month = (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year));
    $clamped_day   = min($day, $days_in_month);

    return sprintf('%04d-%02d-%02d', $year, $month, $clamped_day);
}

/**
 * Decodes extras_json safely into a normalized array of extra items.
 *
 * @return array<int, array{category: string, label: string, amount: int, recurring_id?: int, installment?: string}>
 */
function mp_billing_decode_extras($extras_json) {
    $decoded = is_string($extras_json) ? json_decode($extras_json, true) : $extras_json;
    if (!is_array($decoded)) {
        return array();
    }

    $cats  = mp_billing_get_extra_categories();
    $clean = array();
    foreach ($decoded as $item) {
        if (!is_array($item)) {
            continue;
        }
        $label  = isset($item['label']) ? trim(sanitize_text_field((string) $item['label'])) : '';
        $amount = isset($item['amount']) ? max(0, (int) $item['amount']) : 0;
        $cat    = isset($item['category']) ? sanitize_key((string) $item['category']) : 'otro';
        if (!isset($cats[$cat])) {
            $cat = 'otro';
        }
        if ($label === '' && $amount <= 0) {
            continue;
        }
        $row = array(
            'category' => $cat,
            'label'    => $label !== '' ? $label : $cats[$cat],
            'amount'   => $amount,
        );
        if (!empty($item['recurring_id'])) {
            $row['recurring_id'] = absint($item['recurring_id']);
        }
        if (!empty($item['installment'])) {
            $row['installment'] = sanitize_text_field((string) $item['installment']);
        }
        $clean[] = $row;
    }

    return $clean;
}

/**
 * Recalculates extras_total, total_amount, and status for a billing cycle.
 */
function mp_billing_recalculate_cycle($cycle_id) {
    $cycle = mp_billing_db_get_cycle($cycle_id);
    if (!$cycle) {
        return null;
    }

    $extras       = mp_billing_decode_extras($cycle->extras_json);
    $extras_total = 0;
    foreach ($extras as $item) {
        $extras_total += (int) $item['amount'];
    }

    $base_fee     = max(0, (int) $cycle->base_fee);
    $late_fee     = max(0, (int) $cycle->late_fee);
    $total_amount = max(0, $base_fee + $extras_total + $late_fee);

    $status = (string) $cycle->status;
    if (!in_array($status, array('paid', 'waived'), true)) {
        $settings = mp_billing_get_settings();
        $today_ts = strtotime(current_time('Y-m-d') . ' 00:00:00');
        $due_ts   = strtotime((string) $cycle->due_date . ' 00:00:00');
        $days_rem = $due_ts ? (int) floor(($due_ts - $today_ts) / DAY_IN_SECONDS) : 0;

        if ($due_ts && $today_ts > $due_ts) {
            $status = 'overdue';
        } elseif (!empty($cycle->deferred_at)) {
            $status = 'deferred';
        } elseif ($days_rem <= (int) $settings['reminder_days_before']) {
            $status = 'due';
        } else {
            $status = 'upcoming';
        }
    }

    mp_billing_db_update_cycle($cycle->id, array(
        'extras_json'  => wp_json_encode($extras),
        'extras_total' => $extras_total,
        'total_amount' => $total_amount,
        'status'       => $status,
    ));

    return mp_billing_db_get_cycle($cycle->id);
}

/**
 * Ensures the vendor's active billing cycle exists and returns it.
 * If an older unpaid cycle exists, it stays surfaced until settled so balances are never skipped.
 */
function mp_billing_ensure_current_cycle($vendor_id) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return null;
    }

    $current_period = current_time('Y-m');
    $current_cycle  = mp_billing_db_get_cycle_by_vendor_period($vendor_id, $current_period);

    if (!$current_cycle) {
        $profile = mp_billing_get_vendor_profile($vendor_id);
        $year    = (int) substr($current_period, 0, 4);
        $month   = (int) substr($current_period, 5, 2);
        $due     = mp_billing_compute_due_date($year, $month, $profile['billing_day']);

        $extras       = array();
        $extras_total = 0;

        // Attach active recurring/installment extras once upon creating the cycle.
        $recurring_rows = mp_billing_db_get_recurring_for_vendor($vendor_id, true);
        foreach ($recurring_rows as $rec) {
            $next_num = (int) $rec->installments_billed + 1;
            $total_n  = (int) $rec->installments_total;
            $label    = $total_n > 1
                ? sprintf('%s (Cuota %d/%d)', $rec->label, $next_num, $total_n)
                : (string) $rec->label;

            $extras[] = array(
                'category'     => (string) $rec->category,
                'label'        => $label,
                'amount'       => max(0, (int) $rec->amount),
                'recurring_id' => (int) $rec->id,
                'installment'  => sprintf('%d/%d', $next_num, $total_n),
            );
            $extras_total += max(0, (int) $rec->amount);

            $still_active = ($next_num < $total_n) ? 1 : 0;
            mp_billing_db_update_recurring($rec->id, array(
                'installments_billed' => $next_num,
                'active'              => $still_active,
            ));
        }

        $cycle_id = mp_billing_db_insert_cycle(array(
            'vendor_id'         => $vendor_id,
            'period'            => $current_period,
            'due_date'          => $due,
            'original_due_date' => $due,
            'base_fee'          => (int) $profile['effective_fee'],
            'extras_json'       => wp_json_encode($extras),
            'extras_total'      => $extras_total,
            'late_fee'          => 0,
            'total_amount'      => (int) $profile['effective_fee'] + $extras_total,
            'status'            => 'upcoming',
        ));

        if ($cycle_id > 0) {
            $current_cycle = mp_billing_recalculate_cycle($cycle_id);
        }
    } else {
        $current_cycle = mp_billing_recalculate_cycle($current_cycle->id);
    }

    $oldest_unpaid = mp_billing_db_get_oldest_unpaid_cycle($vendor_id);
    if ($oldest_unpaid) {
        return mp_billing_recalculate_cycle($oldest_unpaid->id);
    }

    return $current_cycle;
}

/**
 * Resolves the template ID for a billing event (plugin setting first, then tc-messaging trigger fallback).
 */
function mp_billing_resolve_template_id($event_key) {
    $settings = mp_billing_get_settings();
    $map      = array(
        'payment_reminder'  => 'reminder_template_id',
        'payment_overdue'   => 'overdue_template_id',
        'payment_confirmed' => 'confirmed_template_id',
        'payment_deferred'  => 'deferred_template_id',
    );

    if (isset($map[$event_key])) {
        $configured = absint($settings[$map[$event_key]] ?? 0);
        if ($configured > 0 && get_post_status($configured) === 'publish') {
            return $configured;
        }
    }

    if (function_exists('mp_messaging_get_template_by_trigger')) {
        return mp_messaging_get_template_by_trigger($event_key);
    }

    return 0;
}

/**
 * Builds placeholder variables array for tc-messaging templates.
 */
function mp_billing_build_template_vars($vendor_id, $cycle) {
    $name   = mp_billing_get_vendor_display_name($vendor_id);
    $extras = mp_billing_decode_extras($cycle->extras_json);
    $cats   = mp_billing_get_extra_categories();

    $extras_parts = array();
    foreach ($extras as $item) {
        $cat_label      = isset($cats[$item['category']]) ? $cats[$item['category']] : 'Cargo';
        $extras_parts[] = sprintf('%s (%s): %s', $item['label'], $cat_label, mp_billing_format_clp($item['amount']));
    }
    $extras_text = !empty($extras_parts) ? implode(', ', $extras_parts) : 'Sin cargos adicionales';

    $today_ts   = strtotime(current_time('Y-m-d') . ' 00:00:00');
    $due_ts     = strtotime((string) $cycle->due_date . ' 00:00:00');
    $days_late  = ($due_ts && $today_ts > $due_ts) ? (int) floor(($today_ts - $due_ts) / DAY_IN_SECONDS) : 0;
    $due_format = $due_ts ? wp_date('d/m/Y', $due_ts) : (string) $cycle->due_date;

    $site_name = trim((string) get_bloginfo('name'));
    if ($site_name === '') {
        $site_name = 'Plataforma';
    }

    $pay_target = admin_url('profile.php#mp-vendor-billing-card');
    $pay_sso    = function_exists('mp_site_create_wp_sso_url')
        ? mp_site_create_wp_sso_url($vendor_id, $pay_target, 72 * HOUR_IN_SECONDS)
        : $pay_target;

    return array(
        'nombre'            => $name,
        'monto_total'       => mp_billing_format_clp($cycle->total_amount),
        'fee_base'          => mp_billing_format_clp($cycle->base_fee),
        'extras'            => $extras_text,
        'multa'             => mp_billing_format_clp($cycle->late_fee),
        'fecha_vencimiento' => $due_format,
        'link_pago'         => $pay_sso,
        'link_pago_directo' => $pay_sso,
        'link_activacion'   => '',
        'dias_atraso'       => (string) $days_late,
        'sitio'             => $site_name,
    );
}

/**
 * Applies a single-use deferral (+N days) with immediate symbolic late fee to a billing cycle.
 * Keeps original_due_date untouched so the next month returns to the vendor's original billing day.
 *
 * @return object|WP_Error Updated cycle object or error.
 */
function mp_billing_request_deferral($cycle_id, $vendor_id, $actor = 'vendor') {
    $cycle = mp_billing_db_get_cycle($cycle_id);
    if (!$cycle) {
        return new WP_Error('cycle_not_found', 'Ciclo de cobro no encontrado.');
    }

    if (absint($cycle->vendor_id) !== absint($vendor_id) && !mp_billing_current_user_can()) {
        return new WP_Error('forbidden', 'No tienes permisos para aplazar este ciclo.');
    }

    if (in_array($cycle->status, array('paid', 'waived'), true)) {
        return new WP_Error('already_paid', 'Este ciclo ya está pagado o condonado.');
    }

    if (!empty($cycle->deferred_at)) {
        return new WP_Error('already_deferred', 'Ya utilizaste el aplazamiento disponible para este ciclo.');
    }

    $settings   = mp_billing_get_settings();
    $defer_days = max(1, (int) $settings['defer_days']);
    $defer_fee  = max(0, (int) $settings['defer_fee']);

    $base_ts = strtotime((string) $cycle->due_date . ' 00:00:00');
    if (!$base_ts) {
        $base_ts = strtotime(current_time('Y-m-d') . ' 00:00:00');
    }
    $new_due_date = gmdate('Y-m-d', $base_ts + ($defer_days * DAY_IN_SECONDS));

    $note_line = sprintf(
        '[%s] Aplazamiento de +%d días solicitado (%s). Multa aplicada: %s.',
        current_time('d/m/Y H:i'),
        $defer_days,
        sanitize_text_field((string) $actor),
        mp_billing_format_clp($defer_fee)
    );
    $notes = trim((string) $cycle->notes);
    $notes = $notes !== '' ? ($notes . "\n" . $note_line) : $note_line;

    mp_billing_db_update_cycle($cycle->id, array(
        'due_date'    => $new_due_date,
        'late_fee'    => $defer_fee,
        'deferred_at' => current_time('mysql'),
        'defer_days'  => $defer_days,
        'notes'       => $notes,
    ));

    $updated = mp_billing_recalculate_cycle($cycle->id);

    if ($updated && function_exists('mp_messaging_send')) {
        $tpl_id = mp_billing_resolve_template_id('payment_deferred');
        if ($tpl_id > 0) {
            mp_messaging_send(
                $tpl_id,
                $updated->vendor_id,
                'email',
                mp_billing_build_template_vars($updated->vendor_id, $updated),
                array(
                    'context_module' => 'billing',
                    'context_ref'    => 'cycle_' . $updated->id . '_deferred',
                )
            );
        }
    }

    if ($updated && function_exists('mp_site_send_admin_alert')) {
        $vendor_name = mp_billing_get_vendor_display_name($updated->vendor_id);
        $msg         = sprintf(
            "Vendor: %s\nPeriodo: %s\nNuevo vencimiento: %s (+%d días)\nMulta aplicada: %s\nTotal actualizado: %s",
            $vendor_name,
            $updated->period,
            $new_due_date,
            $defer_days,
            mp_billing_format_clp($defer_fee),
            mp_billing_format_clp($updated->total_amount)
        );
        mp_site_send_admin_alert('billing_defer_' . $updated->id, 'Aplazamiento de pago solicitado', $msg, 0);
    }

    return $updated;
}

/**
 * Marks a billing cycle as paid (or waived), idempotently.
 * Anchors the vendor's billing day on their very first recorded payment if not already anchored.
 *
 * @return object|WP_Error
 */
function mp_billing_mark_cycle_paid($cycle_id, $method = 'transferencia', $mp_payment_id = '', $notes = '', $as_waived = false) {
    $cycle = mp_billing_db_get_cycle($cycle_id);
    if (!$cycle) {
        return new WP_Error('cycle_not_found', 'Ciclo de cobro no encontrado.');
    }

    if (in_array($cycle->status, array('paid', 'waived'), true)) {
        return $cycle;
    }

    $method     = sanitize_key((string) $method);
    $new_status = ($as_waived || $method === 'condonado') ? 'waived' : 'paid';
    $now        = current_time('mysql');

    $existing_notes = trim((string) $cycle->notes);
    $clean_notes    = trim(sanitize_textarea_field((string) $notes));
    if ($clean_notes !== '') {
        $combined_notes = $existing_notes !== ''
            ? $existing_notes . "\n[" . current_time('d/m/Y H:i') . '] ' . $clean_notes
            : '[' . current_time('d/m/Y H:i') . '] ' . $clean_notes;
    } else {
        $combined_notes = $existing_notes;
    }

    $update = array(
        'status'         => $new_status,
        'paid_at'        => $now,
        'payment_method' => $method,
        'notes'          => $combined_notes,
    );
    if ($mp_payment_id !== '') {
        $update['mp_payment_id'] = sanitize_text_field((string) $mp_payment_id);
    }

    mp_billing_db_update_cycle($cycle->id, $update);

    // Anchor billing day on the vendor's first payment if not explicitly locked/anchored before.
    if ($new_status === 'paid' && get_user_meta($cycle->vendor_id, '_mp_billing_first_paid_anchored', true) !== '1') {
        $pay_date = current_time('Y-m-d');
        $pay_day  = max(1, min(31, (int) current_time('j')));
        update_user_meta($cycle->vendor_id, '_mp_billing_start_date', $pay_date);
        update_user_meta($cycle->vendor_id, '_mp_billing_day', $pay_day);
        update_user_meta($cycle->vendor_id, '_mp_billing_first_paid_anchored', '1');
    }

    $updated = mp_billing_db_get_cycle($cycle->id);

    if ($updated && $new_status === 'paid' && function_exists('mp_messaging_send')) {
        $tpl_id = mp_billing_resolve_template_id('payment_confirmed');
        if ($tpl_id > 0) {
            mp_messaging_send(
                $tpl_id,
                $updated->vendor_id,
                'email',
                mp_billing_build_template_vars($updated->vendor_id, $updated),
                array(
                    'context_module' => 'billing',
                    'context_ref'    => 'cycle_' . $updated->id . '_confirmed',
                )
            );
        }
    }

    if ($updated && $method === 'mercadopago' && function_exists('mp_site_send_admin_alert')) {
        $vendor_name = mp_billing_get_vendor_display_name($updated->vendor_id);
        $msg         = sprintf(
            "Vendor: %s\nPeriodo: %s\nMonto: %s\nMercado Pago ID: %s",
            $vendor_name,
            $updated->period,
            mp_billing_format_clp($updated->total_amount),
            $mp_payment_id !== '' ? $mp_payment_id : 'N/A'
        );
        mp_site_send_admin_alert('billing_paid_' . $updated->id, 'Pago de fee recibido (Mercado Pago)', $msg, 0);
    }

    return $updated;
}

/**
 * Re-opens a paid/waived cycle if admin needs to revert a mistake.
 */
function mp_billing_reopen_cycle($cycle_id) {
    $cycle = mp_billing_db_get_cycle($cycle_id);
    if (!$cycle) {
        return null;
    }

    mp_billing_db_update_cycle($cycle->id, array(
        'status'         => 'upcoming',
        'paid_at'        => null,
        'payment_method' => '',
    ));

    return mp_billing_recalculate_cycle($cycle->id);
}
