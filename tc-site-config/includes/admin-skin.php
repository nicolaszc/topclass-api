<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks whether a user has admin or staff collaborator capabilities.
 *
 * @param WP_User|int $user User object or ID.
 * @return bool
 */
function mp_site_user_is_staff_or_admin($user) {
    if (!$user instanceof WP_User) {
        $user = get_user_by('id', absint($user));
    }
    if (!$user instanceof WP_User) {
        return false;
    }

    if (user_can($user, 'manage_options')) {
        return true;
    }

    $staff_caps = array(
        'mp_manage_messaging',
        'mp_manage_billing',
        'mp_manage_payouts',
        'mp_manage_campaigns',
        'mp_view_platform_readonly',
    );
    foreach ($staff_caps as $cap) {
        if (user_can($user, $cap)) {
            return true;
        }
    }

    return false;
}

/**
 * Creates a single-use short-lived SSO URL that logs the user into WordPress Admin
 * directly from the frontend login drawer without exposing wp-login.php.
 *
 * @param int    $user_id     Target WordPress user ID.
 * @param string $redirect_to Optional internal wp-admin redirect target.
 * @param int    $ttl_seconds Token lifetime in seconds (clamped 60s..7d; default 90s).
 * @return string
 */
function mp_site_create_wp_sso_url($user_id, $redirect_to = '', $ttl_seconds = 90) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return '';
    }

    $ttl = max(60, min(7 * DAY_IN_SECONDS, absint($ttl_seconds)));

    try {
        $token = bin2hex(random_bytes(32));
    } catch (Exception $e) {
        $token = hash('sha256', wp_generate_password(64, true, true) . microtime(true) . $user_id);
    }

    $key     = 'mp_sso_' . hash('sha256', $token);
    $payload = array(
        'user_id'     => $user_id,
        'redirect_to' => $redirect_to !== '' ? esc_url_raw($redirect_to) : '',
    );

    set_transient($key, $payload, $ttl);

    return add_query_arg(
        array(
            'action' => 'mp_sso',
            'token'  => $token,
        ),
        wp_login_url()
    );
}

/**
 * Builds a landing URL prefilled with the vendor's username and public slug.
 *
 * @param WP_User|int $user User object or ID.
 * @return string
 */
function mp_site_get_landing_access_url($user) {
    if (!$user instanceof WP_User) {
        $user = get_user_by('id', absint($user));
    }
    if (!$user instanceof WP_User) {
        return mp_site_get_frontend_base_url() . '/activar-perfil';
    }

    $slug = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);

    return add_query_arg(
        array(
            'user' => (string) $user->user_login,
            'slug' => $slug,
        ),
        mp_site_get_frontend_base_url() . '/activar-perfil'
    );
}

/**
 * Handles single-use SSO handoff requests on wp-login.php?action=mp_sso&token=...
 */
function mp_site_handle_wp_sso_login() {
    $action = isset($_GET['action']) ? sanitize_key((string) $_GET['action']) : '';
    if ($action !== 'mp_sso') {
        return;
    }

    $token = isset($_GET['token']) ? trim((string) wp_unslash($_GET['token'])) : '';
    if ($token === '' || strlen($token) < 32) {
        wp_redirect(add_query_arg('sso_error', 'expired', mp_site_get_frontend_login_url()), 302);
        exit;
    }

    $key     = 'mp_sso_' . hash('sha256', $token);
    $payload = get_transient($key);
    delete_transient($key);

    if (!is_array($payload) || empty($payload['user_id'])) {
        wp_redirect(add_query_arg('sso_error', 'expired', mp_site_get_frontend_login_url()), 302);
        exit;
    }

    $user = get_user_by('id', absint($payload['user_id']));
    if (!$user instanceof WP_User) {
        wp_redirect(add_query_arg('sso_error', 'expired', mp_site_get_frontend_login_url()), 302);
        exit;
    }

    wp_clear_auth_cookie();
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, true, is_ssl());
    do_action('wp_login', $user->user_login, $user);

    $target = '';
    if (!empty($payload['redirect_to'])) {
        $target = (string) $payload['redirect_to'];
    } elseif (mp_site_user_is_staff_or_admin($user)) {
        $target = admin_url();
    } else {
        $target = admin_url('profile.php');
    }

    wp_safe_redirect($target);
    exit;
}
add_action('login_init', 'mp_site_handle_wp_sso_login', 1);

/**
 * Optionally disables direct access to wp-login.php, redirecting users to the
 * single frontend login entry point. Bypassable via `MP_ALLOW_WP_LOGIN` constant.
 */
