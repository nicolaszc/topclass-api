<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns unpaid tc-billing cycles eligible for netting against a vendor payout.
 *
 * @return array{amount: int, cycles: object[]}
 */
function mp_payouts_get_vendor_billing_debt($vendor_id) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1 || !function_exists('mp_billing_db_get_vendor_cycles')) {
        return array('amount' => 0, 'cycles' => array());
    }

    $cycles = mp_billing_db_get_vendor_cycles($vendor_id, 24);
    $owed   = array();
    $total  = 0;

    foreach ($cycles as $cycle) {
        if (!in_array($cycle->status, array('overdue', 'due', 'deferred'), true)) {
            continue;
        }
        $amt = max(0, (int) $cycle->total_amount);
        if ($amt <= 0) {
            continue;
        }
        $owed[] = $cycle;
        $total += $amt;
    }

    // Oldest due date first for netting priority.
    usort($owed, function ($a, $b) {
        return strcmp((string) $a->due_date, (string) $b->due_date);
    });

    return array(
        'amount' => $total,
        'cycles' => $owed,
    );
}

/**
 * Creates a settlement batch for all eligible ledger rows of a vendor.
 *
 * @return object|WP_Error Created batch row or error.
 */
function mp_payouts_create_batch_for_vendor($vendor_id, $apply_netting = false, $bypass_cooldown = false) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return new WP_Error('invalid_vendor', 'Vendor inválida.');
    }

    mp_payouts_reconcile_statuses();

    $entries = mp_payouts_db_get_eligible_for_vendor($vendor_id);
    if (empty($entries)) {
        return new WP_Error('no_eligible', 'Esta vendor no tiene saldo maduro listo para transferir.');
    }

    $bank = mp_payouts_get_vendor_bank($vendor_id, true);
    if (!$bank['is_complete']) {
        return new WP_Error('bank_incomplete', 'La vendor aún no completa sus datos bancarios.');
    }

    if ($bank['in_cooldown'] && !$bypass_cooldown) {
        return new WP_Error(
            'bank_cooldown',
            sprintf('Cuenta bancaria modificada recientemente. En resguardo antifraude hasta %s.', $bank['cooldown_until'])
        );
    }

    $gross_total      = 0;
    $commission_total = 0;
    $net_subtotal     = 0;
    $entry_ids        = array();

    foreach ($entries as $entry) {
        $gross_total      += (int) $entry->gross_amount;
        $commission_total += (int) $entry->commission_amount;
        $net_subtotal     += (int) $entry->net_amount;
        $entry_ids[]       = (int) $entry->id;
    }

    $netting_amount = 0;
    $netted_ids     = array();
    if ($apply_netting) {
        $debt = mp_payouts_get_vendor_billing_debt($vendor_id);
        foreach ($debt['cycles'] as $cycle) {
            $amt = max(0, (int) $cycle->total_amount);
            if ($amt > 0 && ($netting_amount + $amt) <= $net_subtotal) {
                $netting_amount += $amt;
                $netted_ids[]    = (int) $cycle->id;
            }
        }
    }

    $payout_total = max(0, $net_subtotal - $netting_amount);
    $batch_code   = sprintf('REM-%s-%04d', current_time('Ym'), wp_rand(1000, 9999));

    $snapshot = array(
        'country'       => $bank['country'],
        'holder_name'   => $bank['holder_name'],
        'tax_id'        => $bank['tax_id'],
        'bank_name'     => $bank['bank_name'],
        'account_type'  => $bank['account_type'],
        'account_num'   => mp_payouts_encrypt_secret($bank['account_number']),
        'account_mask'  => $bank['account_masked'],
        'receipt_email' => $bank['receipt_email'],
    );

    $batch_id = mp_payouts_db_insert_batch(array(
        'batch_code'             => $batch_code,
        'vendor_id'              => $vendor_id,
        'entries_count'          => count($entry_ids),
        'gross_total'            => $gross_total,
        'commission_total'       => $commission_total,
        'net_subtotal'           => $net_subtotal,
        'billing_netting_amount' => $netting_amount,
        'billing_cycle_ids'      => wp_json_encode($netted_ids),
        'payout_total'           => $payout_total,
        'bank_snapshot_json'     => wp_json_encode($snapshot),
        'status'                 => 'pending',
    ));

    if ($batch_id < 1) {
        return new WP_Error('db_error', 'No se pudo crear el lote de liquidación.');
    }

    foreach ($entry_ids as $eid) {
        mp_payouts_db_update_ledger($eid, array(
            'status'   => 'batched',
            'batch_id' => $batch_id,
        ));
    }

    return mp_payouts_db_get_batch($batch_id);
}

