<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads additional service rates directly from raw user_meta (`provider_service_rates`).
 * Avoids slow ACF repeater formatting calls.
 *
 * @return array<int, array{key: string, label: string, price: int, sale_price: int|null, active: bool}>
 */
function mp_providers_read_service_rates_raw($user_id) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return array();
    }

    $meta = get_user_meta($user_id);
    if (!is_array($meta) || empty($meta['provider_service_rates'][0])) {
        return array();
    }

    $count = is_numeric($meta['provider_service_rates'][0]) ? (int) $meta['provider_service_rates'][0] : 0;
    if ($count < 1) {
        return array();
    }

    $rates = array();
    for ($i = 0; $i < $count; $i++) {
        $label_raw = isset($meta["provider_service_rates_{$i}_label"][0])
            ? trim((string) $meta["provider_service_rates_{$i}_label"][0])
            : '';
        $price_raw = isset($meta["provider_service_rates_{$i}_price"][0])
            ? $meta["provider_service_rates_{$i}_price"][0]
            : '';
        $sale_raw = isset($meta["provider_service_rates_{$i}_sale_price"][0])
            ? $meta["provider_service_rates_{$i}_sale_price"][0]
            : '';
        $active_key = "provider_service_rates_{$i}_active";
        $active     = isset($meta[$active_key][0]) ? ((string) $meta[$active_key][0] === '1') : true;

        $price = is_numeric($price_raw) ? (int) round((float) $price_raw) : 0;
        if ($label_raw === '' || $price <= 0) {
            continue;
        }

        $key = sanitize_title($label_raw);
        if ($key === '') {
            continue;
        }

        $sale_price = mp_providers_normalize_sale_price($sale_raw, $price);

        $rates[] = array(
            'key'        => $key,
            'label'      => $label_raw,
            'price'      => $price,
            'sale_price' => $sale_price,
            'active'     => $active,
        );
    }

    return $rates;
}

/**
 * Builds the public list of active service payment options for a provider profile.
 * Always starts with the default '1 hora' option derived from the base profile price
 * (unless explicitly overridden by a '1-hora' row in the repeater).
 *
 * @return array<int, array{id: string, label: string, price: int, salePrice: int|null, productId: int|null, variationId: int|null}>
 */
function mp_providers_build_service_options($user_id, $base_price, $online_payment, $base_sale_price = null) {
    $base_price = (int) $base_price;
    if (!$online_payment || $base_price <= 0) {
        return array();
    }

    $merged = array(
        '1-hora' => array(
            'key'        => '1-hora',
            'label'      => '1 hora',
            'price'      => $base_price,
            'sale_price' => mp_providers_normalize_sale_price($base_sale_price, $base_price),
            'active'     => true,
        ),
    );

    $extra_rates = mp_providers_read_service_rates_raw($user_id);
    foreach ($extra_rates as $row) {
        if ($row['key'] === '1-hora') {
            $merged['1-hora'] = $row;
            continue;
        }
        $merged[$row['key']] = $row;
    }

    $map          = get_user_meta(absint($user_id), '_mp_service_options_map', true);
    $product_id   = (is_array($map) && !empty($map['product_id'])) ? (int) $map['product_id'] : null;
    $var_map      = (is_array($map) && !empty($map['variations']) && is_array($map['variations'])) ? $map['variations'] : array();

    $options = array();
    foreach ($merged as $item) {
        if (empty($item['active']) || (int) $item['price'] <= 0) {
            continue;
        }

        $variation_id = isset($var_map[$item['key']]) ? (int) $var_map[$item['key']] : null;
        $options[]    = array(
            'id'          => (string) $item['key'],
            'label'       => (string) $item['label'],
            'price'       => (int) $item['price'],
            'salePrice'   => isset($item['sale_price']) ? $item['sale_price'] : null,
            'productId'   => $product_id,
            'variationId' => $variation_id ?: null,
        );
    }

    return $options;
}

/**
 * Returns true if the provider has an active sale price on the base rate
 * or on any active additional service variation (when online payment is enabled).
 */
function mp_providers_has_any_offer($user_id, $base_price, $base_sale_price, $online_payment) {
    if ($base_sale_price !== null && (int) $base_sale_price > 0 && (int) $base_sale_price < (int) $base_price) {
        return true;
    }

    if (!$online_payment) {
        return false;
    }

    foreach (mp_providers_read_service_rates_raw($user_id) as $row) {
        if (!empty($row['active']) && !empty($row['sale_price']) && (int) $row['sale_price'] < (int) $row['price']) {
            return true;
        }
    }

    return false;
}

