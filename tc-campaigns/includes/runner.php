<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers a 15-minute cron interval for accurate campaign scheduling.
 */
add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['mp_every_15_min'])) {
        $schedules['mp_every_15_min'] = array(
            'interval' => 900,
            'display'  => 'Cada 15 minutos (Campañas)',
        );
    }
    return $schedules;
});

/**
 * Schedules the campaign tick cron if missing.
 */
function mp_campaigns_schedule_cron() {
    if (!wp_next_scheduled(MP_CAMPAIGNS_CRON_HOOK)) {
        wp_schedule_event(time() + 120, 'mp_every_15_min', MP_CAMPAIGNS_CRON_HOOK);
    }
}
add_action('init', 'mp_campaigns_schedule_cron', 30);

/**
 * Charges an accepted paid campaign opt-in into the vendor's active tc-billing cycle (idempotent).
 *
 * @return int|WP_Error Billed cycle ID or error.
 */
function mp_campaigns_charge_optin_to_billing($campaign_id, $vendor_id) {
    $campaign = mp_campaigns_db_get($campaign_id);
    $cv_row   = mp_campaigns_db_get_vendor_row($campaign_id, $vendor_id);
    if (!$campaign || !$cv_row) {
        return new WP_Error('not_found', 'Campaña o asignación no encontrada.');
    }

    if ((int) $cv_row->billed_cycle_id > 0) {
        return (int) $cv_row->billed_cycle_id;
    }

    $price = max(0, (int) $campaign->price_clp);
    if ($price <= 0) {
        return 0;
    }

    if (!function_exists('mp_billing_ensure_current_cycle') || !function_exists('mp_billing_decode_extras')) {
        return new WP_Error('billing_missing', 'El plugin Vendor Billing no está activo.');
    }

    $cycle = mp_billing_ensure_current_cycle($vendor_id);
    if (!$cycle) {
        return new WP_Error('cycle_missing', 'No se pudo obtener el ciclo activo de cobros de la vendor.');
    }

    $extras   = mp_billing_decode_extras($cycle->extras_json);
    $extras[] = array(
        'category' => 'campana',
        'label'    => 'Campaña: ' . $campaign->name,
        'amount'   => $price,
    );

    mp_billing_db_update_cycle($cycle->id, array('extras_json' => wp_json_encode($extras)));
    mp_billing_recalculate_cycle($cycle->id);

    mp_campaigns_db_update_vendor_row($cv_row->id, array(
        'billed_cycle_id' => (int) $cycle->id,
    ));

    return (int) $cycle->id;
}

/**
 * Returns eligible vendor assignment rows for a campaign's public broadcast dispatch.
 * STRICT RULE: pending vendors are NEVER eligible for broadcast posts (X / Telegram channel).
 *
 * @return object[]
 */
function mp_campaigns_get_eligible_broadcast_vendors($campaign) {
    $rows = mp_campaigns_db_get_vendors($campaign->id, true);
    $out  = array();

    foreach ($rows as $row) {
        $vid = (int) $row->vendor_id;

        // Pending (hidden/unactivated) vendors can NEVER appear in public broadcast campaigns.
        if ($campaign->campaign_type !== 'direct_outreach' && mp_campaigns_get_vendor_status($vid) === 'pending') {
            continue;
        }

        // Paid campaigns only broadcast vendors who explicitly accepted (boolean opt-in).
        if (!empty($campaign->is_paid) && $row->optin_status !== 'accepted') {
            continue;
        }

        $out[] = $row;
    }

    return $out;
}

/**
 * Cleans up any temporary downloaded media files after publishing.
 */
function mp_campaigns_cleanup_temp_media($payload) {
    if (!empty($payload['images']) && is_array($payload['images'])) {
        foreach ($payload['images'] as $img) {
            if (!empty($img['is_temp']) && !empty($img['path']) && file_exists($img['path'])) {
                @unlink($img['path']);
            }
        }
    }
    if (!empty($payload['video']['is_temp']) && !empty($payload['video']['path']) && file_exists($payload['video']['path'])) {
        @unlink($payload['video']['path']);
    }
}

