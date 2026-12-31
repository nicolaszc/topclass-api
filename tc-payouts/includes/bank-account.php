<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Derives a binary 256-bit key for encrypting stored bank account numbers.
 */
function mp_payouts_encryption_key() {
    $seed = defined('MP_PAYOUTS_ENCRYPTION_KEY') && trim((string) MP_PAYOUTS_ENCRYPTION_KEY) !== ''
        ? (string) MP_PAYOUTS_ENCRYPTION_KEY
        : wp_salt('auth');

    return hash('sha256', $seed, true);
}

/**
 * Encrypts a sensitive string using AES-256-CBC with a random IV.
 */
function mp_payouts_encrypt_secret($plain) {
    $plain = trim((string) $plain);
    if ($plain === '' || !function_exists('openssl_encrypt')) {
        return $plain;
    }

    try {
        $iv = random_bytes(16);
    } catch (Exception $e) {
        $iv = openssl_random_pseudo_bytes(16);
    }

    $cipher = openssl_encrypt($plain, 'aes-256-cbc', mp_payouts_encryption_key(), OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        return $plain;
    }

    return 'enc:v1:' . base64_encode($iv . $cipher);
}

/**
 * Decrypts a value stored by mp_payouts_encrypt_secret().
 */
function mp_payouts_decrypt_secret($stored) {
    $stored = (string) $stored;
    if (strpos($stored, 'enc:v1:') !== 0) {
        return $stored;
    }

    if (!function_exists('openssl_decrypt')) {
        return '';
    }

    $raw = base64_decode(substr($stored, 7), true);
    if ($raw === false || strlen($raw) <= 16) {
        return '';
    }

    $iv     = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $plain  = openssl_decrypt($cipher, 'aes-256-cbc', mp_payouts_encryption_key(), OPENSSL_RAW_DATA, $iv);

    return is_string($plain) ? $plain : '';
}

/**
 * Masks an account number keeping only the last 4 digits visible.
 */
function mp_payouts_mask_account_number($plain) {
    $plain = trim((string) $plain);
    if ($plain === '') {
        return '';
    }

    $len = strlen($plain);
    if ($len <= 4) {
        return '•••• ' . $plain;
    }

    return '•••• ' . substr($plain, -4);
}

/**
 * Returns the vendor's normalized bank account data and antifraud cooldown status.
 *
 * @return array{country: string, holder_name: string, tax_id: string, bank_name: string, account_type: string, account_number: string, account_masked: string, receipt_email: string, updated_at: string, is_complete: bool, in_cooldown: bool, cooldown_until: string}
 */
function mp_payouts_get_vendor_bank($vendor_id, $include_account_number = true) {
    $vendor_id = absint($vendor_id);
    $raw       = get_user_meta($vendor_id, '_mp_payout_bank_account', true);
    $data      = is_array($raw) ? $raw : array();

    $country       = isset($data['country']) ? strtoupper(sanitize_text_field((string) $data['country'])) : 'CL';
    $holder_name   = isset($data['holder_name']) ? sanitize_text_field((string) $data['holder_name']) : '';
    $tax_id        = isset($data['tax_id']) ? sanitize_text_field((string) $data['tax_id']) : '';
    $bank_name     = isset($data['bank_name']) ? sanitize_text_field((string) $data['bank_name']) : '';
    $account_type  = isset($data['account_type']) ? sanitize_key((string) $data['account_type']) : 'cuenta_corriente';
    $receipt_email = isset($data['receipt_email']) ? sanitize_email((string) $data['receipt_email']) : '';
    $updated_at    = (string) get_user_meta($vendor_id, '_mp_payout_bank_updated_at', true);

    $stored_num = isset($data['account_number']) ? (string) $data['account_number'] : '';
    $plain_num  = $stored_num !== '' ? mp_payouts_decrypt_secret($stored_num) : '';
    $masked     = mp_payouts_mask_account_number($plain_num);

    $settings       = mp_payouts_get_settings();
    $cooldown_hours = max(0, (int) $settings['bank_change_cooldown_hours']);
    $in_cooldown    = false;
    $cooldown_until = '';

    if ($cooldown_hours > 0 && $updated_at !== '') {
        $updated_ts = strtotime($updated_at);
        if ($updated_ts) {
            $until_ts = $updated_ts + ($cooldown_hours * HOUR_IN_SECONDS);
            if (time() < $until_ts) {
                $in_cooldown    = true;
                $cooldown_until = wp_date('d/m/Y H:i', $until_ts);
            }
        }
    }

    $is_complete = ($holder_name !== '' && $bank_name !== '' && $plain_num !== '');

    return array(
        'country'        => $country !== '' ? $country : 'CL',
        'holder_name'    => $holder_name,
        'tax_id'         => $tax_id,
        'bank_name'      => $bank_name,
        'account_type'   => $account_type,
        'account_number' => $include_account_number ? $plain_num : '',
        'account_masked' => $masked,
        'receipt_email'  => $receipt_email,
        'updated_at'     => $updated_at,
        'is_complete'    => $is_complete,
        'in_cooldown'    => $in_cooldown,
        'cooldown_until' => $cooldown_until,
    );
}