/**
 * Finds an existing managed WooCommerce service product for a provider.
 */
function mp_providers_find_managed_service_product($user_id) {
    $product_id = absint(get_user_meta($user_id, '_mp_service_product_id', true));
    if ($product_id > 0 && get_post_type($product_id) === 'product' && get_post_meta($product_id, '_mp_managed_service_product', true) === '1') {
        $status = get_post_status($product_id);
        if ($status && $status !== 'trash') {
            return $product_id;
        }
    }

    return 0;
}

/**
 * Automatically creates/updates the hidden WooCommerce Variable Product backing
 * a provider's profile-managed service rates whenever the ACF user profile is saved.
 */
function mp_providers_sync_managed_service_product($post_id) {
    static $running = false;
    if ($running) {
        return;
    }

    if (!is_string($post_id) || strpos($post_id, 'user_') !== 0) {
        return;
    }

    if (!class_exists('WC_Product_Variable') || !class_exists('WC_Product_Variation') || !class_exists('WC_Product_Attribute')) {
        return;
    }

    $user_id = absint(substr($post_id, 5));
    if ($user_id < 1) {
        return;
    }

    $config = mp_providers_get_config();
    $user   = get_user_by('id', $user_id);
    if (!$user || !in_array($config['provider_role'], (array) $user->roles, true)) {
        return;
    }

    $running = true;

    try {
        $online_payment  = (bool) mp_providers_get_field('online_payment', $user_id);
        $base_price_raw  = mp_providers_get_field('price', $user_id);
        $base_price      = is_numeric($base_price_raw) ? (int) round((float) $base_price_raw) : 0;
        $base_sale_price = mp_providers_normalize_sale_price(mp_providers_get_field('sale_price', $user_id), $base_price);
        $product_id      = mp_providers_find_managed_service_product($user_id);

        if (!$online_payment || $base_price <= 0) {
            if ($product_id > 0 && get_post_status($product_id) !== 'draft') {
                wp_update_post(array(
                    'ID'          => $product_id,
                    'post_status' => 'draft',
                ));
            }
            return;
        }

        // Collect all rates (active and inactive) so variations can be toggled cleanly.
        $all_rates = array(
            '1-hora' => array(
                'key'        => '1-hora',
                'label'      => '1 hora',
                'price'      => $base_price,
                'sale_price' => $base_sale_price,
                'active'     => true,
            ),
        );
        foreach (mp_providers_read_service_rates_raw($user_id) as $row) {
            $all_rates[$row['key']] = $row;
        }

        $display_name = trim($user->first_name . ' ' . $user->last_name);
        if ($display_name === '') {
            $display_name = (string) $user->display_name;
        }

        if ($product_id > 0) {
            $product = wc_get_product($product_id);
            if (!$product instanceof WC_Product_Variable) {
                $product = new WC_Product_Variable($product_id);
            }
        } else {
            $product = new WC_Product_Variable();
        }

        $avatar_raw = mp_providers_get_field('image', $user_id, false);
        $avatar_id  = (is_numeric(is_string($avatar_raw) ? trim($avatar_raw) : $avatar_raw))
            ? absint(trim((string) $avatar_raw))
            : 0;

        $product->set_name('Servicio – ' . $display_name);
        $product->set_status('publish');
        $product->set_catalog_visibility('hidden');
        $product->set_virtual(true);
        $product->set_sold_individually(true);
        if ($avatar_id > 0) {
            $product->set_image_id($avatar_id);
        }

        $option_labels = array_values(array_map(function ($row) {
            return $row['label'];
        }, $all_rates));

        $attribute = new WC_Product_Attribute();
        $attribute->set_id(0);
        $attribute->set_name('duracion');
        $attribute->set_options($option_labels);
        $attribute->set_position(0);
        $attribute->set_visible(true);
        $attribute->set_variation(true);

        $product->set_attributes(array($attribute));
        $product_id = (int) $product->save();

        if ($product_id < 1) {
            return;
        }

        wp_update_post(array(
            'ID'          => $product_id,
            'post_author' => $user_id,
        ));

        update_post_meta($product_id, '_mp_managed_service_product', '1');
        update_post_meta($product_id, '_mp_provider_id', $user_id);
        update_user_meta($user_id, '_mp_service_product_id', $product_id);

        // Assign service category
        $cat_slug = $config['service_category_slug'];
        if ($cat_slug !== '' && taxonomy_exists('product_cat')) {
            $cat_term = get_term_by('slug', $cat_slug, 'product_cat');
            if (!$cat_term || is_wp_error($cat_term)) {
                $inserted_cat = wp_insert_term(ucfirst($cat_slug), 'product_cat', array('slug' => $cat_slug));
                if (!is_wp_error($inserted_cat)) {
                    $cat_term_id = (int) $inserted_cat['term_id'];
                } else {
                    $cat_term_id = 0;
                }
            } else {
                $cat_term_id = (int) $cat_term->term_id;
            }
            if ($cat_term_id > 0) {
                wp_set_object_terms($product_id, array($cat_term_id), 'product_cat', false);
            }
        }

        // Assign provider vendor taxonomy term
        $vendor_tax = $config['provider_taxonomy'];
        if (taxonomy_exists($vendor_tax)) {
            $vendor_term_id = absint(get_user_meta($user_id, '_wcpv_active_vendor', true));
            if ($vendor_term_id < 1) {
                $slug = sanitize_title(!empty($user->user_nicename) ? $user->user_nicename : $user->user_login);
                $term = get_term_by('slug', $slug, $vendor_tax);
                if ($term && !is_wp_error($term)) {
                    $vendor_term_id = (int) $term->term_id;
                }
            }
            if ($vendor_term_id > 0) {
                wp_set_object_terms($product_id, array($vendor_term_id), $vendor_tax, false);
                update_post_meta($product_id, '_wcpv_vendor', $vendor_term_id);
            }
        }

        // Map existing variations by _mp_rate_key
        $existing_variations = array();
        $children            = get_posts(array(
            'post_type'      => 'product_variation',
            'post_parent'    => $product_id,
            'post_status'    => array('publish', 'private', 'draft'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ));
        foreach ($children as $child_id) {
            $rate_key = (string) get_post_meta($child_id, '_mp_rate_key', true);
            if ($rate_key !== '') {
                $existing_variations[$rate_key] = (int) $child_id;
            }
        }

        $variation_map = array();
        $menu_order    = 0;
        foreach ($all_rates as $rate_key => $rate) {
            $variation_id = isset($existing_variations[$rate_key]) ? $existing_variations[$rate_key] : 0;
            $variation    = $variation_id > 0 ? new WC_Product_Variation($variation_id) : new WC_Product_Variation();

            $variation->set_parent_id($product_id);
            $variation->set_attributes(array('duracion' => $rate['label']));
            $variation->set_regular_price((string) $rate['price']);
            if (!empty($rate['sale_price']) && (int) $rate['sale_price'] < (int) $rate['price']) {
                $variation->set_sale_price((string) $rate['sale_price']);
                $variation->set_price((string) $rate['sale_price']);
            } else {
                $variation->set_sale_price('');
                $variation->set_price((string) $rate['price']);
            }
            $variation->set_virtual(true);
            if ($avatar_id > 0) {
                $variation->set_image_id($avatar_id);
            }
            $variation->set_status($rate['active'] ? 'publish' : 'private');
            $variation->set_menu_order($menu_order);

            $saved_var_id = (int) $variation->save();
            if ($saved_var_id > 0) {
                update_post_meta($saved_var_id, '_mp_rate_key', $rate_key);
                update_post_meta($saved_var_id, '_mp_rate_label', $rate['label']);
                $variation_map[$rate_key] = $saved_var_id;
            }

            unset($existing_variations[$rate_key]);
            $menu_order++;
        }

        // Move removed variations to trash (preserves order history)
        foreach ($existing_variations as $obsolete_var_id) {
            wp_trash_post((int) $obsolete_var_id);
        }

        WC_Product_Variable::sync($product_id);

        update_user_meta($user_id, '_mp_service_options_map', array(
            'product_id' => $product_id,
            'variations' => $variation_map,
        ));
    } finally {
        $running = false;
    }
}
add_action('acf/save_post', 'mp_providers_sync_managed_service_product', 20);

/**
 * Returns true when an administrator is viewing the dedicated Managed Services tab.
 */
function mp_providers_is_managed_services_view() {
    return current_user_can('manage_options')
        && (!empty($_GET['mp_managed_services']) || !empty($_GET['show_managed_services']));
}

/**
 * Counts profile-managed service products across publish/draft/private/pending statuses.
 */
function mp_providers_count_managed_service_products() {
    global $wpdb;
    if (!$wpdb) {
        return 0;
    }

    $sql = "
        SELECT COUNT(DISTINCT p.ID)
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
        WHERE p.post_type = 'product'
          AND p.post_status IN ('publish', 'draft', 'private', 'pending')
          AND pm.meta_key = '_mp_managed_service_product'
          AND pm.meta_value = '1'
    ";

    return (int) $wpdb->get_var($sql);
}

/**
 * Counts content-only products (excluding profile-managed service products).
 */
function mp_providers_count_content_products() {
    global $wpdb;
    if (!$wpdb) {
        return 0;
    }

    $sql = "
        SELECT COUNT(DISTINCT p.ID)
        FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} pm
            ON pm.post_id = p.ID
           AND pm.meta_key = '_mp_managed_service_product'
        WHERE p.post_type = 'product'
          AND p.post_status IN ('publish', 'draft', 'private', 'pending')
          AND pm.meta_id IS NULL
    ";

    return (int) $wpdb->get_var($sql);
}

