<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Returns supported automatic trigger keys for message templates.
 */
function mp_messaging_get_trigger_keys() {
    $keys = array(
        ''                  => 'Ninguno (uso manual)',
        'payment_reminder'  => 'Pagos: Recordatorio previo',
        'payment_overdue'   => 'Pagos: Cuenta vencida',
        'payment_confirmed' => 'Pagos: Confirmación de pago',
        'payment_deferred'  => 'Pagos: Confirmación de aplazamiento',
        'campaign_invite'    => 'Comunicaciones: Invitación / Onboarding',
        'campaign_optin'     => 'Campañas: Invitación pagada (Sí/No)',
        'campaign_x_post'    => 'Campañas: Post X (Vendor)',
        'campaign_x_generic' => 'Campañas: Post X (Genérico)',
    );

    return apply_filters('mp_messaging_trigger_keys', $keys);
}

/**
 * Returns supported messaging channels.
 */
function mp_messaging_get_channels() {
    return array(
        'email'    => 'Email',
        'whatsapp' => 'WhatsApp',
        'telegram' => 'Telegram',
        'x'        => 'X (Twitter)',
    );
}

/**
 * Returns available template placeholders and short descriptions.
 */
function mp_messaging_get_placeholders() {
    $placeholders = array(
        '{{nombre}}'            => 'Nombre de la vendor',
        '{{monto_total}}'       => 'Monto total a pagar',
        '{{fee_base}}'          => 'Fee mensual base',
        '{{extras}}'            => 'Resumen de cargos adicionales',
        '{{multa}}'             => 'Multa por aplazamiento',
        '{{fecha_vencimiento}}' => 'Fecha de vencimiento',
        '{{link_pago}}'         => 'Link a la pestaña de pago',
        '{{link_activacion}}'   => 'Link de activación / onboarding',
        '{{dias_atraso}}'       => 'Días de atraso',
        '{{sitio}}'             => 'Nombre de la plataforma',
        '{{link_vendor}}'       => 'URL pública del perfil vendor',
        '{{link_sitio}}'        => 'URL principal del sitio',
        '{{link_optin}}'        => 'Link de confirmación campaña pagada (Sí/No)',
        '{{x_handle}}'          => 'Cuenta de X de la vendor (@usuario)',
        '{{instagram}}'         => 'Instagram de la vendor',
        '{{whatsapp_link}}'     => 'Link directo a WhatsApp de la vendor',
        '{{telegram_link}}'     => 'Link directo a Telegram de la vendor',
        '{{comuna}}'            => 'Comuna / sector de la vendor',
        '{{precio}}'            => 'Tarifa base de la vendor',
        '{{hashtags}}'          => 'Hashtags configurados en Promo / Redes',
        '{{usuario}}'           => 'Usuario de acceso (user_login)',
        '{{link_panel}}'        => 'Link directo SSO (72h, 1 uso) al perfil en WP Admin',
        '{{link_pago_directo}}' => 'Link directo SSO (72h, 1 uso) a la pestaña Pago',
        '{{link_landing_acceso}}' => 'Link a /activar-perfil con usuario y slug precargados',
    );

    return apply_filters('mp_messaging_placeholders', $placeholders);
}

/**
 * Registers the message template CPT with custom capability mapping.
 */
