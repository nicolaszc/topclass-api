<?php

if (!defined('ABSPATH')) {
    exit;
}

function mp_site_get_brand_name() {
    $config = mp_site_get_config();
    return $config['brand_name'];
}

function mp_site_get_brand_slug() {
    $config = mp_site_get_config();
    return $config['site_slug'];
}

function mp_site_get_site_label() {
    $config = mp_site_get_config();
    return $config['site_label'];
}

function mp_site_get_s3_env_prefix() {
    $config = mp_site_get_config();
    return $config['s3_env_prefix'];
}

function mp_site_get_api_namespace() {
    $config = mp_site_get_config();
    return $config['api_namespace'];
}

/**
 * Normalizes a phone number keeping digits only.
 */
function mp_site_normalize_phone($phone) {
    $digits = preg_replace('/\D+/', '', (string) $phone);
    return is_string($digits) ? $digits : '';
}

/**
 * Formats a normalized phone number for display: +(CC) P [AA] XXXX XXXX.
 * Omits area code for Chile (56). Returns raw digits if shorter than 10 characters.
 */
function mp_site_format_phone($phone) {
    $digits = mp_site_normalize_phone($phone);
    $len    = strlen($digits);

    if ($len === 0) {
        return null;
    }

    if ($len < 10) {
        return $digits;
    }

    $local_raw    = substr($digits, -8);
    $local_parts  = str_split($local_raw, 4);
    $local        = implode(' ', $local_parts);
    $country_code = substr($digits, 0, 2);
    $mobile_pref  = substr($digits, 2, 1);

    $prefix_len = $len - 8;
    if ($country_code !== '56' && $prefix_len > 3) {
        $area_code = substr($digits, 3, $prefix_len - 3);
        return sprintf('+(%s) %s %s %s', $country_code, $mobile_pref, $area_code, $local);
    }

    return sprintf('+(%s) %s %s', $country_code, $mobile_pref, $local);
}

/**
 * Converts an ACF image/file field value (URL string, array, or attachment ID) to a clean URL or null.
 */
function mp_site_resolve_acf_asset_url($value) {
    if (empty($value)) {
        return null;
    }

    if (is_string($value)) {
        $url = esc_url_raw(trim($value));
        return $url !== '' ? $url : null;
    }

    if (is_array($value) && !empty($value['url'])) {
        $url = esc_url_raw(trim((string) $value['url']));
        return $url !== '' ? $url : null;
    }

    if (is_numeric($value) && function_exists('wp_get_attachment_url')) {
        $url = wp_get_attachment_url((int) $value);
        return $url ? esc_url_raw($url) : null;
    }

    return null;
}

/**
 * Normalizes optional strings, returning null when empty.
 */
function mp_site_nullable_string($value) {
    if ($value === null || is_array($value) || is_object($value)) {
        return null;
    }

    $trimmed = trim((string) $value);
    return $trimmed !== '' ? $trimmed : null;
}

/**
 * Reads branding assets from ACF Options (branding_branding).
 */
function mp_site_read_acf_branding() {
    $branding = array(
        'iso'        => null,
        'isoLoading' => null,
        'sparkle'    => null,
    );

    if (!function_exists('have_rows') || !have_rows('branding_branding', 'options')) {
        return $branding;
    }

    while (have_rows('branding_branding', 'options')) {
        the_row();
        $branding['iso']        = mp_site_resolve_acf_asset_url(get_sub_field('iso'));
        $branding['isoLoading'] = mp_site_resolve_acf_asset_url(get_sub_field('iso_loading'));
        $branding['sparkle']    = mp_site_resolve_acf_asset_url(get_sub_field('sparkle'));
    }

    return $branding;
}

/**
 * Empty normalized structure for a visual theme section (header, body, footer).
 */
function mp_site_empty_section_theme() {
    return array(
        'text'       => array(
            'main'      => null,
            'secondary' => null,
            'tertiary'  => null,
        ),
        'background' => array(
            'color'      => null,
            'image'      => null,
            'size'       => null,
            'position'   => null,
            'attachment' => null,
        ),
        'gradient'   => array(
            'show'   => false,
            'height' => null,
            'from'   => null,
            'to'     => null,
        ),
    );
}

/**
 * Reads a link style group (primary_link_styles / secondary_link_styles) from ACF Options.
 */