/**
 * Counts all published products combined (content + active managed services).
 */
function mp_providers_count_all_published_products() {
    global $wpdb;
    if (!$wpdb) {
        return 0;
    }

    $sql = "
        SELECT COUNT(DISTINCT p.ID)
        FROM {$wpdb->posts} p
        WHERE p.post_type = 'product'
          AND p.post_status = 'publish'
    ";

    return (int) $wpdb->get_var($sql);
}

/**
 * Separates profile-managed service products from the standard WP Admin Products list:
 * - Default view (admin & providers): hides managed service products.
 * - Admin Managed Services view (?mp_managed_services=1): shows ONLY managed service products.
 */
function mp_providers_hide_managed_service_products($query) {
    if (!is_admin() || !$query->is_main_query()) {
        return;
    }

    global $pagenow;
    if ($pagenow !== 'edit.php' || $query->get('post_type') !== 'product') {
        return;
    }

    $meta_query = $query->get('meta_query');
    if (!is_array($meta_query)) {
        $meta_query = array();
    }

    if (mp_providers_is_managed_services_view()) {
        $meta_query[] = array(
            'key'     => '_mp_managed_service_product',
            'value'   => '1',
            'compare' => '=',
        );
        $query->set('meta_query', $meta_query);

        if (empty($_GET['post_status'])) {
            $query->set('post_status', array('publish', 'draft', 'private'));
        }
        return;
    }

    $meta_query[] = array(
        'key'     => '_mp_managed_service_product',
        'compare' => 'NOT EXISTS',
    );

    $query->set('meta_query', $meta_query);
}
add_action('pre_get_posts', 'mp_providers_hide_managed_service_products');

