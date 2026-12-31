<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns vendor onboarding status: 'pending' (hidden, direct outreach only) or 'active' (visible & broadcast-eligible).
 */
function mp_campaigns_get_vendor_status($vendor_id) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return 'active';
    }
    $val = (string) get_user_meta($vendor_id, '_mp_vendor_onboarding_status', true);
    return ($val === 'pending') ? 'pending' : 'active';
}

/**
 * Updates vendor onboarding status. Switching to 'active' also removes the vendor slug from manual hidden slugs.
 */
function mp_campaigns_set_vendor_status($vendor_id, $status) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return false;
    }

    $clean = ($status === 'pending') ? 'pending' : 'active';
    update_user_meta($vendor_id, '_mp_vendor_onboarding_status', $clean);

    if ($clean === 'active') {
        $user = get_user_by('id', $vendor_id);
        if ($user instanceof WP_User && function_exists('mp_site_unhide_provider_slug')) {
            mp_site_unhide_provider_slug(array($user->user_nicename, $user->user_login));
        }
    }

    return true;
}

/**
 * Ensures a persistent activation/onboarding invite token exists for a vendor and returns its full URL.
 */
function mp_campaigns_ensure_invite_token($vendor_id) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1) {
        return array('token' => '', 'url' => '');
    }

    $token = (string) get_user_meta($vendor_id, '_mp_vendor_invite_token', true);
    if ($token === '') {
        $token = mp_campaigns_generate_token();
        update_user_meta($vendor_id, '_mp_vendor_invite_token', $token);
    }

    $url = add_query_arg('token', $token, mp_campaigns_get_frontend_url() . '/activar-perfil');
    return array(
        'token' => $token,
        'url'   => $url,
    );
}

/**
 * Finds a vendor WP_User matching the given onboarding invite token.
 */
function mp_campaigns_find_vendor_by_invite_token($token) {
    $token = trim((string) $token);
    if ($token === '' || strlen($token) < 16) {
        return null;
    }

    $users = get_users(array(
        'meta_key'   => '_mp_vendor_invite_token',
        'meta_value' => $token,
        'number'     => 1,
    ));

    return (!empty($users) && $users[0] instanceof WP_User) ? $users[0] : null;
}

/**
 * Returns the vendor's Promo / Redes metadata for social campaigns.
 *
 * @return array{gallery_ids: int[], video_id: int, x_handle: string, telegram: string, hashtags: string}
 */
function mp_campaigns_get_vendor_promo($vendor_id) {
    $vendor_id   = absint($vendor_id);
    $raw_gallery = get_user_meta($vendor_id, '_mp_promo_gallery', true);
    $gallery_ids = array();
    if (is_array($raw_gallery)) {
        foreach ($raw_gallery as $id) {
            $id = absint($id);
            if ($id > 0) {
                $gallery_ids[] = $id;
            }
        }
    }

    $video_id = absint(get_user_meta($vendor_id, '_mp_promo_video_id', true));
    $x_handle = trim((string) get_user_meta($vendor_id, '_mp_promo_x_handle', true));
    $telegram = trim((string) get_user_meta($vendor_id, '_mp_promo_telegram', true));
    $hashtags = trim((string) get_user_meta($vendor_id, '_mp_promo_hashtags', true));
    $seo_t    = trim((string) get_user_meta($vendor_id, '_mp_seo_title', true));
    $seo_d    = trim((string) get_user_meta($vendor_id, '_mp_seo_description', true));

    if ($x_handle === '') {
        $x_handle = trim((string) get_user_meta($vendor_id, 'provider_twitter', true));
        if ($x_handle === '') {
            $x_handle = trim((string) get_user_meta($vendor_id, 'vendor_twitter', true));
        }
    }

    return array(
        'gallery_ids'     => array_values(array_unique($gallery_ids)),
        'video_id'        => $video_id,
        'x_handle'        => $x_handle,
        'telegram'        => $telegram,
        'hashtags'        => $hashtags,
        'seo_title'       => $seo_t,
        'seo_description' => $seo_d,
    );
}

/**
 * Saves the vendor's Promo / Redes metadata.
 */
function mp_campaigns_save_vendor_promo($vendor_id, $data) {
    $vendor_id = absint($vendor_id);
    if ($vendor_id < 1 || !is_array($data)) {
        return false;
    }

    $gallery_ids = array();
    if (isset($data['gallery_ids'])) {
        $raw = is_array($data['gallery_ids']) ? $data['gallery_ids'] : explode(',', (string) $data['gallery_ids']);
        foreach ($raw as $id) {
            $id = absint(trim((string) $id));
            if ($id > 0) {
                $gallery_ids[] = $id;
            }
        }
    }

    $video_id = isset($data['video_id']) ? absint($data['video_id']) : 0;
    $x_handle = isset($data['x_handle']) ? sanitize_text_field(trim((string) $data['x_handle'])) : '';
    $telegram = isset($data['telegram']) ? sanitize_text_field(trim((string) $data['telegram'])) : '';
    $hashtags = isset($data['hashtags']) ? sanitize_text_field(trim((string) $data['hashtags'])) : '';

    update_user_meta($vendor_id, '_mp_promo_gallery', array_values(array_unique($gallery_ids)));
    update_user_meta($vendor_id, '_mp_promo_video_id', $video_id);
    update_user_meta($vendor_id, '_mp_promo_x_handle', $x_handle);
    update_user_meta($vendor_id, '_mp_promo_telegram', $telegram);
    update_user_meta($vendor_id, '_mp_promo_hashtags', $hashtags);

    if (array_key_exists('seo_title', $data)) {
        update_user_meta($vendor_id, '_mp_seo_title', sanitize_text_field(trim((string) $data['seo_title'])));
    }
    if (array_key_exists('seo_description', $data)) {
        update_user_meta($vendor_id, '_mp_seo_description', sanitize_textarea_field(trim((string) $data['seo_description'])));
    }

    return true;
}

