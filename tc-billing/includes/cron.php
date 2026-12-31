<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Schedules the daily vendor billing check cron event if not already scheduled.
 */
function mp_billing_schedule_cron() {
    if (!wp_next_scheduled(MP_BILLING_CRON_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', MP_BILLING_CRON_HOOK);
    }
}
add_action('init', 'mp_billing_schedule_cron', 30);

/**
 * Daily cron handler: updates active vendor cycles and dispatches automated reminders / overdue notices once per cycle.
 */
function mp_billing_run_daily_check() {
    $settings = mp_billing_get_settings();
    $vendors  = mp_billing_get_active_vendors();

    foreach ($vendors as $vendor) {
        if (!$vendor instanceof WP_User) {
            continue;
        }

        $profile = mp_billing_get_vendor_profile($vendor->ID);
        if (!$profile['enabled']) {
            continue;
        }

        $cycle = mp_billing_ensure_current_cycle($vendor->ID);
        if (!$cycle || in_array($cycle->status, array('paid', 'waived'), true)) {
            continue;
        }

        if (empty($settings['auto_email_enabled']) || !function_exists('mp_messaging_send') || !function_exists('mp_messaging_already_sent')) {
            continue;
        }

        if ($cycle->status === 'due') {
            $context_ref = 'cycle_' . (int) $cycle->id . '_reminder';
            if (!mp_messaging_already_sent('billing', $context_ref, 'email')) {
                $tpl_id = mp_billing_resolve_template_id('payment_reminder');
                if ($tpl_id > 0) {
                    mp_messaging_send(
                        $tpl_id,
                        $vendor->ID,
                        'email',
                        mp_billing_build_template_vars($vendor->ID, $cycle),
                        array(
                            'context_module' => 'billing',
                            'context_ref'    => $context_ref,
                        )
                    );
                }
            }
        } elseif ($cycle->status === 'overdue') {
            $context_ref = 'cycle_' . (int) $cycle->id . '_overdue';
            if (!mp_messaging_already_sent('billing', $context_ref, 'email')) {
                $tpl_id = mp_billing_resolve_template_id('payment_overdue');
                if ($tpl_id > 0) {
                    mp_messaging_send(
                        $tpl_id,
                        $vendor->ID,
                        'email',
                        mp_billing_build_template_vars($vendor->ID, $cycle),
                        array(
                            'context_module' => 'billing',
                            'context_ref'    => $context_ref,
                        )
                    );
                }
            }
        }
    }
}
add_action(MP_BILLING_CRON_HOOK, 'mp_billing_run_daily_check');