/**
 * Updates WP Admin Products view tabs:
 * - Renames default "All" to "Contenido" with content-only count.
 * - Keeps "Published" count showing combined content + active managed services.
 * - Adds 1-click "Servicios gestionados (N)" view tab visible ONLY to administrators.
 */
function mp_providers_add_managed_services_admin_view($views) {
    if (!is_array($views)) {
        return $views;
    }

    $content_count   = mp_providers_count_content_products();
    $published_count = mp_providers_count_all_published_products();

    if (isset($views['all'])) {
        $all_url   = admin_url('edit.php?post_type=product');
        $is_active = !mp_providers_is_managed_services_view() && empty($_GET['post_status']);
        $all_class = $is_active ? ' class="current" aria-current="page"' : '';
        $views['all'] = sprintf(
            '<a href="%s"%s>Contenido <span class="count">(%d)</span></a>',
            esc_url($all_url),
            $all_class,
            $content_count
        );
    }

    if (isset($views['publish'])) {
        $pub_url   = admin_url('edit.php?post_status=publish&post_type=product');
        $is_pub    = isset($_GET['post_status']) && $_GET['post_status'] === 'publish' && !mp_providers_is_managed_services_view();
        $pub_class = $is_pub ? ' class="current" aria-current="page"' : '';
        $views['publish'] = sprintf(
            '<a href="%s"%s>Publicados <span class="count">(%d)</span></a>',
            esc_url($pub_url),
            $pub_class,
            $published_count
        );
    }

    if (!current_user_can('manage_options')) {
        return $views;
    }

    $is_active = mp_providers_is_managed_services_view();
    if ($is_active) {
        foreach ($views as $k => $html) {
            $views[$k] = str_replace(array(' class="current"', 'class="current" ', 'aria-current="page"'), '', (string) $html);
        }
    }

    $count = mp_providers_count_managed_service_products();
    $url   = admin_url('edit.php?post_type=product&mp_managed_services=1');
    $class = $is_active ? ' class="current" aria-current="page"' : '';

    $views['mp_managed_services'] = sprintf(
        '<a href="%s"%s>Servicios gestionados <span class="count">(%d)</span></a>',
        esc_url($url),
        $class,
        $count
    );

    return $views;
}
add_filter('views_edit-product', 'mp_providers_add_managed_services_admin_view');