function mp_site_read_acf_link_styles($field_key) {
    $styles = array(
        'regular' => array('background' => null, 'border' => null, 'color' => null),
        'hover'   => array('background' => null, 'border' => null),
    );

    if (!function_exists('have_rows') || !have_rows($field_key, 'options')) {
        return $styles;
    }

    while (have_rows($field_key, 'options')) {
        the_row();
        if (!have_rows('events', 'options')) {
            continue;
        }
        while (have_rows('events', 'options')) {
            the_row();
            if (have_rows('regular')) {
                while (have_rows('regular')) {
                    the_row();
                    $styles['regular']['background'] = mp_site_nullable_string(get_sub_field('background'));
                    $styles['regular']['border']     = mp_site_nullable_string(get_sub_field('border'));
                    $styles['regular']['color']      = mp_site_nullable_string(get_sub_field('color'));
                }
            }
            if (have_rows('hover')) {
                while (have_rows('hover')) {
                    the_row();
                    $styles['hover']['background'] = mp_site_nullable_string(get_sub_field('background'));
                    $styles['hover']['border']     = mp_site_nullable_string(get_sub_field('border'));
                }
            }
        }
    }

    return $styles;
}

/**
 * Reads and normalizes palette, typography, sections, and background animation from ACF Options.
 */
function mp_site_read_acf_theme() {
    $theme = array(
        'typography'          => array(),
        'colors'              => array(
            'light'                => null,
            'dark'                 => null,
            'primary'              => null,
            'primaryBorder'        => null,
            'primaryText'          => null,
            'primaryHover'         => null,
            'primaryHoverBorder'   => null,
            'secondary'            => null,
            'secondaryBorder'      => null,
            'secondaryHover'       => null,
            'secondaryHoverBorder' => null,
        ),
        'sections'            => array(
            'header' => mp_site_empty_section_theme(),
            'body'   => mp_site_empty_section_theme(),
            'footer' => mp_site_empty_section_theme(),
        ),
        'backgroundAnimation' => array(
            'effect'    => null,
            'blendMode' => null,
            'opacity'   => null,
        ),
    );

    if (!function_exists('have_rows')) {
        return $theme;
    }

    if (have_rows('typography', 'options')) {
        while (have_rows('typography', 'options')) {
            the_row();
            $family = mp_site_nullable_string(get_sub_field('typo'));
            if ($family !== null) {
                $theme['typography'][] = $family;
            }
        }
    }

    if (have_rows('colors', 'options')) {
        while (have_rows('colors', 'options')) {
            the_row();
            $theme['colors']['light'] = mp_site_nullable_string(get_sub_field('light_color'));
            $theme['colors']['dark']  = mp_site_nullable_string(get_sub_field('dark_color'));
        }
    }

    $primary = mp_site_read_acf_link_styles('primary_link_styles');
    $theme['colors']['primary']            = $primary['regular']['background'];
    $theme['colors']['primaryBorder']      = $primary['regular']['border'];
    $theme['colors']['primaryText']        = $primary['regular']['color'];
    $theme['colors']['primaryHover']       = $primary['hover']['background'];
    $theme['colors']['primaryHoverBorder'] = $primary['hover']['border'];

    $secondary = mp_site_read_acf_link_styles('secondary_link_styles');
    $theme['colors']['secondary']            = $secondary['regular']['background'];
    $theme['colors']['secondaryBorder']      = $secondary['regular']['border'];
    $theme['colors']['secondaryHover']       = $secondary['hover']['background'];
    $theme['colors']['secondaryHoverBorder'] = $secondary['hover']['border'];

    if (have_rows('bkg_animation', 'options')) {
        while (have_rows('bkg_animation', 'options')) {
            the_row();
            $opacity = get_sub_field('bkg_animation_opacity');
            $theme['backgroundAnimation']['effect']    = mp_site_nullable_string(get_sub_field('bkg_effect'));
            $theme['backgroundAnimation']['blendMode'] = mp_site_nullable_string(get_sub_field('bkg_blend_mode'));
            $theme['backgroundAnimation']['opacity']   = is_numeric($opacity) ? (float) $opacity : null;
        }
    }

    $section_fields = array(
        'header_styles' => 'header',
        'body_styles'   => 'body',
        'footer_styles' => 'footer',
    );

    foreach ($section_fields as $acf_key => $section_name) {
        if (!have_rows($acf_key, 'options')) {
            continue;
        }
        while (have_rows($acf_key, 'options')) {
            the_row();
            if (have_rows('text', 'options')) {
                while (have_rows('text', 'options')) {
                    the_row();
                    $theme['sections'][$section_name]['text']['main']      = mp_site_nullable_string(get_sub_field('main_color'));
                    $theme['sections'][$section_name]['text']['secondary'] = mp_site_nullable_string(get_sub_field('secondary_color'));
                    $tertiary                                              = mp_site_nullable_string(get_sub_field('tertiary_color'));
                    if ($tertiary === null) {
                        $tertiary = mp_site_nullable_string(get_sub_field('terciary_color'));
                    }
                    $theme['sections'][$section_name]['text']['tertiary']  = $tertiary;
                }
            }
            if (have_rows('background', 'options')) {
                while (have_rows('background', 'options')) {
                    the_row();
                    $theme['sections'][$section_name]['background']['color']      = mp_site_nullable_string(get_sub_field('color'));
                    $theme['sections'][$section_name]['background']['image']      = mp_site_resolve_acf_asset_url(get_sub_field('img'));
                    $theme['sections'][$section_name]['background']['size']       = mp_site_nullable_string(get_sub_field('size'));
                    $theme['sections'][$section_name]['background']['position']   = mp_site_nullable_string(get_sub_field('position'));
                    $theme['sections'][$section_name]['background']['attachment'] = mp_site_nullable_string(get_sub_field('attachment'));
                }
            }
            if (have_rows('gradient', 'options')) {
                while (have_rows('gradient', 'options')) {
                    the_row();
                    $theme['sections'][$section_name]['gradient']['show']   = (bool) get_sub_field('show');
                    $theme['sections'][$section_name]['gradient']['height'] = mp_site_nullable_string(get_sub_field('height'));
                    $theme['sections'][$section_name]['gradient']['from']   = mp_site_nullable_string(get_sub_field('color_1'));
                    $theme['sections'][$section_name]['gradient']['to']     = mp_site_nullable_string(get_sub_field('color_2'));
                }
            }
        }
    }

    return $theme;
}

