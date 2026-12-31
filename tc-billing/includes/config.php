<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns default global billing settings.
 */
function mp_billing_get_default_settings() {
    return array(
        'global_fee'            => 50000,
        'reminder_days_before'  => 3,
        'defer_days'            => 5,
        'defer_fee'             => 5000,
        'reminder_template_id'  => 0,
        'overdue_template_id'   => 0,
        'confirmed_template_id' => 0,
        'deferred_template_id'  => 0,
        'auto_email_enabled'    => true,
    );
}

/**
 * Returns saved global billing settings merged with defaults.
 */
function mp_billing_get_settings() {
    $defaults = mp_billing_get_default_settings();
    $saved    = get_option(MP_BILLING_OPTION_KEY, array());
    if (!is_array($saved)) {
        $saved = array();
    }

    return wp_parse_args($saved, $defaults);
}

/**
 * Sanitizes incoming global billing settings from WP Admin.
 */
function mp_billing_sanitize_settings($raw) {
    $defaults = mp_billing_get_default_settings();
    if (!is_array($raw)) {
        return $defaults;
    }

    $global_fee = isset($raw['global_fee']) ? max(0, (int) preg_replace('/\D+/', '', (string) $raw['global_fee'])) : $defaults['global_fee'];
    $defer_fee  = isset($raw['defer_fee']) ? max(0, (int) preg_replace('/\D+/', '', (string) $raw['defer_fee'])) : $defaults['defer_fee'];

    $reminder_days = isset($raw['reminder_days_before']) ? absint($raw['reminder_days_before']) : $defaults['reminder_days_before'];
    $reminder_days = max(1, min(15, $reminder_days));

    $defer_days = isset($raw['defer_days']) ? absint($raw['defer_days']) : $defaults['defer_days'];
    $defer_days = max(1, min(15, $defer_days));

    return array(
        'global_fee'            => $global_fee,
        'reminder_days_before'  => $reminder_days,
        'defer_days'            => $defer_days,
        'defer_fee'             => $defer_fee,
        'reminder_template_id'  => isset($raw['reminder_template_id']) ? absint($raw['reminder_template_id']) : 0,
        'overdue_template_id'   => isset($raw['overdue_template_id']) ? absint($raw['overdue_template_id']) : 0,
        'confirmed_template_id' => isset($raw['confirmed_template_id']) ? absint($raw['confirmed_template_id']) : 0,
        'deferred_template_id'  => isset($raw['deferred_template_id']) ? absint($raw['deferred_template_id']) : 0,
        'auto_email_enabled'    => !empty($raw['auto_email_enabled']),
    );
}

/**
 * Returns the Mercado Pago access token for vendor billing strictly from wp-config.php.
 */
function mp_billing_get_mp_access_token() {
    if (defined('MP_BILLING_ACCESS_TOKEN')) {
        return trim((string) MP_BILLING_ACCESS_TOKEN);
    }

    return '';
}

/**
 * Returns the configured provider role slug.
 */
function mp_billing_get_provider_role() {
    if (defined('MP_PROVIDER_ROLE') && (string) MP_PROVIDER_ROLE !== '') {
        return (string) MP_PROVIDER_ROLE;
    }

    return 'wc_product_vendors_admin_vendor';
}

/**
 * Returns the configured REST API namespace.
 */
function mp_billing_get_api_namespace() {
    if (function_exists('mp_site_get_api_namespace')) {
        return mp_site_get_api_namespace();
    }

    $ns = defined('MP_API_NAMESPACE') ? trim((string) MP_API_NAMESPACE, '/') : 'mp/v1';
    return $ns !== '' ? $ns : 'mp/v1';
}

/**
 * Returns allowed categories for additional vendor charges.
 */
function mp_billing_get_extra_categories() {
    return array(
        'cirugia'    => 'Crédito Cirugía',
        'fotografia' => 'Fotografía',
        'diseno'     => 'Diseño',
        'arriendo'   => 'Arriendo',
        'campana'    => 'Campaña / Publicidad',
        'otro'       => 'Otro',
    );
}

