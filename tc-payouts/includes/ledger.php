<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ingests a paid WooCommerce order into the immutable payout ledger (idempotent per order item).
 */
function mp_payouts_ingest_order($order) {
    if (!$order instanceof WC_Order) {
        $order = function_exists('wc_get_order') ? wc_get_order(absint($order)) : null;
    }
    if (!$order instanceof WC_Order) {
        return 0;
    }

    $order_id = (int) $order->get_id();
    $settings = mp_payouts_get_settings();
    $currency = (string) $order->get_currency() ?: 'CLP';

    $paid_at_meta = (int) $order->get_meta('_mp_paid_at', true);
    $created_dt   = $order->get_date_created();
    $paid_ts      = $paid_at_meta > 0
        ? $paid_at_meta
        : ($created_dt ? (int) $created_dt->getTimestamp() : time());
    $paid_mysql   = wp_date('Y-m-d H:i:s', $paid_ts);

    $svc_provider_id = absint($order->get_meta('_mp_service_provider_id', true));
    $vendor_vb       = (string) $order->get_meta('_mp_vb_vendor_status', true);
    $customer_vb     = (string) $order->get_meta('_mp_vb_customer_status', true);

    $inserted = 0;
    foreach ($order->get_items() as $item_id => $item) {
        if (!$item instanceof WC_Order_Item_Product) {
            continue;
        }

        $kind = sanitize_key((string) $item->get_meta('_mp_item_kind', true));
        if ($kind !== 'service') {
            $kind = 'content';
        }

        $vendor_id = absint($item->get_meta('_mp_item_provider_id', true));
        if ($vendor_id < 1 && $kind === 'service') {
            $vendor_id = $svc_provider_id;
        }
        if ($vendor_id < 1) {
            $product_id = (int) $item->get_product_id();
            if ($product_id > 0) {
                $vendor_id = absint(get_post_field('post_author', $product_id));
            }
        }
        if ($vendor_id < 1) {
            continue;
        }

        $gross = (int) round((float) $item->get_total());
        if ($gross <= 0) {
            continue;
        }

        $pct        = ($kind === 'service') ? (float) $settings['commission_pct_service'] : (float) $settings['commission_pct_content'];
        $commission = (int) round(($gross * $pct) / 100);
        $net        = max(0, $gross - $commission);

        $status         = 'holding';
        $vb_released_at = null;
        $eligible_at    = null;
        $freeze_reason  = null;

        if ($kind === 'content') {
            $hold_days   = max(0, (int) $settings['hold_days_content']);
            $elig_ts     = $paid_ts + ($hold_days * DAY_IN_SECONDS);
            $eligible_at = wp_date('Y-m-d H:i:s', $elig_ts);
            $status      = ($elig_ts <= time()) ? 'eligible' : 'holding';
        } else {
            if ($vendor_vb === 'disputed' || $customer_vb === 'disputed') {
                $status        = 'frozen';
                $freeze_reason = 'Disputa activa reportada en orden.';
            } elseif ($vendor_vb === 'confirmed' || $customer_vb === 'confirmed') {
                $hold_days      = max(0, (int) $settings['hold_days_service']);
                $vb_released_at = current_time('mysql');
                $elig_ts        = time() + ($hold_days * DAY_IN_SECONDS);
                $eligible_at    = wp_date('Y-m-d H:i:s', $elig_ts);
                $status         = ($elig_ts <= time()) ? 'eligible' : 'holding';
            } else {
                $status = 'awaiting_vb';
            }
        }

        $entry_id = mp_payouts_db_insert_ledger(array(
            'order_id'          => $order_id,
            'order_item_id'     => (int) $item_id,
            'vendor_id'         => $vendor_id,
            'item_kind'         => $kind,
            'item_title'        => (string) $item->get_name(),
            'currency'          => $currency,
            'gross_amount'      => $gross,
            'commission_pct'    => $pct,
            'commission_amount' => $commission,
            'net_amount'        => $net,
            'status'            => $status,
            'paid_at'           => $paid_mysql,
            'vb_released_at'    => $vb_released_at,
            'eligible_at'       => $eligible_at,
            'freeze_reason'     => $freeze_reason,
        ));

        if ($entry_id > 0) {
            $inserted++;
        }
    }

    return $inserted;
}
add_action('mp_commerce_order_paid', 'mp_payouts_ingest_order', 20, 1);

/**
 * Reconciles V°B° state for all awaiting_vb ledger rows belonging to an order.
 */
