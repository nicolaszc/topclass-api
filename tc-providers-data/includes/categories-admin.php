<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('show_user_profile', 'mp_providers_render_categories_field');
add_action('edit_user_profile', 'mp_providers_render_categories_field');
add_action('personal_options_update', 'mp_providers_save_categories_field');
add_action('edit_user_profile_update', 'mp_providers_save_categories_field');
add_filter('acf/load_field/name=provider_categories', 'mp_providers_populate_acf_categories');

/**
 * Returns slugs that are automatically computed in addition to manual selection.
 *
 * @return array<int, string>
 */
function mp_providers_get_auto_category_slugs() {
    $config = mp_providers_get_config();
    return array(
        $config['service_category_slug'],
        'contenido',
        'sale',
    );
}

/**
 * Fetches admin-managed categories from Site Config, with a safe default fallback.
 *
 * @return array<int, array{slug: string, label: string}>
 */
function mp_providers_get_admin_categories() {
    if (function_exists('mp_site_get_categories')) {
        $cats = mp_site_get_categories();
        if (is_array($cats) && !empty($cats)) {
            return $cats;
        }
    }

    return array(
        array('slug' => 'servicio',  'label' => 'Servicio'),
        array('slug' => 'contenido', 'label' => 'Contenido'),
        array('slug' => 'activa',    'label' => 'Activa'),
        array('slug' => 'pasiva',    'label' => 'Pasiva'),
        array('slug' => 'dotada',    'label' => 'Dotada'),
        array('slug' => 'busto',     'label' => 'Busto +'),
        array('slug' => 'cola',      'label' => 'Cola +'),
        array('slug' => 'sale',      'label' => 'Sale'),
    );
}

/**
 * Returns allowed category slugs as a lookup array.
 *
 * @return array<string, bool>
 */
function mp_providers_get_allowed_category_map() {
    $map = array();
    foreach (mp_providers_get_admin_categories() as $cat) {
        if (!empty($cat['slug'])) {
            $map[sanitize_title((string) $cat['slug'])] = true;
        }
    }
    return $map;
}

/**
 * Populates ACF `provider_categories` choices dynamically if ACF renders that field.
 */
function mp_providers_populate_acf_categories($field) {
    if (!is_array($field)) {
        return $field;
    }

    $choices = array();
    foreach (mp_providers_get_admin_categories() as $cat) {
        $choices[$cat['slug']] = $cat['label'];
    }

    $field['choices'] = $choices;
    return $field;
}

/**
 * Renders the fixed admin-defined categories checklist on provider user profiles.
 * Vendors can select from the available list but cannot add new categories.
 */
function mp_providers_render_categories_field($user) {
    if (!$user instanceof WP_User) {
        return;
    }

    $config = mp_providers_get_config();
    if (!in_array($config['provider_role'], (array) $user->roles, true)) {
        return;
    }

    if (!current_user_can('edit_user', $user->ID)) {
        return;
    }

    $categories = mp_providers_get_admin_categories();
    $auto_slugs = mp_providers_get_auto_category_slugs();
    $saved      = get_user_meta($user->ID, 'provider_categories', true);
    $selected   = is_array($saved) ? array_map('sanitize_title', $saved) : array();

    wp_nonce_field('mp_provider_categories_save_' . $user->ID, 'mp_provider_categories_nonce');
    ?>
    <h2>Categorías del Perfil</h2>
    <table class="form-table" role="presentation">
        <tr>
            <th><label>Categorías asignadas</label></th>
            <td>
                <fieldset>
                    <?php foreach ($categories as $cat) : ?>
                        <?php
                        $slug    = sanitize_title((string) $cat['slug']);
                        $label   = (string) $cat['label'];
                        $is_auto = in_array($slug, $auto_slugs, true);
                        $checked = in_array($slug, $selected, true);
                        ?>
                        <label style="display:inline-flex;align-items:center;gap:6px;margin:0 16px 8px 0;">
                            <input
                                type="checkbox"
                                name="mp_provider_categories[]"
                                value="<?php echo esc_attr($slug); ?>"
                                <?php checked($checked); ?>
                            />
                            <span><?php echo esc_html($label); ?></span>
                            <?php if ($is_auto) : ?>
                                <span style="font-size:11px;color:#646970;">(auto)</span>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                    <p class="description" style="margin-top:6px;">
                        Solo el administrador puede crear o eliminar categorías desde <strong>Config. del Sitio</strong>.
                        Las marcadas con <em>(auto)</em> también se asignan automáticamente cuando el perfil tiene pago online, contenido privado u oferta activa.
                    </p>
                </fieldset>
            </td>
        </tr>
    </table>
    <?php
}

/**
 * Validates and persists selected provider category slugs (strictly against admin list).
 */
function mp_providers_save_categories_field($user_id) {
    $user_id = absint($user_id);
    if ($user_id < 1 || !current_user_can('edit_user', $user_id)) {
        return;
    }

    if (
        !isset($_POST['mp_provider_categories_nonce']) ||
        !wp_verify_nonce(
            sanitize_text_field(wp_unslash($_POST['mp_provider_categories_nonce'])),
            'mp_provider_categories_save_' . $user_id
        )
    ) {
        return;
    }

    $allowed_map = mp_providers_get_allowed_category_map();
    $raw         = isset($_POST['mp_provider_categories']) && is_array($_POST['mp_provider_categories'])
        ? $_POST['mp_provider_categories']
        : array();

    $clean = array();
    foreach ($raw as $item) {
        if (!is_string($item)) {
            continue;
        }
        $slug = sanitize_title(wp_unslash($item));
        if ($slug !== '' && isset($allowed_map[$slug]) && !in_array($slug, $clean, true)) {
            $clean[] = $slug;
        }
    }

    update_user_meta($user_id, 'provider_categories', $clean);
}