/**
 * Formats an X handle cleanly (extracts @username from URL or bare handle).
 */
function mp_campaigns_normalize_x_handle($raw) {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('#(?:twitter|x)\.com/([A-Za-z0-9_]{1,30})#i', $raw, $m)) {
        return '@' . $m[1];
    }
    $clean = ltrim($raw, '@');
    return preg_match('/^[A-Za-z0-9_]{1,30}$/', $clean) ? ('@' . $clean) : $raw;
}

/**
 * Reads the vendor's main profile photo attachment ID (provider_image / vendor_image).
 */
function mp_campaigns_get_vendor_main_image_id($vendor_id) {
    $keys = array('provider_image', 'vendor_image');
    foreach ($keys as $key) {
        $val = get_user_meta($vendor_id, $key, true);
        if (is_numeric($val) && (int) $val > 0) {
            return (int) $val;
        }
        if (is_array($val) && !empty($val['ID'])) {
            return (int) $val['ID'];
        }
    }
    return 0;
}

/**
 * Builds the complete dictionary of placeholders for a vendor/campaign message or post.
 *
 * @return array<string, string>
 */
function mp_campaigns_build_vendor_vars($vendor_id = 0, $campaign = null, $cv_row = null) {
    $utm_code    = ($campaign && !empty($campaign->utm_enabled)) ? (string) $campaign->code : '';
    $site_name   = trim((string) get_bloginfo('name')) ?: 'Plataforma';
    $site_link   = mp_campaigns_get_site_public_url($utm_code, 'x');
    $vendor_id   = absint($vendor_id);

    $vars = array(
        'sitio'             => $site_name,
        'link_sitio'        => $site_link,
        'nombre'            => '',
        'link_vendor'       => $site_link,
        'x_handle'          => '',
        'instagram'         => '',
        'whatsapp_link'     => '',
        'telegram_link'     => '',
        'comuna'            => '',
        'precio'            => '',
        'hashtags'          => '',
        'link_activacion'   => '',
        'link_optin'        => '',
        'monto_total'       => '',
        'fee_base'          => '',
        'extras'            => '',
        'multa'             => '',
        'fecha_vencimiento' => '',
        'link_pago'         => '',
        'dias_atraso'       => '0',
    );

    if ($vendor_id < 1) {
        return $vars;
    }

    $user = get_user_by('id', $vendor_id);
    if (!$user instanceof WP_User) {
        return $vars;
    }

    $promo  = mp_campaigns_get_vendor_promo($vendor_id);
    $invite = mp_campaigns_ensure_invite_token($vendor_id);

    $phone_raw = get_user_meta($vendor_id, 'provider_phone', true);
    if (!$phone_raw) {
        $phone_raw = get_user_meta($vendor_id, 'vendor_phone', true);
    }
    $phone_digits = function_exists('mp_site_normalize_phone')
        ? mp_site_normalize_phone($phone_raw)
        : preg_replace('/\D+/', '', (string) $phone_raw);

    $instagram = trim((string) get_user_meta($vendor_id, 'provider_instagram', true));
    if ($instagram === '') {
        $instagram = trim((string) get_user_meta($vendor_id, 'vendor_instagram', true));
    }

    $district = get_user_meta($vendor_id, 'provider_district', true);
    if (is_array($district)) {
        $district = isset($district['label']) ? (string) $district['label'] : '';
    }
    if (trim((string) $district) === '') {
        $d_leg    = get_user_meta($vendor_id, 'vendor_districts', true);
        $district = is_array($d_leg) ? (string) ($d_leg['label'] ?? '') : (string) $d_leg;
    }

    $price = get_user_meta($vendor_id, 'provider_price', true);
    if (!is_numeric($price)) {
        $price = get_user_meta($vendor_id, 'vendor_price', true);
    }

    $tg_clean = ltrim(trim($promo['telegram']), '@');

    $vars['nombre']          = mp_campaigns_get_vendor_display_name($user);
    $vars['link_vendor']     = mp_campaigns_get_vendor_public_url($user, $utm_code, 'x');
    $vars['x_handle']        = mp_campaigns_normalize_x_handle($promo['x_handle']);
    $vars['instagram']       = $instagram;
    $vars['whatsapp_link']   = ($phone_digits !== '') ? ('https://wa.me/' . $phone_digits) : '';
    $vars['telegram_link']   = ($tg_clean !== '') ? ('https://t.me/' . $tg_clean) : '';
    $vars['comuna']          = trim((string) $district);
    $vars['precio']          = is_numeric($price) && (int) $price > 0 ? mp_campaigns_format_clp($price) : '';
    $vars['hashtags']        = $promo['hashtags'];
    $vars['link_activacion'] = $invite['url'];

    if ($campaign && is_object($campaign) && !empty($campaign->price_clp)) {
        $vars['monto_total'] = mp_campaigns_format_clp($campaign->price_clp);
    }

    if ($cv_row && is_object($cv_row) && !empty($cv_row->optin_token)) {
        $vars['link_optin'] = add_query_arg('token', (string) $cv_row->optin_token, mp_campaigns_get_frontend_url() . '/campana-optin');
    }

    return $vars;
}