function mp_messaging_register_post_type() {
    $labels = array(
        'name'                  => 'Mensajes',
        'singular_name'         => 'Mensaje',
        'menu_name'             => 'Mensajes',
        'name_admin_bar'        => 'Mensaje',
        'add_new'               => 'Añadir nuevo',
        'add_new_item'          => 'Añadir nuevo mensaje',
        'edit_item'             => 'Editar mensaje',
        'new_item'              => 'Nuevo mensaje',
        'view_item'             => 'Ver mensaje',
        'search_items'          => 'Buscar mensajes',
        'not_found'             => 'No se encontraron mensajes.',
        'not_found_in_trash'    => 'No hay mensajes en la papelera.',
        'all_items'             => 'Todos los mensajes',
    );

    $capabilities = array(
        'edit_post'              => MP_MESSAGING_CAP,
        'read_post'              => MP_MESSAGING_CAP,
        'delete_post'            => MP_MESSAGING_CAP,
        'edit_posts'             => MP_MESSAGING_CAP,
        'edit_others_posts'      => MP_MESSAGING_CAP,
        'publish_posts'          => MP_MESSAGING_CAP,
        'read_private_posts'     => MP_MESSAGING_CAP,
        'delete_posts'           => MP_MESSAGING_CAP,
        'delete_private_posts'   => MP_MESSAGING_CAP,
        'delete_published_posts' => MP_MESSAGING_CAP,
        'delete_others_posts'    => MP_MESSAGING_CAP,
        'edit_private_posts'     => MP_MESSAGING_CAP,
        'edit_published_posts'   => MP_MESSAGING_CAP,
        'create_posts'           => MP_MESSAGING_CAP,
    );

    register_post_type('mp_message_template', array(
        'labels'              => $labels,
        'public'              => false,
        'show_ui'             => true,
        'show_in_menu'        => true,
        'menu_position'       => 59,
        'menu_icon'           => 'dashicons-email-alt',
        'supports'            => array('title'),
        'has_archive'         => false,
        'exclude_from_search' => true,
        'publicly_queryable'  => false,
        'show_in_rest'        => false,
        'capability_type'     => 'mp_message_template',
        'map_meta_cap'        => false,
        'capabilities'        => $capabilities,
    ));
}
add_action('init', 'mp_messaging_register_post_type', 10);

/**
 * Registers the hierarchical category taxonomy (Category -> Subcategory).
 */
function mp_messaging_register_taxonomy() {
    $labels = array(
        'name'              => 'Categorías de Mensajes',
        'singular_name'     => 'Categoría',
        'search_items'      => 'Buscar categorías',
        'all_items'         => 'Todas las categorías',
        'parent_item'       => 'Categoría padre',
        'parent_item_colon' => 'Categoría padre:',
        'edit_item'         => 'Editar categoría',
        'update_item'       => 'Actualizar categoría',
        'add_new_item'      => 'Añadir nueva categoría',
        'new_item_name'     => 'Nombre de nueva categoría',
        'menu_name'         => 'Categorías',
    );

    register_taxonomy('mp_msg_category', array('mp_message_template'), array(
        'labels'            => $labels,
        'hierarchical'      => true,
        'public'            => false,
        'show_ui'           => true,
        'show_admin_column' => true,
        'show_in_nav_menus' => false,
        'show_tagcloud'     => false,
        'show_in_rest'      => false,
        'capabilities'      => array(
            'manage_terms' => MP_MESSAGING_CAP,
            'edit_terms'   => MP_MESSAGING_CAP,
            'delete_terms' => MP_MESSAGING_CAP,
            'assign_terms' => MP_MESSAGING_CAP,
        ),
    ));
}
add_action('init', 'mp_messaging_register_taxonomy', 11);

/**
 * Seeds default hierarchical categories and starter billing templates once.
 */