/**
 * Returns allowed manual payment methods.
 */
function mp_billing_get_payment_methods() {
    return array(
        'mercadopago'   => 'Mercado Pago',
        'transferencia' => 'Transferencia',
        'efectivo'      => 'Efectivo',
        'condonado'     => 'Condonado',
    );
}

/**
 * Formats an integer amount in CLP style for WP Admin and templates.
 */
function mp_billing_format_clp($amount) {
    return 'CLP$ ' . number_format((int) round((float) $amount), 0, ',', '.');
}

/**
 * Checks whether a WP_User holds the provider/vendor role.
 */
function mp_billing_is_vendor_user($user) {
    if (!$user instanceof WP_User) {
        return false;
    }

    return in_array(mp_billing_get_provider_role(), (array) $user->roles, true);
}

/**
 * Returns active (non-hidden) vendor users ordered deterministically.
 *
 * @return WP_User[]
 */
function mp_billing_get_active_vendors() {
    if (function_exists('mp_providers_get_provider_users')) {
        $users = mp_providers_get_provider_users(false);
        return is_array($users) ? $users : array();
    }

    $query = new WP_User_Query(array(
        'role'    => mp_billing_get_provider_role(),
        'orderby' => 'ID',
        'order'   => 'ASC',
    ));

    $results = $query->get_results();
    if (!is_array($results)) {
        return array();
    }

    if (function_exists('mp_site_is_provider_hidden')) {
        $results = array_values(array_filter($results, function ($user) {
            return !mp_site_is_provider_hidden($user);
        }));
    }

    return $results;
}

/**
 * Returns a clean display name for a vendor user or ID.
 */
function mp_billing_get_vendor_display_name($user_or_id) {
    $user = $user_or_id instanceof WP_User ? $user_or_id : get_user_by('id', absint($user_or_id));
    if (!$user instanceof WP_User) {
        return '';
    }

    $full = trim($user->first_name . ' ' . $user->last_name);
    return $full !== '' ? $full : trim((string) $user->display_name);
}

/**
 * Returns status label and badge CSS for a billing cycle status.
 *
 * @return array{label: string, icon: string, bg: string, color: string, border: string, row_bg: string}
 */
function mp_billing_get_status_meta($status) {
    $map = array(
        'paid' => array(
            'label'  => 'Al día',
            'icon'   => '✓',
            'bg'     => '#dcfce7',
            'color'  => '#166534',
            'border' => '#86efac',
            'row_bg' => '#f0fdf4',
        ),
        'waived' => array(
            'label'  => 'Condonada',
            'icon'   => '✓',
            'bg'     => '#e0e7ff',
            'color'  => '#3730a3',
            'border' => '#a5b4fc',
            'row_bg' => '#eef2ff',
        ),
        'due' => array(
            'label'  => 'Próxima',
            'icon'   => '◷',
            'bg'     => '#fef3c7',
            'color'  => '#92400e',
            'border' => '#fcd34d',
            'row_bg' => '#fefce8',
        ),
        'deferred' => array(
            'label'  => 'Aplazada',
            'icon'   => '⏳',
            'bg'     => '#ffedd5',
            'color'  => '#9a3412',
            'border' => '#fdba74',
            'row_bg' => '#fff7ed',
        ),
        'overdue' => array(
            'label'  => 'Vencida',
            'icon'   => '✗',
            'bg'     => '#fee2e2',
            'color'  => '#991b1b',
            'border' => '#fca5a5',
            'row_bg' => '#fef2f2',
        ),
        'upcoming' => array(
            'label'  => 'Pendiente',
            'icon'   => '•',
            'bg'     => '#f3f4f6',
            'color'  => '#374151',
            'border' => '#d1d5db',
            'row_bg' => '#ffffff',
        ),
    );

    return isset($map[$status]) ? $map[$status] : $map['upcoming'];
}