/**
 * Dispatches one rotation slot of a campaign (manual or cron-triggered).
 *
 * @return array{ok: bool, message: string, results: array}
 */
function mp_campaigns_dispatch_slot($campaign, $slot_label = 'manual', $forced_vendor_id = 0) {
    if (!$campaign instanceof stdClass) {
        $campaign = mp_campaigns_db_get(absint($campaign));
    }
    if (!$campaign) {
        return array('ok' => false, 'message' => 'Campaña no encontrada.', 'results' => array());
    }

    $sequence = json_decode((string) $campaign->sequence_json, true);
    $sequence = is_array($sequence) ? array_values(array_filter($sequence, function ($s) {
        return is_array($s) && !empty($s['template_id']);
    })) : array();

    if (empty($sequence)) {
        return array('ok' => false, 'message' => 'La campaña no tiene plantillas asignadas en la secuencia.', 'results' => array());
    }

    $channels = json_decode((string) $campaign->channels_json, true);
    $channels = is_array($channels) ? array_values(array_unique($channels)) : array('x');

    $slot_index = (int) $campaign->current_slot_index % count($sequence);
    $slot       = $sequence[$slot_index];
    $tpl_id     = absint($slot['template_id']);
    $tpl_kind   = isset($slot['kind']) ? sanitize_key((string) $slot['kind']) : ((string) get_post_meta($tpl_id, '_mp_msg_post_kind', true) ?: 'vendor');

    $vendor_id = 0;
    $cv_row    = null;
    $cursor    = (int) $campaign->current_vendor_cursor;
    $cycles    = (int) $campaign->cycles_completed;
    $cycle_num = $cycles + 1;

    if ($tpl_kind === 'vendor') {
        $eligible = mp_campaigns_get_eligible_broadcast_vendors($campaign);
        if (empty($eligible)) {
            return array('ok' => false, 'message' => 'No hay vendors activas/habilitadas para esta campaña (las pendientes nunca se publican).', 'results' => array());
        }

        if ($forced_vendor_id > 0) {
            foreach ($eligible as $r) {
                if ((int) $r->vendor_id === $forced_vendor_id) {
                    $cv_row    = $r;
                    $vendor_id = $forced_vendor_id;
                    break;
                }
            }
            if (!$cv_row) {
                return array('ok' => false, 'message' => 'La vendor seleccionada no está habilitada para publicación pública.', 'results' => array());
            }
        } else {
            if ($cursor >= count($eligible)) {
                $cursor = 0;
            }
            $cv_row    = $eligible[$cursor];
            $vendor_id = (int) $cv_row->vendor_id;
            $cursor++;
            if ($cursor >= count($eligible)) {
                $cursor = 0;
                $cycles++;
            }
        }
    }

    $payload = mp_campaigns_prepare_post_payload($tpl_id, $vendor_id, $campaign, $cv_row);
    $results = array();
    $any_ok  = false;

    foreach ($channels as $ch) {
        $ch = sanitize_key((string) $ch);
        if ($ch === 'x') {
            $media_ids = array();
            $media_err = null;

            if (!empty($payload['video']['path'])) {
                $up = mp_campaigns_x_upload_video($payload['video']['path']);
                if (is_wp_error($up)) {
                    $media_err = $up;
                } else {
                    $media_ids[] = $up;
                }
            } elseif (!empty($payload['images'])) {
                foreach (array_slice($payload['images'], 0, 4) as $img) {
                    $up = mp_campaigns_x_upload_image($img['path']);
                    if (is_wp_error($up)) {
                        $media_err = $up;
                        break;
                    }
                    $media_ids[] = $up;
                }
            }

            if ($media_err instanceof WP_Error) {
                $status = 'error';
                $ext_id = '';
                $ext_url = '';
                $err_msg = $media_err->get_error_message();
            } else {
                $pub = mp_campaigns_x_publish_tweet($payload['text'], $media_ids);
                if (is_wp_error($pub)) {
                    $status = 'error';
                    $ext_id = '';
                    $ext_url = '';
                    $err_msg = $pub->get_error_message();
                } else {
                    $status  = 'sent';
                    $ext_id  = $pub['id'];
                    $ext_url = $pub['url'];
                    $err_msg = '';
                    $any_ok  = true;
                }
            }

            mp_campaigns_db_insert_run(array(
                'campaign_id'     => (int) $campaign->id,
                'vendor_id'       => $vendor_id,
                'template_id'     => $tpl_id,
                'channel'         => 'x',
                'cycle_number'    => $cycle_num,
                'slot_label'      => $slot_label,
                'external_id'     => $ext_id,
                'external_url'    => $ext_url,
                'status'          => $status,
                'error_message'   => $err_msg,
                'payload_preview' => $payload['text'],
            ));

            if (function_exists('mp_messaging_insert_log')) {
                mp_messaging_insert_log(array(
                    'template_id'       => $tpl_id,
                    'template_title'    => (string) get_the_title($tpl_id),
                    'recipient_user_id' => $vendor_id,
                    'recipient_name'    => $vendor_id > 0 ? mp_campaigns_get_vendor_display_name($vendor_id) : 'Sitio (Genérico)',
                    'recipient_contact' => 'X',
                    'channel'           => 'x',
                    'context_module'    => 'campaigns',
                    'context_ref'       => $campaign->code . '_c' . $cycle_num,
                    'subject'           => $payload['subject'],
                    'body_preview'      => $payload['text'],
                    'status'            => $status,
                    'error_message'     => $err_msg,
                ));
            }

            $results['x'] = array('ok' => ($status === 'sent'), 'url' => $ext_url, 'error' => $err_msg);
        } elseif ($ch === 'telegram') {
            $img_urls = array();
            foreach ($payload['images'] as $img) {
                if (!empty($img['url'])) {
                    $img_urls[] = $img['url'];
                }
            }
            $vid_url = !empty($payload['video']['url']) ? (string) $payload['video']['url'] : '';
            $pub     = mp_campaigns_tg_publish_channel($payload['text'], $img_urls, $vid_url);

            if (is_wp_error($pub)) {
                $status  = 'error';
                $ext_id  = '';
                $err_msg = $pub->get_error_message();
            } else {
                $status  = 'sent';
                $ext_id  = $pub['id'];
                $err_msg = '';
                $any_ok  = true;
            }

            mp_campaigns_db_insert_run(array(
                'campaign_id'     => (int) $campaign->id,
                'vendor_id'       => $vendor_id,
                'template_id'     => $tpl_id,
                'channel'         => 'telegram',
                'cycle_number'    => $cycle_num,
                'slot_label'      => $slot_label,
                'external_id'     => $ext_id,
                'external_url'    => '',
                'status'          => $status,
                'error_message'   => $err_msg,
                'payload_preview' => $payload['text'],
            ));

            $results['telegram'] = array('ok' => ($status === 'sent'), 'error' => $err_msg);
        }
    }

    mp_campaigns_cleanup_temp_media($payload);

    // Update vendor dispatch counter.
    if ($any_ok && $cv_row) {
        mp_campaigns_db_update_vendor_row($cv_row->id, array(
            'dispatches_count'   => (int) $cv_row->dispatches_count + 1,
            'last_dispatched_at' => current_time('mysql'),
        ));
    }

    // Advance sequence pointer, cursor, cycles, and check completion.
    $update = array(
        'current_slot_index'    => ($slot_index + 1) % count($sequence),
        'current_vendor_cursor' => $forced_vendor_id > 0 ? (int) $campaign->current_vendor_cursor : $cursor,
        'cycles_completed'      => $forced_vendor_id > 0 ? (int) $campaign->cycles_completed : $cycles,
        'total_dispatches'      => (int) $campaign->total_dispatches + ($any_ok ? 1 : 0),
        'last_run_slot'         => $slot_label,
    );

    if ($forced_vendor_id === 0 && $cycles >= (int) $campaign->cycles_total && $campaign->status === 'active') {
        $update['status']       = 'completed';
        $update['completed_at'] = current_time('mysql');

        if (function_exists('mp_site_send_admin_alert')) {
            mp_site_send_admin_alert(
                'campaign_done_' . (int) $campaign->id,
                'Campaña finalizada: ' . $campaign->name,
                sprintf("Se completaron los %d ciclo(s) programados.\nTotal de envíos exitosos: %d.", (int) $campaign->cycles_total, (int) $update['total_dispatches']),
                0
            );
        }
        $admin_email = sanitize_email((string) get_option('admin_email'));
        if (is_email($admin_email)) {
            wp_mail(
                $admin_email,
                'Campaña finalizada: ' . $campaign->name,
                sprintf("La campaña \"%s\" completó sus %d ciclo(s) con %d envío(s) exitosos.", $campaign->name, (int) $campaign->cycles_total, (int) $update['total_dispatches'])
            );
        }
    }

    mp_campaigns_db_update($campaign->id, $update);

    return array(
        'ok'      => $any_ok,
        'message' => $any_ok ? 'Publicación ejecutada correctamente.' : 'No se pudo publicar en ningún canal (revisa Reportería).',
        'results' => $results,
    );
}