function mp_messaging_seed_defaults() {
    if (get_option('mp_messaging_seeded_v1') === '1') {
        return;
    }

    if (!taxonomy_exists('mp_msg_category') || !post_type_exists('mp_message_template')) {
        return;
    }

    $tree = array(
        'pagos' => array(
            'name'     => 'Pagos',
            'children' => array(
                'pagos-recordatorio' => 'Recordatorio previo',
                'pagos-vencida'      => 'Cuenta vencida',
                'pagos-confirmacion' => 'Confirmación de pago',
                'pagos-aplazamiento' => 'Aplazamiento',
            ),
        ),
        'comunicaciones' => array(
            'name'     => 'Comunicaciones',
            'children' => array(
                'comunicaciones-invitacion' => 'Invitación',
                'comunicaciones-onboarding' => 'Onboarding',
                'comunicaciones-campana'    => 'Campaña',
                'comunicaciones-general'    => 'Aviso general',
            ),
        ),
    );

    $term_ids = array();
    foreach ($tree as $parent_slug => $parent_data) {
        $existing_parent = term_exists($parent_slug, 'mp_msg_category');
        if (!$existing_parent) {
            $inserted = wp_insert_term($parent_data['name'], 'mp_msg_category', array('slug' => $parent_slug));
            $parent_id = is_wp_error($inserted) ? 0 : (int) $inserted['term_id'];
        } else {
            $parent_id = is_array($existing_parent) ? (int) $existing_parent['term_id'] : (int) $existing_parent;
        }
        $term_ids[$parent_slug] = $parent_id;

        if ($parent_id < 1) {
            continue;
        }

        foreach ($parent_data['children'] as $child_slug => $child_name) {
            $existing_child = term_exists($child_slug, 'mp_msg_category');
            if (!$existing_child) {
                $inserted_child = wp_insert_term($child_name, 'mp_msg_category', array(
                    'slug'   => $child_slug,
                    'parent' => $parent_id,
                ));
                $child_id = is_wp_error($inserted_child) ? 0 : (int) $inserted_child['term_id'];
            } else {
                $child_id = is_array($existing_child) ? (int) $existing_child['term_id'] : (int) $existing_child;
            }
            $term_ids[$child_slug] = $child_id;
        }
    }

    $existing_posts = get_posts(array(
        'post_type'      => 'mp_message_template',
        'post_status'    => 'any',
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ));

    if (empty($existing_posts)) {
        $starters = array(
            array(
                'title'       => 'Pagos — Recordatorio previo',
                'trigger_key' => 'payment_reminder',
                'cat_slugs'   => array('pagos', 'pagos-recordatorio'),
                'channels'    => array('email', 'whatsapp'),
                'subject'     => 'Recordatorio de pago en {{sitio}} (vence {{fecha_vencimiento}})',
                'body'        => "Hola {{nombre}},\n\nTe recordamos que tu mensualidad en {{sitio}} vence el {{fecha_vencimiento}}.\n\nResumen del ciclo:\n- Fee base: {{fee_base}}\n- Cargos adicionales: {{extras}}\n- Multa: {{multa}}\n- Total a pagar: {{monto_total}}\n\nPuedes pagar online directamente desde tu perfil:\n{{link_pago}}\n\nSi necesitas un aplazamiento, también puedes solicitarlo desde esa misma pestaña.\n\nUn abrazo,\nEquipo {{sitio}}",
            ),
            array(
                'title'       => 'Pagos — Cuenta vencida',
                'trigger_key' => 'payment_overdue',
                'cat_slugs'   => array('pagos', 'pagos-vencida'),
                'channels'    => array('email', 'whatsapp'),
                'subject'     => 'Tu cuenta en {{sitio}} está vencida ({{dias_atraso}} días)',
                'body'        => "Hola {{nombre}},\n\nTu mensualidad correspondiente al vencimiento del {{fecha_vencimiento}} se encuentra vencida hace {{dias_atraso}} día(s).\n\nTotal pendiente: {{monto_total}}\n\nPara regularizar tu cuenta y mantener tu perfil activo, ingresa a tu pestaña de pago:\n{{link_pago}}\n\nSi ya realizaste una transferencia, respóndenos para confirmarla de inmediato.\n\nEquipo {{sitio}}",
            ),
            array(
                'title'       => 'Pagos — Confirmación de pago',
                'trigger_key' => 'payment_confirmed',
                'cat_slugs'   => array('pagos', 'pagos-confirmacion'),
                'channels'    => array('email', 'whatsapp'),
                'subject'     => 'Pago recibido en {{sitio}} — Gracias {{nombre}}',
                'body'        => "Hola {{nombre}},\n\nConfirmamos la recepción de tu pago por {{monto_total}} en {{sitio}}.\n\nPuedes revisar tu historial de pagos en cualquier momento desde:\n{{link_pago}}\n\nMuchas gracias por tu puntualidad.\nEquipo {{sitio}}",
            ),
        );

        foreach ($starters as $tpl) {
            $post_id = wp_insert_post(array(
                'post_type'   => 'mp_message_template',
                'post_status' => 'publish',
                'post_title'  => $tpl['title'],
            ));
            if (is_wp_error($post_id) || $post_id < 1) {
                continue;
            }

            update_post_meta($post_id, '_mp_msg_subject', $tpl['subject']);
            update_post_meta($post_id, '_mp_msg_body', $tpl['body']);
            update_post_meta($post_id, '_mp_msg_channels', $tpl['channels']);
            update_post_meta($post_id, '_mp_msg_trigger_key', $tpl['trigger_key']);

            $assign_ids = array();
            foreach ($tpl['cat_slugs'] as $slug) {
                if (!empty($term_ids[$slug])) {
                    $assign_ids[] = (int) $term_ids[$slug];
                }
            }
            if (!empty($assign_ids)) {
                wp_set_object_terms($post_id, $assign_ids, 'mp_msg_category', false);
            }
        }
    }

    update_option('mp_messaging_seeded_v1', '1', false);
}
add_action('init', 'mp_messaging_seed_defaults', 20);

