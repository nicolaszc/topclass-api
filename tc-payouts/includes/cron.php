<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Schedules the daily payout ledger reconciliation cron event if not already scheduled.
 */
function mp_payouts_schedule_cron() {
    if (!wp_next_scheduled(MP_PAYOUTS_CRON_HOOK)) {
        wp_schedule_event(time() + (2 * HOUR_IN_SECONDS), 'daily', MP_PAYOUTS_CRON_HOOK);
    }
}
add_action('init', 'mp_payouts_schedule_cron', 30);

/**
 * Daily cron callback: reconciles V°B° grace timeouts and promotes matured holding entries to eligible.
 */
function mp_payouts_run_daily_sync() {
    mp_payouts_reconcile_statuses();
}
add_action(MP_PAYOUTS_CRON_HOOK, 'mp_payouts_run_daily_sync');