/**
 * Marks a settlement batch as paid (transferred), closes linked ledger rows and netted billing cycles,
 * and triggers notification email via tc-messaging when available.
 *
 * @return object|WP_Error
 */
function mp_payouts_mark_batch_paid($batch_id, $transfer_ref = '', $notes = '') {
    $batch = mp_payouts_db_get_batch($batch_id);
    if (!$batch) {
        return new WP_Error('batch_not_found', 'Lote de liquidación no encontrado.');
    }

    if ($batch->status === 'paid') {
        return $batch;
    }

    if ($batch->status === 'cancelled') {
        return new WP_Error('batch_cancelled', 'No se puede pagar un lote cancelado.');
    }

    /**
     * Hook for future automated payout API providers (Fintoc, Shinkansen, Wise, dLocal, MP Transfers).
     * Return true on success, WP_Error/string on failure, or null for manual bank transfer confirmation.
     */
    $auto_exec = apply_filters('mp_payouts_execute_batch', null, $batch);
    if (is_wp_error($auto_exec)) {
        return $auto_exec;
    }
    if (is_string($auto_exec) && $auto_exec !== '') {
        return new WP_Error('payout_api_error', $auto_exec);
    }

    $now      = current_time('mysql');
    $cleanRef = sanitize_text_field((string) $transfer_ref);
    $cleanNt  = sanitize_textarea_field((string) $notes);

    mp_payouts_db_update_batch($batch->id, array(
        'status'       => 'paid',
        'paid_at'      => $now,
        'transfer_ref' => $cleanRef,
        'notes'        => $cleanNt,
    ));

    // Mark linked ledger entries paid.
    global $wpdb;
    $wpdb->query(
        $wpdb->prepare(
            'UPDATE ' . mp_payouts_ledger_table() . " SET status = 'paid', updated_at = %s WHERE batch_id = %d AND status = 'batched'",
            $now,
            (int) $batch->id
        )
    );

    // Close any netted tc-billing cycles.
    $cycle_ids = json_decode((string) $batch->billing_cycle_ids, true);
    if (is_array($cycle_ids) && !empty($cycle_ids) && function_exists('mp_billing_mark_cycle_paid')) {
        foreach ($cycle_ids as $cid) {
            mp_billing_mark_cycle_paid(
                absint($cid),
                'compensacion',
                (string) $batch->batch_code,
                'Descontado de liquidación ' . $batch->batch_code
            );
        }
    }

    $updated = mp_payouts_db_get_batch($batch->id);

    // Notify vendor via tc-messaging if template is configured.
    if ($updated && function_exists('mp_messaging_send')) {
        $settings = mp_payouts_get_settings();
        $tpl_id   = absint($settings['payout_template_id']);
        if ($tpl_id < 1 && function_exists('mp_messaging_get_template_by_trigger')) {
            $tpl_id = mp_messaging_get_template_by_trigger('payout_sent');
        }
        if ($tpl_id > 0) {
            $site_name = trim((string) get_bloginfo('name')) ?: 'Plataforma';
            mp_messaging_send(
                $tpl_id,
                $updated->vendor_id,
                'email',
                array(
                    'nombre'            => mp_payouts_get_vendor_display_name($updated->vendor_id),
                    'monto_total'       => mp_payouts_format_clp($updated->payout_total),
                    'fee_base'          => mp_payouts_format_clp($updated->commission_total),
                    'extras'            => $updated->billing_netting_amount > 0 ? ('Neteo cobros: ' . mp_payouts_format_clp($updated->billing_netting_amount)) : 'Sin descuentos adicionales',
                    'multa'             => 'CLP$ 0',
                    'fecha_vencimiento' => wp_date('d/m/Y'),
                    'link_pago'         => admin_url('profile.php#mp-vendor-payouts-section'),
                    'link_activacion'   => '',
                    'dias_atraso'       => '0',
                    'sitio'             => $site_name,
                ),
                array(
                    'context_module' => 'payouts',
                    'context_ref'    => 'batch_' . $updated->batch_code,
                )
            );
        }
    }

    if ($updated) {
        do_action('mp_payouts_batch_paid', $updated);
    }

    return $updated;
}