function mp_site_guard_wp_login() {
    if (defined('MP_ALLOW_WP_LOGIN') && MP_ALLOW_WP_LOGIN === true) {
        return;
    }

    $options = mp_site_get_saved_options();
    if (empty($options['adminSkin']['disableWpLogin'])) {
        return;
    }

    $action = isset($_REQUEST['action']) ? sanitize_key((string) $_REQUEST['action']) : '';
    $allowed_actions = array('mp_sso', 'logout', 'rp', 'resetpass', 'postpass');
    if (in_array($action, $allowed_actions, true)) {
        return;
    }

    wp_redirect(mp_site_get_frontend_login_url(), 302);
    exit;
}
add_action('login_init', 'mp_site_guard_wp_login', 5);

/**
 * Extracts a safe CSS color token for admin/login skin rendering.
 */
function mp_site_skin_color($value, $fallback) {
    $value = trim((string) $value);
    if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) || preg_match('/^rgba?\(\s*[\d.\s,%\/]+\)$/', $value)) {
        return $value;
    }
    return $fallback;
}

/**
 * Dynamic branded CSS for wp-login.php driven by Site Config palette and isotipo.
 */
function mp_site_enqueue_login_skin() {
    $options = mp_site_get_saved_options();
    if (empty($options['adminSkin']['enabled'])) {
        return;
    }

    $light       = isset($options['theme']['light']) && is_array($options['theme']['light']) ? $options['theme']['light'] : array();
    $bg          = mp_site_skin_color($light['bg'] ?? '', '#9d0e49');
    $bg_mid      = mp_site_skin_color($light['gradientMid'] ?? '', '#7a0636');
    $bg_deep     = mp_site_skin_color($light['bgDeep'] ?? '', '#590025');
    $cta         = mp_site_skin_color($light['cta'] ?? '', '#eb0063');
    $accent      = mp_site_skin_color($light['accent'] ?? '', '#6ecdff');
    $iso_url     = !empty($options['branding']['iso']) ? esc_url_raw((string) $options['branding']['iso']) : '';
    $brand_label = !empty($options['branding']['brandText'])
        ? (string) $options['branding']['brandText']
        : (string) mp_site_get_config()['brand_name'];
    ?>
    <style type="text/css">
        html {
            background: <?php echo esc_html($bg); ?> !important;
        }

        body.login {
            font-family: Montserrat, system-ui, -apple-system, "Helvetica Neue", Arial, sans-serif;
            background: <?php echo esc_html($bg); ?>;
            background: -moz-linear-gradient(<?php echo esc_html($bg_mid); ?> 0%, <?php echo esc_html($bg); ?> 50%, <?php echo esc_html($bg_deep); ?> 100%);
            background: -webkit-linear-gradient(<?php echo esc_html($bg_mid); ?> 0%, <?php echo esc_html($bg); ?> 50%, <?php echo esc_html($bg_deep); ?> 100%);
            background: linear-gradient(<?php echo esc_html($bg_mid); ?> 0%, <?php echo esc_html($bg); ?> 50%, <?php echo esc_html($bg_deep); ?> 100%);
        }

        <?php if ($iso_url !== '') : ?>
        #login h1 a, .login h1 a, .login h1 a:focus {
            background-image: url(<?php echo esc_url($iso_url); ?>);
            height: 120px;
            width: 320px;
            background-size: contain;
            background-position: center;
            background-repeat: no-repeat;
            box-shadow: none;
            pointer-events: none;
        }
        <?php else : ?>
        #login h1 a, .login h1 a, .login h1 a:focus {
            background-image: none;
            text-indent: 0;
            width: auto;
            height: auto;
            font-size: 32px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #FFF !important;
            line-height: 1.2;
            padding: 12px 0;
            box-shadow: none;
            pointer-events: none;
        }
        <?php endif; ?>

        .wp-tooltip__toggle {
            color: #FFF !important;
        }

        .wp-tooltip__toggle:hover {
            color: <?php echo esc_html($accent); ?> !important;
        }

        .login form {
            border-radius: 6px;
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            color: #FFF !important;
        }

        .login form label {
            color: #FFF !important;
        }

        .login-action-lostpassword form,
        .login-action-lostpassword form p.submit,
        .login-action-register form p.submit,
        #registerform p.submit {
            text-align: center !important;
        }

        .login.login-action-lostpassword form .button-primary,
        .login.login-action-register form .button-primary {
            float: none !important;
        }

        .login form input[type=text],
        .login form input[type=password],
        .login form input[type=email] {
            border-radius: 6px;
            border: none !important;
        }

        #reg_passmail {
            text-align: center !important;
        }

        .login form input:focus {
            box-shadow: 0 0 0 2px <?php echo esc_html($cta); ?> !important;
            outline: solid 2px #FFF !important;
            outline-offset: 2px !important;
        }

        .login form .button-primary {
            background: <?php echo esc_html($cta); ?> !important;
            border: none !important;
            border-radius: 800px;
            padding: .375rem 2rem !important;
            box-shadow: none !important;
            text-shadow: none !important;
        }

        .login form .button-primary:focus,
        .login form .button-primary:focus-visible {
            box-shadow: none !important;
            outline: none !important;
            outline-offset: 0 !important;
        }

        .login #nav,
        .login #nav a,
        .login #backtoblog,
        .login #backtoblog a,
        .login #language-switcher span,
        .login a {
            color: #FFF !important;
            text-align: center !important;
        }

        .login #language-switcher {
            display: none;
        }
    </style>
    <!-- Brand: <?php echo esc_html($brand_label); ?> -->
    <?php
}
add_action('login_enqueue_scripts', 'mp_site_enqueue_login_skin');

