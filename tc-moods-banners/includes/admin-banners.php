<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'mp_banners_register_admin_page');
add_action('admin_enqueue_scripts', 'mp_banners_enqueue_admin_assets');
add_filter('manage_users_columns', 'mp_moods_add_user_columns');
add_filter('manage_users_custom_column', 'mp_moods_render_user_column', 10, 3);
add_action('admin_head-users.php', 'mp_moods_users_column_styles');

/**
 * Adds Moods and Hero Banner summary columns to WP Admin Users list.
 */
function mp_moods_add_user_columns($columns) {
    $columns['mp_moods_count'] = 'Moods';
    $columns['mp_hero_banner'] = 'Hero Banner';
    return $columns;
}

/**
 * Renders the Moods count and Hero Banner status for each provider row.
 */
function mp_moods_render_user_column($output, $column_name, $user_id) {
    if ($column_name !== 'mp_moods_count' && $column_name !== 'mp_hero_banner') {
        return $output;
    }

    $config = mp_moods_banners_get_config();
    $user   = get_userdata((int) $user_id);

    if (!$user || !in_array($config['provider_role'], (array) $user->roles, true)) {
        return '<span style="color:#8c8f94;">—</span>';
    }

    $moods = mp_moods_get_provider_moods_raw((int) $user_id);

    if ($column_name === 'mp_moods_count') {
        $total = count($moods);
        if ($total === 0) {
            return '<span style="color:#8c8f94;">0</span>';
        }

        $images = 0;
        $videos = 0;
        foreach ($moods as $item) {
            if (($item['type'] ?? 'image') === 'video') {
                $videos++;
            } else {
                $images++;
            }
        }

        $parts = array();
        if ($images > 0) {
            $parts[] = $images . ' img';
        }
        if ($videos > 0) {
            $parts[] = $videos . ' vid';
        }

        $detail = !empty($parts)
            ? ' <span style="color:#646970;font-size:11px;">(' . esc_html(implode(', ', $parts)) . ')</span>'
            : '';

        return '<strong style="color:#007017;">' . esc_html((string) $total) . '</strong>' . $detail;
    }

    // mp_hero_banner
    $banner = mp_banners_get_provider_banner_raw((int) $user_id);
    if ($banner === null || empty($banner['image'])) {
        return '<span style="color:#8c8f94;">No</span>';
    }

    $thumb = '<img src="' . esc_url($banner['image']) . '" alt="" style="width:48px;height:16px;object-fit:cover;border-radius:3px;vertical-align:middle;margin-right:6px;background:#f0f0f1;" />';

    if (empty($moods)) {
        return '<span style="display:inline-flex;align-items:center;" title="Necesita al menos 1 mood activo para salir en el Hero">'
            . $thumb
            . '<span style="color:#996800;font-weight:600;">Sí (sin mood)</span>'
            . '</span>';
    }

    return '<span style="display:inline-flex;align-items:center;">'
        . $thumb
        . '<strong style="color:#007017;">Sí</strong>'
        . '</span>';
}

/**
 * Keeps Moods and Hero Banner columns compact on wp-admin/users.php.
 */
function mp_moods_users_column_styles() {
    echo '<style>
        th.column-mp_moods_count { width: 110px; }
        th.column-mp_hero_banner { width: 130px; }
    </style>';
}

/**
 * Registers the "Banners Home" admin screen (administrators only).
 */
function mp_banners_register_admin_page() {
    add_menu_page(
        'Banners Home',
        'Banners Home',
        'manage_options',
        'mp-home-banners',
        'mp_banners_render_admin_page',
        'dashicons-images-alt2',
        57
    );
}

/**
 * Enqueues the WordPress media uploader on the Banners Home screen.
 */
function mp_banners_enqueue_admin_assets($hook) {
    if ($hook !== 'toplevel_page_mp-home-banners') {
        return;
    }

    wp_enqueue_media();
}

/**
 * Sanitizes a CTA target URL while allowing relative paths and hash anchors.
 */
function mp_banners_sanitize_cta_url($raw) {
    $value = trim((string) $raw);
    if ($value === '') {
        return '';
    }
    if (strpos($value, '#') === 0 || strpos($value, '/') === 0) {
        return sanitize_text_field($value);
    }
    return esc_url_raw($value);
}