function mp_payouts_reconcile_order_vb($order) {
    if (!$order instanceof WC_Order) {
        $order = function_exists('wc_get_order') ? wc_get_order(absint($order)) : null;
    }
    if (!$order instanceof WC_Order) {
        return;
    }

    $entries = mp_payouts_db_get_ledger_by_order($order->get_id());
    if (empty($entries)) {
        return;
    }

    $settings    = mp_payouts_get_settings();
    $vendor_vb   = (string) $order->get_meta('_mp_vb_vendor_status', true);
    $customer_vb = (string) $order->get_meta('_mp_vb_customer_status', true);

    $paid_at_meta = (int) $order->get_meta('_mp_paid_at', true);
    $created_dt   = $order->get_date_created();
    $paid_ts      = $paid_at_meta > 0
        ? $paid_at_meta
        : ($created_dt ? (int) $created_dt->getTimestamp() : time());
    $grace_secs   = max(1, (int) $settings['service_vb_grace_hours']) * HOUR_IN_SECONDS;
    $grace_passed = (time() >= ($paid_ts + $grace_secs));

    foreach ($entries as $entry) {
        if ($entry->item_kind !== 'service') {
            continue;
        }
        if (in_array($entry->status, array('batched', 'paid', 'cancelled'), true)) {
            continue;
        }

        if ($vendor_vb === 'disputed' || $customer_vb === 'disputed') {
            mp_payouts_db_update_ledger($entry->id, array(
                'status'        => 'frozen',
                'freeze_reason' => 'Disputa activa reportada en V°B° de servicio.',
            ));
            continue;
        }

        if ($entry->status !== 'awaiting_vb') {
            continue;
        }

        if ($vendor_vb === 'confirmed' || $customer_vb === 'confirmed' || $grace_passed) {
            $vb_ts      = time();
            $hold_days  = max(0, (int) $settings['hold_days_service']);
            $elig_ts    = $vb_ts + ($hold_days * DAY_IN_SECONDS);
            $new_status = ($elig_ts <= time()) ? 'eligible' : 'holding';

            mp_payouts_db_update_ledger($entry->id, array(
                'status'         => $new_status,
                'vb_released_at' => wp_date('Y-m-d H:i:s', $vb_ts),
                'eligible_at'    => wp_date('Y-m-d H:i:s', $elig_ts),
            ));
        }
    }
}

/**
 * Triggered when either party confirms V°B° on a service order.
 */
function mp_payouts_on_service_confirmed($order, $role) {
    mp_payouts_reconcile_order_vb($order);
}
add_action('mp_commerce_service_confirmed', 'mp_payouts_on_service_confirmed', 20, 2);

/**
 * Freezes payout ledger rows immediately when a service dispute is opened.
 */
function mp_payouts_on_service_disputed($order, $role, $note, $has_evidence) {
    if (!$order instanceof WC_Order) {
        return;
    }

    $entries = mp_payouts_db_get_ledger_by_order($order->get_id());
    $who     = ($role === 'vendor') ? 'modelo' : 'cliente';
    $reason  = sprintf('Disputa abierta por %s.', $who);

    foreach ($entries as $entry) {
        if (in_array($entry->status, array('batched', 'paid', 'cancelled'), true)) {
            continue;
        }
        mp_payouts_db_update_ledger($entry->id, array(
            'status'        => 'frozen',
            'freeze_reason' => $reason,
        ));
    }
}
add_action('mp_commerce_service_disputed', 'mp_payouts_on_service_disputed', 20, 4);

/**
 * Reconciles awaiting_vb orders and promotes matured holding entries to eligible.
 */
function mp_payouts_reconcile_statuses() {
    global $wpdb;
    $table = mp_payouts_ledger_table();

    // 1. Reconcile awaiting_vb service orders.
    $order_ids = $wpdb->get_col("SELECT DISTINCT order_id FROM {$table} WHERE status = 'awaiting_vb' AND item_kind = 'service'");
    if (is_array($order_ids)) {
        foreach ($order_ids as $oid) {
            mp_payouts_reconcile_order_vb((int) $oid);
        }
    }

    // 2. Promote matured holding rows to eligible.
    $now = current_time('mysql');
    $wpdb->query(
        $wpdb->prepare(
            "UPDATE {$table} SET status = 'eligible', updated_at = %s WHERE status = 'holding' AND eligible_at IS NOT NULL AND eligible_at <= %s",
            $now,
            $now
        )
    );
}

/**
 * Releases a frozen ledger entry back into holding/eligible after admin review.
 */
function mp_payouts_release_frozen_entry($entry_id) {
    $entry = mp_payouts_db_get_ledger($entry_id);
    if (!$entry || $entry->status !== 'frozen') {
        return false;
    }

    $settings  = mp_payouts_get_settings();
    $hold_days = ($entry->item_kind === 'service') ? (int) $settings['hold_days_service'] : (int) $settings['hold_days_content'];
    $elig_ts   = strtotime((string) $entry->eligible_at);
    if (!$elig_ts) {
        $elig_ts = time() + (max(0, $hold_days) * DAY_IN_SECONDS);
    }

    $new_status = ($elig_ts <= time()) ? 'eligible' : 'holding';

    return mp_payouts_db_update_ledger($entry->id, array(
        'status'        => $new_status,
        'eligible_at'   => wp_date('Y-m-d H:i:s', $elig_ts),
        'freeze_reason' => 'Liberado manualmente por administrador.',
    ));
}