/**
 * Registers meta boxes on the message template edit screen.
 */
function mp_messaging_add_meta_boxes() {
    add_meta_box(
        'mp_msg_content_box',
        'Contenido del mensaje',
        'mp_messaging_render_content_metabox',
        'mp_message_template',
        'normal',
        'high'
    );

    add_meta_box(
        'mp_msg_settings_box',
        'Uso y canales',
        'mp_messaging_render_settings_metabox',
        'mp_message_template',
        'side',
        'high'
    );
}
add_action('add_meta_boxes', 'mp_messaging_add_meta_boxes');

/**
 * Renders the main content meta box with subject, body, and clickable placeholders.
 */
function mp_messaging_render_content_metabox($post) {
    wp_nonce_field('mp_messaging_save_template', 'mp_messaging_template_nonce');

    $subject      = (string) get_post_meta($post->ID, '_mp_msg_subject', true);
    $body         = (string) get_post_meta($post->ID, '_mp_msg_body', true);
    $placeholders = mp_messaging_get_placeholders();
    ?>
    <p>
        <label for="mp_msg_subject" style="font-weight:600;display:block;margin-bottom:4px;">Asunto (solo para Email)</label>
        <input type="text" id="mp_msg_subject" name="mp_msg_subject" value="<?php echo esc_attr($subject); ?>" style="width:100%;" placeholder="Ej: Recordatorio de pago — {{fecha_vencimiento}}" />
    </p>
    <p style="margin-top:14px;">
        <label for="mp_msg_body" style="font-weight:600;display:block;margin-bottom:4px;">Cuerpo del mensaje</label>
        <textarea id="mp_msg_body" name="mp_msg_body" rows="12" style="width:100%;font-family:monospace;font-size:13px;" placeholder="Escribe aquí el mensaje..."><?php echo esc_textarea($body); ?></textarea>
    </p>
    <div style="margin-top:10px;padding:10px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px;">
        <strong style="display:block;margin-bottom:6px;font-size:12px;">Variables dinámicas (clic para insertar en el cursor):</strong>
        <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <?php foreach ($placeholders as $token => $label) : ?>
                <button type="button" class="button button-small mp-msg-ph-btn" data-token="<?php echo esc_attr($token); ?>" title="<?php echo esc_attr($label); ?>">
                    <code><?php echo esc_html($token); ?></code>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <script>
    (function(){
        var btns = document.querySelectorAll('.mp-msg-ph-btn');
        var ta = document.getElementById('mp_msg_body');
        if (!ta) return;
        btns.forEach(function(btn){
            btn.addEventListener('click', function(){
                var token = btn.getAttribute('data-token') || '';
                var start = ta.selectionStart || 0;
                var end = ta.selectionEnd || 0;
                ta.value = ta.value.substring(0, start) + token + ta.value.substring(end);
                ta.focus();
                ta.selectionStart = ta.selectionEnd = start + token.length;
            });
        });
    })();
    </script>
    <?php
}

/**
 * Renders the side meta box for channels, automatic trigger key, and internal notes.
 */