/**
 * Handles form submission for Hero banners and global max_slides setting.
 */
function mp_banners_handle_admin_save() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['mp_banners_save'])) {
        return false;
    }

    if (!current_user_can('manage_options')) {
        wp_die('No tienes permisos para modificar los banners del Home.');
    }

    check_admin_referer('mp_banners_save_action', 'mp_banners_nonce');

    $config = mp_moods_banners_get_config();

    $max_slides = isset($_POST['mp_max_slides']) && is_numeric($_POST['mp_max_slides'])
        ? max(1, min(10, (int) $_POST['mp_max_slides']))
        : (int) $config['max_hero_slides'];

    update_option($config['settings_option'], array(
        'max_slides' => $max_slides,
    ), false);

    $raw_rows = isset($_POST['mp_banners']) && is_array($_POST['mp_banners'])
        ? wp_unslash($_POST['mp_banners'])
        : array();

    $clean_rows = array();
    $counter    = 1;

    foreach ($raw_rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $image_id = isset($row['image_id']) ? absint($row['image_id']) : 0;
        $image    = isset($row['image']) ? esc_url_raw(trim((string) $row['image'])) : '';
        $title    = isset($row['title']) ? sanitize_text_field((string) $row['title']) : '';

        if ($image === '' && $image_id === 0 && $title === '') {
            continue;
        }

        $id = !empty($row['id']) ? sanitize_key((string) $row['id']) : '';
        if ($id === '') {
            $id = 'admin-' . $counter;
        }

        $position = isset($row['position']) && is_numeric($row['position'])
            ? max(0, min(10, (int) $row['position']))
            : 0;

        $clean_rows[] = array(
            'id'       => $id,
            'active'   => !empty($row['active']),
            'position' => $position,
            'image_id' => $image_id,
            'image'    => $image,
            'eyebrow'  => isset($row['eyebrow']) ? sanitize_text_field((string) $row['eyebrow']) : '',
            'title'    => $title,
            'subtitle' => isset($row['subtitle']) ? sanitize_text_field((string) $row['subtitle']) : '',
            'cta'      => isset($row['cta']) ? sanitize_text_field((string) $row['cta']) : '',
            'cta_url'  => isset($row['cta_url']) ? mp_banners_sanitize_cta_url($row['cta_url']) : '',
        );

        $counter++;
    }

    update_option($config['admin_banners_option'], $clean_rows, false);
    return true;
}

/**
 * Renders a single admin banner editor row.
 */
