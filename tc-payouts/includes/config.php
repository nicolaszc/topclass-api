<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the payout notification trigger key inside tc-messaging.
 */
add_filter('mp_messaging_trigger_keys', function ($keys) {
    if (is_array($keys)) {
        $keys['payout_sent'] = 'Liquidaciones: Remesa enviada';
    }
    return $keys;
});

/**
 * Returns default global payout settings.
 */
function mp_payouts_get_default_settings() {
    return array(
        'hold_days_content'          => 15,
        'hold_days_service'          => 15,
        'service_vb_grace_hours'     => 48,
        'commission_pct_content'     => 20.0,
        'commission_pct_service'     => 15.0,
        'bank_change_cooldown_hours' => 24,
        'enable_billing_netting'     => false,
        'payout_template_id'         => 0,
    );
}

/**
 * Returns saved payout settings merged with defaults.
 */
function mp_payouts_get_settings() {
    $defaults = mp_payouts_get_default_settings();
    $saved    = get_option(MP_PAYOUTS_OPTION_KEY, array());
    if (!is_array($saved)) {
        $saved = array();
    }

    return wp_parse_args($saved, $defaults);
}

/**
 * Sanitizes incoming payout settings from WP Admin.
 */
function mp_payouts_sanitize_settings($raw) {
    $defaults = mp_payouts_get_default_settings();
    if (!is_array($raw)) {
        return $defaults;
    }

    $hold_content = isset($raw['hold_days_content']) ? max(0, min(365, absint($raw['hold_days_content']))) : $defaults['hold_days_content'];
    $hold_service = isset($raw['hold_days_service']) ? max(0, min(365, absint($raw['hold_days_service']))) : $defaults['hold_days_service'];
    $vb_grace     = isset($raw['service_vb_grace_hours']) ? max(1, min(336, absint($raw['service_vb_grace_hours']))) : $defaults['service_vb_grace_hours'];
    $cooldown     = isset($raw['bank_change_cooldown_hours']) ? max(0, min(168, absint($raw['bank_change_cooldown_hours']))) : $defaults['bank_change_cooldown_hours'];

    $comm_content = isset($raw['commission_pct_content']) ? (float) str_replace(',', '.', (string) $raw['commission_pct_content']) : $defaults['commission_pct_content'];
    $comm_service = isset($raw['commission_pct_service']) ? (float) str_replace(',', '.', (string) $raw['commission_pct_service']) : $defaults['commission_pct_service'];
    $comm_content = round(max(0.0, min(90.0, $comm_content)), 2);
    $comm_service = round(max(0.0, min(90.0, $comm_service)), 2);

    return array(
        'hold_days_content'          => $hold_content,
        'hold_days_service'          => $hold_service,
        'service_vb_grace_hours'     => $vb_grace,
        'commission_pct_content'     => $comm_content,
        'commission_pct_service'     => $comm_service,
        'bank_change_cooldown_hours' => $cooldown,
        'enable_billing_netting'     => !empty($raw['enable_billing_netting']),
        'payout_template_id'         => isset($raw['payout_template_id']) ? absint($raw['payout_template_id']) : 0,
    );
}

/**
 * Returns supported countries for multi-country vendor bank accounts.
 */
function mp_payouts_get_countries() {
    return array(
        'CL'    => 'Chile',
        'CO'    => 'Colombia',
        'MX'    => 'México',
        'PE'    => 'Perú',
        'AR'    => 'Argentina',
        'EC'    => 'Ecuador',
        'UY'    => 'Uruguay',
        'BR'    => 'Brasil',
        'ES'    => 'España',
        'US'    => 'Estados Unidos',
        'OTHER' => 'Otro',
    );
}

/**
 * Returns supported bank account types across countries.
 */
function mp_payouts_get_account_types() {
    return array(
        'cuenta_corriente' => 'Cuenta Corriente',
        'cuenta_vista'     => 'Cuenta Vista / RUT',
        'cuenta_ahorro'    => 'Cuenta de Ahorro',
        'clabe'            => 'CLABE (México)',
        'cbu_alias'        => 'CBU / CVU / Alias (Argentina)',
        'iban'             => 'IBAN (Europa)',
        'checking'         => 'Checking / Routing (EE.UU.)',
        'otro'             => 'Otro',
    );
}

/**
 * Formats an integer amount in CLP style.
 */
function mp_payouts_format_clp($amount) {
    return 'CLP$ ' . number_format((int) round((float) $amount), 0, ',', '.');
}

/**
 * Returns the configured provider role slug.
 */
function mp_payouts_get_provider_role() {
    if (defined('MP_PROVIDER_ROLE') && (string) MP_PROVIDER_ROLE !== '') {
        return (string) MP_PROVIDER_ROLE;
    }

    return 'wc_product_vendors_admin_vendor';
}

/**
 * Checks whether a WP_User holds the provider/vendor role.
 */
function mp_payouts_is_vendor_user($user) {
    if (!$user instanceof WP_User) {
        return false;
    }

    return in_array(mp_payouts_get_provider_role(), (array) $user->roles, true);
}

/**
 * Returns a clean display name for a vendor user or ID.
 */
function mp_payouts_get_vendor_display_name($user_or_id) {
    $user = $user_or_id instanceof WP_User ? $user_or_id : get_user_by('id', absint($user_or_id));
    if (!$user instanceof WP_User) {
        return '';
    }

    $full = trim($user->first_name . ' ' . $user->last_name);
    return $full !== '' ? $full : trim((string) $user->display_name);
}

/**
 * Returns status label and styling metadata for ledger and batch statuses.
 *
 * @return array{label: string, bg: string, color: string, border: string}
 */
function mp_payouts_get_status_meta($status) {
    $map = array(
        'awaiting_vb' => array(
            'label'  => 'Esperando V°B°',
            'bg'     => '#e0f2fe',
            'color'  => '#075985',
            'border' => '#7dd3fc',
        ),
        'holding' => array(
            'label'  => 'En retención',
            'bg'     => '#fef3c7',
            'color'  => '#92400e',
            'border' => '#fcd34d',
        ),
        'eligible' => array(
            'label'  => 'Listo para transferir',
            'bg'     => '#dcfce7',
            'color'  => '#166534',
            'border' => '#86efac',
        ),
        'frozen' => array(
            'label'  => 'Congelado (disputa)',
            'bg'     => '#fee2e2',
            'color'  => '#991b1b',
            'border' => '#fca5a5',
        ),
        'batched' => array(
            'label'  => 'En lote',
            'bg'     => '#e0e7ff',
            'color'  => '#3730a3',
            'border' => '#a5b4fc',
        ),
        'pending' => array(
            'label'  => 'Pendiente',
            'bg'     => '#fef3c7',
            'color'  => '#92400e',
            'border' => '#fcd34d',
        ),
        'paid' => array(
            'label'  => 'Transferido',
            'bg'     => '#dcfce7',
            'color'  => '#166534',
            'border' => '#86efac',
        ),
        'cancelled' => array(
            'label'  => 'Cancelado',
            'bg'     => '#f3f4f6',
            'color'  => '#4b5563',
            'border' => '#d1d5db',
        ),
    );

    return isset($map[$status]) ? $map[$status] : array(
        'label'  => ucfirst((string) $status),
        'bg'     => '#f3f4f6',
        'color'  => '#374151',
        'border' => '#d1d5db',
    );
}