function mp_messaging_render_settings_metabox($post) {
    $channels      = get_post_meta($post->ID, '_mp_msg_channels', true);
    $channels      = is_array($channels) ? $channels : array();
    $trigger_key   = (string) get_post_meta($post->ID, '_mp_msg_trigger_key', true);
    $notes         = (string) get_post_meta($post->ID, '_mp_msg_notes', true);
    $all_channels  = mp_messaging_get_channels();
    $trigger_keys  = mp_messaging_get_trigger_keys();
    ?>
    <p style="margin-top:0;">
        <strong style="display:block;margin-bottom:6px;">Canales permitidos</strong>
        <?php foreach ($all_channels as $ch_key => $ch_label) : ?>
            <label style="display:block;margin-bottom:4px;">
                <input type="checkbox" name="mp_msg_channels[]" value="<?php echo esc_attr($ch_key); ?>" <?php checked(in_array($ch_key, $channels, true)); ?> />
                <?php echo esc_html($ch_label); ?>
            </label>
        <?php endforeach; ?>
    </p>
    <p style="margin-top:12px;">
        <label for="mp_msg_trigger_key" style="font-weight:600;display:block;margin-bottom:4px;">Uso automático</label>
        <select id="mp_msg_trigger_key" name="mp_msg_trigger_key" style="width:100%;">
            <?php foreach ($trigger_keys as $t_key => $t_label) : ?>
                <option value="<?php echo esc_attr($t_key); ?>" <?php selected($trigger_key, $t_key); ?>><?php echo esc_html($t_label); ?></option>
            <?php endforeach; ?>
        </select>
        <span class="description" style="display:block;margin-top:4px;">Permite que Pagos o Campañas encuentren esta plantilla automáticamente.</span>
    </p>
    <p style="margin-top:12px;">
        <label for="mp_msg_notes" style="font-weight:600;display:block;margin-bottom:4px;">Notas internas</label>
        <textarea id="mp_msg_notes" name="mp_msg_notes" rows="3" style="width:100%;font-size:12px;" placeholder="Contexto o recomendaciones de uso..."><?php echo esc_textarea($notes); ?></textarea>
    </p>
    <?php
}

/**
 * Saves message template metadata.
 */
function mp_messaging_save_template_meta($post_id) {
    if (!isset($_POST['mp_messaging_template_nonce']) || !wp_verify_nonce((string) $_POST['mp_messaging_template_nonce'], 'mp_messaging_save_template')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!mp_messaging_current_user_can()) {
        return;
    }

    $subject = isset($_POST['mp_msg_subject']) ? sanitize_text_field((string) wp_unslash($_POST['mp_msg_subject'])) : '';
    $body    = isset($_POST['mp_msg_body']) ? sanitize_textarea_field((string) wp_unslash($_POST['mp_msg_body'])) : '';
    $notes   = isset($_POST['mp_msg_notes']) ? sanitize_textarea_field((string) wp_unslash($_POST['mp_msg_notes'])) : '';

    $allowed_channels = array_keys(mp_messaging_get_channels());
    $raw_channels     = isset($_POST['mp_msg_channels']) && is_array($_POST['mp_msg_channels']) ? $_POST['mp_msg_channels'] : array();
    $clean_channels   = array();
    foreach ($raw_channels as $ch) {
        $ch_key = sanitize_key((string) $ch);
        if (in_array($ch_key, $allowed_channels, true)) {
            $clean_channels[] = $ch_key;
        }
    }

    $allowed_triggers = array_keys(mp_messaging_get_trigger_keys());
    $trigger_key      = isset($_POST['mp_msg_trigger_key']) ? sanitize_key((string) wp_unslash($_POST['mp_msg_trigger_key'])) : '';
    if (!in_array($trigger_key, $allowed_triggers, true)) {
        $trigger_key = '';
    }

    update_post_meta($post_id, '_mp_msg_subject', $subject);
    update_post_meta($post_id, '_mp_msg_body', $body);
    update_post_meta($post_id, '_mp_msg_channels', array_values(array_unique($clean_channels)));
    update_post_meta($post_id, '_mp_msg_trigger_key', $trigger_key);
    update_post_meta($post_id, '_mp_msg_notes', $notes);
}
add_action('save_post_mp_message_template', 'mp_messaging_save_template_meta');

/**
 * Adds custom columns to the message templates list screen.
 */