/**
 * Validates, encrypts, and saves a vendor's bank account details with antifraud change alerts.
 *
 * @return array|WP_Error Normalized bank array on success.
 */
function mp_payouts_save_vendor_bank($vendor_id, $raw, $actor = 'vendor') {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1 || !is_array($raw)) {
        return new WP_Error('invalid_input', 'Datos bancarios inválidos.');
    }

    $countries     = mp_payouts_get_countries();
    $account_types = mp_payouts_get_account_types();

    $country       = isset($raw['country']) ? strtoupper(sanitize_text_field((string) $raw['country'])) : 'CL';
    $holder_name   = isset($raw['holder_name']) ? trim(sanitize_text_field((string) $raw['holder_name'])) : '';
    $tax_id        = isset($raw['tax_id']) ? trim(sanitize_text_field((string) $raw['tax_id'])) : '';
    $bank_name     = isset($raw['bank_name']) ? trim(sanitize_text_field((string) $raw['bank_name'])) : '';
    $account_type  = isset($raw['account_type']) ? sanitize_key((string) $raw['account_type']) : 'cuenta_corriente';
    $account_input = isset($raw['account_number']) ? trim(sanitize_text_field((string) $raw['account_number'])) : '';
    $receipt_email = isset($raw['receipt_email']) ? sanitize_email((string) $raw['receipt_email']) : '';

    if (!isset($countries[$country])) {
        $country = 'CL';
    }
    if (!isset($account_types[$account_type])) {
        $account_type = 'otro';
    }

    $previous       = mp_payouts_get_vendor_bank($vendor_id, true);
    $account_number = $account_input !== '' ? $account_input : $previous['account_number'];

    if ($holder_name === '' || $bank_name === '' || $account_number === '') {
        return new WP_Error('missing_fields', 'Titular, banco y número de cuenta son obligatorios.');
    }

    $changed_sensitive = (
        $previous['account_number'] !== $account_number
        || strtolower($previous['bank_name']) !== strtolower($bank_name)
        || $previous['country'] !== $country
    );

    $stored = array(
        'country'        => $country,
        'holder_name'    => $holder_name,
        'tax_id'         => $tax_id,
        'bank_name'      => $bank_name,
        'account_type'   => $account_type,
        'account_number' => mp_payouts_encrypt_secret($account_number),
        'receipt_email'  => $receipt_email,
    );

    update_user_meta($vendor_id, '_mp_payout_bank_account', $stored);

    if ($changed_sensitive) {
        update_user_meta($vendor_id, '_mp_payout_bank_updated_at', gmdate('Y-m-d H:i:s'));

        $user        = get_user_by('id', $vendor_id);
        $vendor_name = mp_payouts_get_vendor_display_name($user ?: $vendor_id);
        $masked_new  = mp_payouts_mask_account_number($account_number);
        $site_name   = trim((string) get_bloginfo('name')) ?: 'Plataforma';

        if ($user instanceof WP_User && is_email($user->user_email)) {
            $subject = sprintf('[%s] Tus datos bancarios fueron actualizados', $site_name);
            $body    = sprintf(
                "Hola %s,\n\nTe confirmamos que tus datos bancarios para recibir liquidaciones en %s fueron actualizados:\n\n- País: %s\n- Banco: %s\n- Cuenta: %s\n- Actualizado por: %s\n\nSi tú NO realizaste este cambio, contáctanos de inmediato.",
                $vendor_name,
                $site_name,
                $countries[$country],
                $bank_name,
                $masked_new,
                $actor === 'admin' ? 'Administrador' : 'Tu cuenta'
            );
            wp_mail($user->user_email, $subject, $body);
        }

        if (function_exists('mp_site_send_admin_alert')) {
            $msg = sprintf(
                "Vendor: %s\nPaís: %s\nBanco: %s\nCuenta: %s\nActor: %s",
                $vendor_name,
                $countries[$country],
                $bank_name,
                $masked_new,
                $actor
            );
            mp_site_send_admin_alert('payout_bank_change_' . $vendor_id . '_' . time(), 'Cambio de cuenta bancaria de vendor', $msg, 0);
        }
    }

    return mp_payouts_get_vendor_bank($vendor_id, true);
}