function mp_banners_render_row($index, $row, $max_slides) {
    $id       = esc_attr($row['id'] ?? ('admin-' . ($index + 1)));
    $active   = !empty($row['active']);
    $position = isset($row['position']) ? (int) $row['position'] : 0;
    $image_id = isset($row['imageId']) ? absint($row['imageId']) : 0;
    $image    = esc_url($row['image'] ?? '');
    $eyebrow  = esc_attr($row['eyebrow'] ?? '');
    $title    = esc_attr($row['title'] ?? '');
    $subtitle = esc_attr($row['subtitle'] ?? '');
    $cta      = esc_attr($row['cta'] ?? '');
    $cta_url  = esc_attr($row['ctaUrl'] ?? '');
    $pos_max  = max(5, $max_slides);
    ?>
    <div class="mp-banner-card" style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:16px;margin-bottom:16px;">
        <input type="hidden" name="mp_banners[<?php echo esc_attr($index); ?>][id]" value="<?php echo $id; ?>" />
        <input type="hidden" class="mp-banner-image-id" name="mp_banners[<?php echo esc_attr($index); ?>][image_id]" value="<?php echo esc_attr($image_id); ?>" />

        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;padding-bottom:10px;border-bottom:1px solid #f0f0f1;">
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                <label style="font-weight:600;display:inline-flex;align-items:center;gap:6px;">
                    <input type="checkbox" name="mp_banners[<?php echo esc_attr($index); ?>][active]" value="1" <?php checked($active); ?> />
                    Activo (mostrar en el Hero)
                </label>

                <label style="display:inline-flex;align-items:center;gap:6px;">
                    <span>Posición:</span>
                    <select name="mp_banners[<?php echo esc_attr($index); ?>][position]">
                        <option value="0" <?php selected($position, 0); ?>>Auto</option>
                        <?php for ($p = 1; $p <= $pos_max; $p++) : ?>
                            <option value="<?php echo esc_attr($p); ?>" <?php selected($position, $p); ?>><?php echo esc_html($p); ?></option>
                        <?php endfor; ?>
                    </select>
                </label>
            </div>

            <button type="button" class="button button-link-delete mp-remove-banner">Eliminar</button>
        </div>

        <div style="display:grid;grid-template-columns:180px 1fr;gap:16px;align-items:start;">
            <div>
                <div class="mp-banner-preview" style="width:180px;height:100px;background:#f0f0f1;border-radius:4px;overflow:hidden;display:flex;align-items:center;justify-content:center;margin-bottom:8px;">
                    <?php if ($image !== '') : ?>
                        <img src="<?php echo $image; ?>" alt="" style="width:100%;height:100%;object-fit:cover;" />
                    <?php else : ?>
                        <span style="color:#646970;font-size:12px;">Sin imagen</span>
                    <?php endif; ?>
                </div>
                <button type="button" class="button mp-pick-image" style="width:100%;">Elegir imagen</button>
            </div>

            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;">
                <div style="grid-column:span 2;">
                    <label style="display:block;font-weight:600;margin-bottom:4px;">URL Imagen (CDN o biblioteca)</label>
                    <input type="url" class="regular-text mp-banner-image-url" style="width:100%;" name="mp_banners[<?php echo esc_attr($index); ?>][image]" value="<?php echo $image; ?>" placeholder="https://cdn.topclassclub.com/..." />
                </div>

                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Eyebrow (texto superior)</label>
                    <input type="text" style="width:100%;" name="mp_banners[<?php echo esc_attr($index); ?>][eyebrow]" value="<?php echo $eyebrow; ?>" placeholder="Sé una" />
                </div>

                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Título</label>
                    <input type="text" style="width:100%;" name="mp_banners[<?php echo esc_attr($index); ?>][title]" value="<?php echo $title; ?>" placeholder="Modelo TopClassClub" />
                </div>

                <div style="grid-column:span 2;">
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Subtítulo</label>
                    <input type="text" style="width:100%;" name="mp_banners[<?php echo esc_attr($index); ?>][subtitle]" value="<?php echo $subtitle; ?>" placeholder="Elegancia, pasión, diseño y tecnología" />
                </div>

                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Texto CTA</label>
                    <input type="text" style="width:100%;" name="mp_banners[<?php echo esc_attr($index); ?>][cta]" value="<?php echo $cta; ?>" placeholder="Saber Más" />
                </div>

                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">URL CTA</label>
                    <input type="text" style="width:100%;" name="mp_banners[<?php echo esc_attr($index); ?>][cta_url]" value="<?php echo $cta_url; ?>" placeholder="#home-models o /modelo/slug o https://..." />
                </div>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Renders the "Banners Home" admin screen.
 */
function mp_banners_render_admin_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $saved      = mp_banners_handle_admin_save();
    $max_slides = mp_banners_get_max_slides();
    $banners    = mp_banners_get_admin_banners(false);
    $active_cnt = 0;

    foreach ($banners as $b) {
        if (!empty($b['active']) && !empty($b['image'])) {
            $active_cnt++;
        }
    }
    $vendor_slots = max(0, $max_slides - $active_cnt);
    ?>
    <div class="wrap">
        <h1>Banners Home</h1>
        <p class="description">
            Los banners activos del admin ocupan cupos del Hero y reducen automáticamente el número de banners aleatorios de modelos.
            Actualmente: <strong><?php echo esc_html($active_cnt); ?></strong> activos de admin + <strong><?php echo esc_html($vendor_slots); ?></strong> cupos para modelos (máximo total: <?php echo esc_html($max_slides); ?>).
        </p>

        <?php if ($saved) : ?>
            <div class="notice notice-success is-dismissible"><p>Banners guardados correctamente.</p></div>
        <?php endif; ?>

        <form method="post" action="">
            <?php wp_nonce_field('mp_banners_save_action', 'mp_banners_nonce'); ?>
            <input type="hidden" name="mp_banners_save" value="1" />

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <label for="mp_max_slides">Máximo total de banners en el Hero</label>
                    </th>
                    <td>
                        <input id="mp_max_slides" name="mp_max_slides" type="number" min="1" max="10" value="<?php echo esc_attr($max_slides); ?>" class="small-text" />
                        <p class="description">Por defecto 5. Si activas 2 banners de admin, se completan 3 banners al azar desde modelos con estados (moods) creados.</p>
                    </td>
                </tr>
            </table>

            <div id="mp-banners-list" data-next-index="<?php echo esc_attr(count($banners)); ?>" style="margin-top:16px;">
                <?php foreach ($banners as $idx => $row) : ?>
                    <?php mp_banners_render_row($idx, $row, $max_slides); ?>
                <?php endforeach; ?>
            </div>

            <p>
                <button type="button" class="button" id="mp-add-banner">+ Agregar banner</button>
                <button type="submit" class="button button-primary" style="margin-left:8px;">Guardar cambios</button>
            </p>
        </form>
    </div>

    <template id="mp-banner-row-template">
        <?php
        mp_banners_render_row('__INDEX__', array(
            'id'       => '',
            'active'   => true,
            'position' => 0,
            'imageId'  => 0,
            'image'    => '',
            'eyebrow'  => '',
            'title'    => '',
            'subtitle' => '',
            'cta'      => '',
            'ctaUrl'   => '#home-models',
        ), $max_slides);
        ?>
    </template>

    <script>
    (function () {
        const list = document.getElementById('mp-banners-list');
        const addBtn = document.getElementById('mp-add-banner');
        const tpl = document.getElementById('mp-banner-row-template');
        if (!list || !addBtn || !tpl) return;

        function bindRow(card) {
            const removeBtn = card.querySelector('.mp-remove-banner');
            if (removeBtn) {
                removeBtn.addEventListener('click', function () {
                    card.remove();
                });
            }

            const pickBtn = card.querySelector('.mp-pick-image');
            const urlInput = card.querySelector('.mp-banner-image-url');
            const idInput = card.querySelector('.mp-banner-image-id');
            const preview = card.querySelector('.mp-banner-preview');

            function updatePreview(url) {
                if (!preview) return;
                if (url) {
                    preview.innerHTML = '';
                    const img = document.createElement('img');
                    img.src = url;
                    img.alt = '';
                    img.style.width = '100%';
                    img.style.height = '100%';
                    img.style.objectFit = 'cover';
                    preview.appendChild(img);
                } else {
                    preview.innerHTML = '<span style="color:#646970;font-size:12px;">Sin imagen</span>';
                }
            }

            if (urlInput) {
                urlInput.addEventListener('input', function () {
                    if (idInput) idInput.value = '0';
                    updatePreview(urlInput.value.trim());
                });
            }

            if (pickBtn && typeof wp !== 'undefined' && wp.media) {
                pickBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    const frame = wp.media({
                        title: 'Seleccionar imagen de banner',
                        button: { text: 'Usar esta imagen' },
                        library: { type: 'image' },
                        multiple: false
                    });
                    frame.on('select', function () {
                        const attachment = frame.state().get('selection').first().toJSON();
                        if (urlInput) urlInput.value = attachment.url || '';
                        if (idInput) idInput.value = String(attachment.id || 0);
                        updatePreview(attachment.url || '');
                    });
                    frame.open();
                });
            }
        }

        list.querySelectorAll('.mp-banner-card').forEach(bindRow);

        addBtn.addEventListener('click', function () {
            const nextIndex = parseInt(list.getAttribute('data-next-index') || '0', 10);
            const html = tpl.innerHTML.replace(/__INDEX__/g, String(nextIndex));
            const wrap = document.createElement('div');
            wrap.innerHTML = html.trim();
            const card = wrap.firstElementChild;
            if (!card) return;
            list.appendChild(card);
            list.setAttribute('data-next-index', String(nextIndex + 1));
            bindRow(card);
        });
    })();
    </script>
    <?php
}