function mp_messaging_admin_columns($columns) {
    $new = array();
    foreach ($columns as $key => $label) {
        $new[$key] = $label;
        if ($key === 'title') {
            $new['mp_channels'] = 'Canales';
            $new['mp_trigger']  = 'Uso automático';
        }
    }
    return $new;
}
add_filter('manage_edit-mp_message_template_columns', 'mp_messaging_admin_columns');

/**
 * Renders custom column values for message templates.
 */
function mp_messaging_render_admin_column($column, $post_id) {
    if ($column === 'mp_channels') {
        $channels = get_post_meta($post_id, '_mp_msg_channels', true);
        if (!is_array($channels) || empty($channels)) {
            echo '<span style="color:#888;">—</span>';
            return;
        }
        $colors = array(
            'email'    => 'background:#dbeafe;color:#1e40af;',
            'whatsapp' => 'background:#dcfce7;color:#166534;',
            'telegram' => 'background:#e0f2fe;color:#075985;',
            'x'        => 'background:#111827;color:#ffffff;',
        );
        $labels = mp_messaging_get_channels();
        foreach ($channels as $ch) {
            $style = isset($colors[$ch]) ? $colors[$ch] : 'background:#f3f4f6;color:#374151;';
            $text  = isset($labels[$ch]) ? $labels[$ch] : ucfirst($ch);
            echo '<span style="display:inline-block;padding:2px 8px;margin:1px 3px 1px 0;border-radius:999px;font-size:11px;font-weight:600;' . esc_attr($style) . '">' . esc_html($text) . '</span>';
        }
    } elseif ($column === 'mp_trigger') {
        $key    = (string) get_post_meta($post_id, '_mp_msg_trigger_key', true);
        $labels = mp_messaging_get_trigger_keys();
        if ($key !== '' && isset($labels[$key])) {
            echo '<span style="font-weight:600;color:#1d4ed8;">' . esc_html($labels[$key]) . '</span>';
        } else {
            echo '<span style="color:#888;">Manual</span>';
        }
    }
}
add_action('manage_mp_message_template_posts_custom_column', 'mp_messaging_render_admin_column', 10, 2);

/**
 * Queries published message templates filtered by category, channel, or trigger key.
 *
 * @param array<string, mixed> $args Filter args.
 * @return WP_Post[]
 */
function mp_messaging_get_templates($args = array()) {
    $defaults = array(
        'category_slug' => '',
        'channel'       => '',
        'trigger_key'   => '',
        'limit'         => 100,
    );
    $args = wp_parse_args($args, $defaults);

    $query_args = array(
        'post_type'      => 'mp_message_template',
        'post_status'    => 'publish',
        'posts_per_page' => max(1, min(200, absint($args['limit']))),
        'orderby'        => 'title',
        'order'          => 'ASC',
    );

    if ($args['category_slug'] !== '') {
        $query_args['tax_query'] = array(
            array(
                'taxonomy' => 'mp_msg_category',
                'field'    => 'slug',
                'terms'    => sanitize_title((string) $args['category_slug']),
            ),
        );
    }

    if ($args['trigger_key'] !== '') {
        $query_args['meta_query'] = array(
            array(
                'key'   => '_mp_msg_trigger_key',
                'value' => sanitize_key((string) $args['trigger_key']),
            ),
        );
    }

    $posts = get_posts($query_args);
    if (!is_array($posts)) {
        return array();
    }

    if ($args['channel'] !== '') {
        $wanted = sanitize_key((string) $args['channel']);
        $posts  = array_values(array_filter($posts, function ($post) use ($wanted) {
            $channels = get_post_meta($post->ID, '_mp_msg_channels', true);
            return is_array($channels) && in_array($wanted, $channels, true);
        }));
    }

    return $posts;
}

/**
 * Returns the first published template assigned to the given automatic trigger key, or 0.
 */
function mp_messaging_get_template_by_trigger($trigger_key) {
    $key = sanitize_key((string) $trigger_key);
    if ($key === '') {
        return 0;
    }

    $posts = mp_messaging_get_templates(array(
        'trigger_key' => $key,
        'limit'       => 1,
    ));

    return !empty($posts) ? (int) $posts[0]->ID : 0;
}