/**
 * Backfills ledger rows from recent completed WooCommerce orders (idempotent).
 */
function mp_payouts_backfill_orders($limit = 200) {
    if (!function_exists('wc_get_orders')) {
        return 0;
    }

    $orders = wc_get_orders(array(
        'status'  => array('completed'),
        'limit'   => max(1, min(500, absint($limit))),
        'orderby' => 'date',
        'order'   => 'DESC',
    ));

    $count = 0;
    if (is_array($orders)) {
        foreach ($orders as $order) {
            $count += mp_payouts_ingest_order($order);
        }
    }

    mp_payouts_reconcile_statuses();
    return $count;
}

/**
 * Computes aggregate float and liquidity metrics for the admin dashboard.
 *
 * @return array<string, int>
 */
function mp_payouts_get_float_summary() {
    global $wpdb;
    $table = mp_payouts_ledger_table();
    $now   = current_time('mysql');
    $d7    = wp_date('Y-m-d H:i:s', time() + (7 * DAY_IN_SECONDS));
    $d15   = wp_date('Y-m-d H:i:s', time() + (15 * DAY_IN_SECONDS));
    $d30   = wp_date('Y-m-d H:i:s', time() + (30 * DAY_IN_SECONDS));

    $row = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'holding' THEN net_amount ELSE 0 END), 0) AS total_holding,
                COALESCE(SUM(CASE WHEN status = 'awaiting_vb' THEN net_amount ELSE 0 END), 0) AS awaiting_vb,
                COALESCE(SUM(CASE WHEN status = 'frozen' THEN net_amount ELSE 0 END), 0) AS frozen,
                COALESCE(SUM(CASE WHEN status = 'eligible' THEN net_amount ELSE 0 END), 0) AS eligible_now,
                COALESCE(SUM(CASE WHEN status = 'batched' THEN net_amount ELSE 0 END), 0) AS batched_pending,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN net_amount ELSE 0 END), 0) AS total_paid_out,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled') THEN commission_amount ELSE 0 END), 0) AS total_commission_earned,
                COALESCE(SUM(CASE WHEN status = 'holding' AND eligible_at <= %s THEN net_amount ELSE 0 END), 0) AS releasing_7d,
                COALESCE(SUM(CASE WHEN status = 'holding' AND eligible_at <= %s THEN net_amount ELSE 0 END), 0) AS releasing_15d,
                COALESCE(SUM(CASE WHEN status = 'holding' AND eligible_at <= %s THEN net_amount ELSE 0 END), 0) AS releasing_30d
            FROM {$table}",
            $d7,
            $d15,
            $d30
        ),
        ARRAY_A
    );

    if (!is_array($row)) {
        $row = array();
    }

    return array(
        'total_holding'           => (int) ($row['total_holding'] ?? 0),
        'awaiting_vb'             => (int) ($row['awaiting_vb'] ?? 0),
        'frozen'                  => (int) ($row['frozen'] ?? 0),
        'eligible_now'            => (int) ($row['eligible_now'] ?? 0),
        'batched_pending'         => (int) ($row['batched_pending'] ?? 0),
        'releasing_7d'            => (int) ($row['releasing_7d'] ?? 0),
        'releasing_15d'           => (int) ($row['releasing_15d'] ?? 0),
        'releasing_30d'           => (int) ($row['releasing_30d'] ?? 0),
        'total_paid_out'          => (int) ($row['total_paid_out'] ?? 0),
        'total_commission_earned' => (int) ($row['total_commission_earned'] ?? 0),
    );
}

/**
 * Computes per-vendor balance summary for the vendor profile card and admin queue.
 *
 * @return array{awaiting_vb: int, holding: int, eligible: int, batched: int, paid: int, frozen: int}
 */
function mp_payouts_get_vendor_balances($vendor_id) {
    global $wpdb;
    $table     = mp_payouts_ledger_table();
    $vendor_id = absint($vendor_id);

    $rows = $wpdb->get_results(
        $wpdb->prepare("SELECT status, COALESCE(SUM(net_amount), 0) AS total FROM {$table} WHERE vendor_id = %d GROUP BY status", $vendor_id),
        ARRAY_A
    );

    $summary = array(
        'awaiting_vb' => 0,
        'holding'     => 0,
        'eligible'    => 0,
        'batched'     => 0,
        'paid'        => 0,
        'frozen'      => 0,
    );

    if (is_array($rows)) {
        foreach ($rows as $r) {
            $st = (string) $r['status'];
            if (isset($summary[$st])) {
                $summary[$st] = (int) $r['total'];
            }
        }
    }

    return $summary;
}