add_filter('login_headerurl', function ($url) {
    $options = mp_site_get_saved_options();
    if (!empty($options['adminSkin']['enabled'])) {
        return mp_site_get_frontend_base_url();
    }
    return $url;
});

add_filter('login_headertext', function ($text) {
    $options = mp_site_get_saved_options();
    if (!empty($options['adminSkin']['enabled'])) {
        $brand = !empty($options['branding']['brandText'])
            ? (string) $options['branding']['brandText']
            : (string) mp_site_get_config()['brand_name'];
        return $brand !== '' ? $brand : $text;
    }
    return $text;
});

/**
 * Adds a generic `vendor` body class in WP Admin for non-admin providers.
 */
add_filter('admin_body_class', function ($classes) {
    $user = wp_get_current_user();
    if ($user instanceof WP_User && $user->ID > 0 && !user_can($user, 'manage_options')) {
        $vendor_id = absint(get_user_meta($user->ID, '_wcpv_active_vendor', true));
        $roles     = (array) $user->roles;
        if ($vendor_id > 0 || in_array('wc_product_vendors_admin_vendor', $roles, true)) {
            $classes .= ' vendor';
        }
    }
    return $classes;
});

/**
 * Lightweight targeted WP Admin skin using site accent, CTA colors, and isotipo.
 */
function mp_site_render_admin_skin() {
    $options = mp_site_get_saved_options();
    if (empty($options['adminSkin']['enabled'])) {
        return;
    }

    $light   = isset($options['theme']['light']) && is_array($options['theme']['light']) ? $options['theme']['light'] : array();
    $cta     = mp_site_skin_color($light['cta'] ?? '', '#eb0063');
    $accent  = mp_site_skin_color($light['accent'] ?? '', '#6ecdff');
    $iso_url = !empty($options['branding']['iso']) ? esc_url_raw((string) $options['branding']['iso']) : '';
    ?>
    <style type="text/css">
        #wp-admin-bar-wp-logo {
            display: none;
        }
        <?php if ($iso_url !== '') : ?>
        .wp-admin #wpadminbar #wp-admin-bar-site-name > .ab-item:before {
            content: "";
            background-image: url(<?php echo esc_url($iso_url); ?>) !important;
            background-size: contain;
            background-repeat: no-repeat;
            background-position: center;
            width: 32px;
            height: 20px;
            display: block;
            top: 0;
        }
        #wpadminbar #wp-admin-bar-site-name > .ab-item img.site-icon {
            display: none;
        }
        <?php endif; ?>
        #adminmenu li a .update-plugins,
        #adminmenu li a .awaiting-mod,
        #adminmenu li a.wp-has-current-submenu .update-plugins,
        #adminmenu li.current a .awaiting-mod,
        #adminmenu .awaiting-mod,
        #adminmenu .menu-counter,
        #adminmenu .update-plugins {
            background-color: <?php echo esc_html($accent); ?>;
            color: #111827;
        }
        #adminmenu .wp-submenu a:hover,
        #adminmenu a:hover,
        #wpadminbar:not(.mobile) .ab-top-menu > li:hover > .ab-item,
        #wpadminbar .quicklinks .menupop ul li a:hover,
        #adminmenu li.menu-top:hover,
        #adminmenu li > a.menu-top:focus,
        #adminmenu li a:focus div.wp-menu-image::before {
            color: <?php echo esc_html($accent); ?>;
        }
        .postbox {
            border-radius: 6px;
            overflow: hidden;
        }
        .postbox-header {
            border-bottom-color: #dfdfdf !important;
            background: #f6f7f7;
        }
        #adminmenu li.current a.menu-top,
        #adminmenu li.wp-has-current-submenu a.wp-has-current-submenu {
            background-color: <?php echo esc_html($cta); ?> !important;
            color: #fff !important;
        }
        .toplevel_page_wcpv-vendor-settings,
        .media-sidebar .compat-item {
            display: none;
        }
        @media screen and (max-width: 782px) {
            <?php if ($iso_url !== '') : ?>
            .wp-admin #wpadminbar #wp-admin-bar-site-name > .ab-item:before {
                width: 34px;
                height: 34px;
            }
            <?php endif; ?>
        }
    </style>
    <?php
}
add_action('admin_head', 'mp_site_render_admin_skin');