/**
 * Returns a custom avatar from ACF (custom_avatar, falling back to legacy avatar_personalizado).
 * Preserves the original WordPress avatar URL if none is set.
 */
function mp_site_custom_avatar_from_acf($url, $id_or_email, $args) {
    if (!function_exists('get_field')) {
        return $url;
    }

    $user = false;
    if (is_numeric($id_or_email)) {
        $user = get_user_by('id', (int) $id_or_email);
    } elseif (is_object($id_or_email) && !empty($id_or_email->user_id)) {
        $user = get_user_by('id', (int) $id_or_email->user_id);
    } elseif (is_string($id_or_email)) {
        $user = get_user_by('email', $id_or_email);
    }

    if ($user) {
        $custom_avatar_id = get_field('custom_avatar', 'user_' . $user->ID);
        if (!$custom_avatar_id) {
            $custom_avatar_id = get_field('avatar_personalizado', 'user_' . $user->ID);
        }
        if ($custom_avatar_id) {
            $size       = isset($args['size']) ? $args['size'] : 96;
            $custom_url = wp_get_attachment_image_url($custom_avatar_id, $size);
            if ($custom_url) {
                return $custom_url;
            }
        }
    }

    return $url;
}
add_filter('get_avatar_url', 'mp_site_custom_avatar_from_acf', 10, 3);

/**
 * Sends CORS headers on REST responses belonging to this plugin's namespace.
 */
function mp_site_send_cors_headers($served, $result, $request, $server) {
    $namespace = mp_site_get_api_namespace();
    $route     = method_exists($request, 'get_route') ? (string) $request->get_route() : '';

    if (strpos($route, '/' . $namespace . '/') !== 0 && $route !== '/' . $namespace) {
        return $served;
    }

    $config  = mp_site_get_config();
    $allowed = trim($config['allowed_cors_origins']);
    $origin  = isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : '';

    if ($allowed === '*') {
        header('Access-Control-Allow-Origin: *');
    } elseif ($origin !== '') {
        $origins = array_map('trim', explode(',', $allowed));
        if (in_array($origin, $origins, true)) {
            header('Access-Control-Allow-Origin: ' . esc_url_raw($origin));
            header('Vary: Origin');
        }
    }

    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Media-Preview-Token');

    return $served;
}
add_filter('rest_pre_serve_request', 'mp_site_send_cors_headers', 10, 4);