/**
 * 15-minute cron handler evaluating active broadcast campaigns against their schedule times.
 */
function mp_campaigns_cron_tick() {
    $campaigns = mp_campaigns_db_get_all('active');
    if (empty($campaigns)) {
        return;
    }

    $today   = current_time('Y-m-d');
    $now_min = ((int) current_time('H') * 60) + (int) current_time('i');
    $now_ts  = current_time('timestamp');

    foreach ($campaigns as $campaign) {
        if ($campaign->campaign_type === 'direct_outreach') {
            continue;
        }

        // Check periodicity interval against last_run_slot date if applicable.
        $last_date = '';
        if (!empty($campaign->last_run_slot) && preg_match('/^(\d{4}-\d{2}-\d{2})/', $campaign->last_run_slot, $m)) {
            $last_date = $m[1];
        }

        if ($last_date !== '' && $last_date !== $today) {
            $diff_days = (int) floor(($now_ts - strtotime($last_date . ' 00:00:00')) / DAY_IN_SECONDS);
            $needed    = 1;
            if ($campaign->periodicity === 'every_n_days') {
                $needed = max(1, (int) $campaign->interval_days);
            } elseif ($campaign->periodicity === 'weekly') {
                $needed = 7;
            }
            if ($diff_days < $needed) {
                continue;
            }
        }

        $times = json_decode((string) $campaign->schedule_times_json, true);
        if (!is_array($times) || empty($times)) {
            $times = array('09:00');
        }

        foreach ($times as $hhmm) {
            if (!preg_match('/^(\d{2}):(\d{2})$/', trim((string) $hhmm), $tm)) {
                continue;
            }
            $slot_min   = ((int) $tm[1] * 60) + (int) $tm[2];
            $slot_label = $today . ' ' . $tm[1] . ':' . $tm[2];

            if ($campaign->last_run_slot === $slot_label) {
                continue;
            }

            if ($now_min >= $slot_min && ($now_min - $slot_min) < 20) {
                mp_campaigns_dispatch_slot($campaign, $slot_label);
                break; // At most one slot per tick per campaign.
            }
        }
    }
}
add_action(MP_CAMPAIGNS_CRON_HOOK, 'mp_campaigns_cron_tick');