/**
 * Cancels a pending payout batch and returns its ledger rows back to eligible.
 *
 * @return true|WP_Error
 */
function mp_payouts_cancel_batch($batch_id) {
    $batch = mp_payouts_db_get_batch($batch_id);
    if (!$batch) {
        return new WP_Error('batch_not_found', 'Lote no encontrado.');
    }

    if ($batch->status !== 'pending') {
        return new WP_Error('cannot_cancel', 'Solo se pueden cancelar lotes en estado pendiente.');
    }

    $now = current_time('mysql');
    mp_payouts_db_update_batch($batch->id, array('status' => 'cancelled'));

    global $wpdb;
    $wpdb->query(
        $wpdb->prepare(
            'UPDATE ' . mp_payouts_ledger_table() . " SET status = 'eligible', batch_id = 0, updated_at = %s WHERE batch_id = %d",
            $now,
            (int) $batch->id
        )
    );

    return true;
}

/**
 * Streams a UTF-8 BOM CSV file with bank payout instructions for the given batches.
 *
 * @param object[] $batches Batch rows.
 */
function mp_payouts_stream_batches_csv($batches, $filename = '') {
    if ($filename === '') {
        $filename = 'remesas-' . current_time('Ymd-His') . '.csv';
    }

    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');

    $out = fopen('php://output', 'w');
    if (!$out) {
        exit;
    }

    // UTF-8 BOM for Excel compatibility.
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, array(
        'Lote',
        'Fecha',
        'Vendor',
        'Pais',
        'Titular',
        'Documento',
        'Banco',
        'Tipo Cuenta',
        'Numero Cuenta',
        'Email Comprobante',
        'Ordenes',
        'Bruto',
        'Comision',
        'Neteo Cobros',
        'Total a Transferir',
        'Estado',
    ));

    $countries     = mp_payouts_get_countries();
    $account_types = mp_payouts_get_account_types();

    foreach ($batches as $batch) {
        $snap        = json_decode((string) $batch->bank_snapshot_json, true);
        $snap        = is_array($snap) ? $snap : array();
        $acct_plain  = !empty($snap['account_num']) ? mp_payouts_decrypt_secret((string) $snap['account_num']) : '';
        $country_key = isset($snap['country']) ? (string) $snap['country'] : '';
        $type_key    = isset($snap['account_type']) ? (string) $snap['account_type'] : '';

        fputcsv($out, array(
            (string) $batch->batch_code,
            wp_date('Y-m-d', strtotime((string) $batch->created_at)),
            mp_payouts_get_vendor_display_name($batch->vendor_id),
            isset($countries[$country_key]) ? $countries[$country_key] : $country_key,
            isset($snap['holder_name']) ? (string) $snap['holder_name'] : '',
            isset($snap['tax_id']) ? (string) $snap['tax_id'] : '',
            isset($snap['bank_name']) ? (string) $snap['bank_name'] : '',
            isset($account_types[$type_key]) ? $account_types[$type_key] : $type_key,
            $acct_plain,
            isset($snap['receipt_email']) ? (string) $snap['receipt_email'] : '',
            (int) $batch->entries_count,
            (int) $batch->gross_total,
            (int) $batch->commission_total,
            (int) $batch->billing_netting_amount,
            (int) $batch->payout_total,
            (string) $batch->status,
        ));
    }

    fclose($out);
    exit;
}
