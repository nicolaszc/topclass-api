<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds the "Medios y Redes" metabox to tc-messaging's mp_message_template CPT.
 */
function mp_campaigns_add_template_metabox() {
    if (!post_type_exists('mp_message_template')) {
        return;
    }
    add_meta_box(
        'mp_campaigns_template_box',
        'Medios y Redes (Campañas / X / Telegram / WA)',
        'mp_campaigns_render_template_metabox',
        'mp_message_template',
        'normal',
        'default'
    );
}
add_action('add_meta_boxes', 'mp_campaigns_add_template_metabox', 20);

/**
 * Renders the media & campaign options metabox on message templates.
 */
function mp_campaigns_render_template_metabox($post) {
    wp_nonce_field('mp_campaigns_save_tpl_meta', 'mp_campaigns_tpl_nonce');

    $post_kind     = (string) get_post_meta($post->ID, '_mp_msg_post_kind', true) ?: 'vendor';
    $campaign_id   = absint(get_post_meta($post->ID, '_mp_msg_campaign_id', true));
    $is_reusable   = get_post_meta($post->ID, '_mp_msg_is_reusable', true);
    $is_reusable   = ($is_reusable === '' || $is_reusable === '1');
    $media_mode    = (string) get_post_meta($post->ID, '_mp_msg_media_mode', true) ?: 'none';
    $custom_ids    = get_post_meta($post->ID, '_mp_msg_custom_media_ids', true);
    $custom_ids    = is_array($custom_ids) ? array_map('absint', $custom_ids) : array();
    $add_vlink     = get_post_meta($post->ID, '_mp_msg_append_vendor_link', true) === '1';
    $add_slink     = get_post_meta($post->ID, '_mp_msg_append_site_link', true) === '1';
    $add_hashtags  = get_post_meta($post->ID, '_mp_msg_append_hashtags', true) === '1';

    $campaigns   = mp_campaigns_db_get_all();
    $media_modes = mp_campaigns_get_media_modes();
    ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;">
        <div>
            <label style="font-weight:600;display:block;margin-bottom:4px;">Tipo de publicación</label>
            <select name="mp_tpl_post_kind" style="width:100%;">
                <option value="vendor" <?php selected($post_kind, 'vendor'); ?>>Post de Vendor (usa datos/medios del perfil)</option>
                <option value="generic" <?php selected($post_kind, 'generic'); ?>>Post Genérico del Sitio (ventajas, marca, etc.)</option>
            </select>
        </div>

        <div>
            <label style="font-weight:600;display:block;margin-bottom:4px;">Campaña asociada (opcional)</label>
            <select name="mp_tpl_campaign_id" style="width:100%;">
                <option value="0">— Sin campaña fija (suelto / global) —</option>
                <?php foreach ($campaigns as $c) : ?>
                    <option value="<?php echo (int) $c->id; ?>" <?php selected($campaign_id, (int) $c->id); ?>>
                        <?php echo esc_html($c->name . ' (' . $c->code . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label style="font-weight:600;display:block;margin-bottom:4px;">Modo de medios</label>
            <select name="mp_tpl_media_mode" id="mp_tpl_media_mode" style="width:100%;">
                <?php foreach ($media_modes as $m_key => $m_label) : ?>
                    <option value="<?php echo esc_attr($m_key); ?>" <?php selected($media_mode, $m_key); ?>><?php echo esc_html($m_label); ?></option>
                <?php endforeach; ?>
            </select>
            <small style="color:#666;display:block;margin-top:4px;">X permite máx. 4 imágenes o 1 video (no ambos en el mismo post).</small>
        </div>
    </div>

    <div style="margin-top:14px;display:flex;flex-wrap:wrap;gap:16px;">
        <label><input type="checkbox" name="mp_tpl_is_reusable" value="1" <?php checked($is_reusable); ?> /> Guardar como plantilla reutilizable</label>
        <label><input type="checkbox" name="mp_tpl_append_vendor_link" value="1" <?php checked($add_vlink); ?> /> Agregar link de la vendor al final</label>
        <label><input type="checkbox" name="mp_tpl_append_site_link" value="1" <?php checked($add_slink); ?> /> Agregar link del sitio al final</label>
        <label><input type="checkbox" name="mp_tpl_append_hashtags" value="1" <?php checked($add_hashtags); ?> /> Agregar hashtags del perfil al final</label>
    </div>

    <div id="mp-tpl-custom-media-wrap" style="margin-top:14px;padding:12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;<?php echo $media_mode === 'custom_media' ? '' : 'display:none;'; ?>">
        <strong style="display:block;margin-bottom:6px;font-size:13px;">Medios propios (para modo "Medios propios")</strong>
        <input type="hidden" id="mp_tpl_custom_media_ids" name="mp_tpl_custom_media_ids" value="<?php echo esc_attr(implode(',', $custom_ids)); ?>" />
        <div id="mp-tpl-custom-preview" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
            <?php foreach ($custom_ids as $aid) :
                $thumb = wp_get_attachment_image_url($aid, 'thumbnail');
                if ($thumb) : ?>
                    <img src="<?php echo esc_url($thumb); ?>" style="width:64px;height:64px;object-fit:cover;border-radius:4px;border:1px solid #ccc;" />
                <?php endif;
            endforeach; ?>
        </div>
        <button type="button" class="button" id="mp-tpl-pick-media">Seleccionar imágenes o video</button>
        <button type="button" class="button" id="mp-tpl-clear-media">Limpiar</button>
    </div>

    <script>
    (function(){
        var sel = document.getElementById('mp_tpl_media_mode');
        var wrap = document.getElementById('mp-tpl-custom-media-wrap');
        if (sel && wrap) {
            sel.addEventListener('change', function(){
                wrap.style.display = (sel.value === 'custom_media') ? '' : 'none';
            });
        }
        var pickBtn = document.getElementById('mp-tpl-pick-media');
        var clearBtn = document.getElementById('mp-tpl-clear-media');
        var input = document.getElementById('mp_tpl_custom_media_ids');
        var preview = document.getElementById('mp-tpl-custom-preview');
        if (pickBtn && typeof wp !== 'undefined' && wp.media) {
            pickBtn.addEventListener('click', function(){
                var frame = wp.media({
                    title: 'Seleccionar medios para la plantilla',
                    button: { text: 'Usar seleccionados' },
                    multiple: true
                });
                frame.on('select', function(){
                    var selection = frame.state().get('selection').toJSON();
                    var ids = [];
                    preview.innerHTML = '';
                    selection.slice(0, 4).forEach(function(att){
                        ids.push(att.id);
                        if (att.type === 'image') {
                            var img = document.createElement('img');
                            img.src = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
                            img.style.cssText = 'width:64px;height:64px;object-fit:cover;border-radius:4px;border:1px solid #ccc;';
                            preview.appendChild(img);
                        } else {
                            var badge = document.createElement('span');
                            badge.textContent = 'VIDEO: ' + (att.filename || att.id);
                            badge.style.cssText = 'padding:6px 10px;background:#e0e7ff;border-radius:4px;font-size:12px;';
                            preview.appendChild(badge);
                        }
                    });
                    input.value = ids.join(',');
                });
                frame.open();
            });
        }
        if (clearBtn && input && preview) {
            clearBtn.addEventListener('click', function(){
                input.value = '';
                preview.innerHTML = '';
            });
        }
    })();
    </script>
    <?php
}

/**
 * Enqueues WP media library on the message template editor.
 */
function mp_campaigns_enqueue_tpl_media($hook) {
    if (!in_array($hook, array('post.php', 'post-new.php'), true)) {
        return;
    }
    $screen = get_current_screen();
    if ($screen && $screen->post_type === 'mp_message_template') {
        wp_enqueue_media();
    }
}
add_action('admin_enqueue_scripts', 'mp_campaigns_enqueue_tpl_media');

/**
 * Saves campaign/media template metadata.
 */
function mp_campaigns_save_template_meta($post_id) {
    if (!isset($_POST['mp_campaigns_tpl_nonce']) || !wp_verify_nonce((string) $_POST['mp_campaigns_tpl_nonce'], 'mp_campaigns_save_tpl_meta')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('mp_manage_messaging') && !mp_campaigns_current_user_can()) {
        return;
    }

    $post_kind = isset($_POST['mp_tpl_post_kind']) && $_POST['mp_tpl_post_kind'] === 'generic' ? 'generic' : 'vendor';
    $camp_id   = isset($_POST['mp_tpl_campaign_id']) ? absint($_POST['mp_tpl_campaign_id']) : 0;
    $reusable  = !empty($_POST['mp_tpl_is_reusable']) ? '1' : '0';

    $allowed_modes = array_keys(mp_campaigns_get_media_modes());
    $media_mode    = isset($_POST['mp_tpl_media_mode']) ? sanitize_key((string) $_POST['mp_tpl_media_mode']) : 'none';
    if (!in_array($media_mode, $allowed_modes, true)) {
        $media_mode = 'none';
    }

    $raw_ids    = isset($_POST['mp_tpl_custom_media_ids']) ? explode(',', (string) wp_unslash($_POST['mp_tpl_custom_media_ids'])) : array();
    $custom_ids = array();
    foreach ($raw_ids as $rid) {
        $id = absint(trim($rid));
        if ($id > 0) {
            $custom_ids[] = $id;
        }
    }

    update_post_meta($post_id, '_mp_msg_post_kind', $post_kind);
    update_post_meta($post_id, '_mp_msg_campaign_id', $camp_id);
    update_post_meta($post_id, '_mp_msg_is_reusable', $reusable);
    update_post_meta($post_id, '_mp_msg_media_mode', $media_mode);
    update_post_meta($post_id, '_mp_msg_custom_media_ids', array_slice(array_values(array_unique($custom_ids)), 0, 4));
    update_post_meta($post_id, '_mp_msg_append_vendor_link', !empty($_POST['mp_tpl_append_vendor_link']) ? '1' : '0');
    update_post_meta($post_id, '_mp_msg_append_site_link', !empty($_POST['mp_tpl_append_site_link']) ? '1' : '0');
    update_post_meta($post_id, '_mp_msg_append_hashtags', !empty($_POST['mp_tpl_append_hashtags']) ? '1' : '0');
}
add_action('save_post_mp_message_template', 'mp_campaigns_save_template_meta', 15);

/**
 * Resolves an attachment to a local filesystem path (downloading to temp if offloaded to S3/CloudFront).
 *
 * @return array{path: string, url: string, is_temp: bool, is_video: bool}|null
 */
function mp_campaigns_resolve_attachment_file($attachment_id) {
    $attachment_id = absint($attachment_id);
    if ($attachment_id < 1) {
        return null;
    }

    $url = wp_get_attachment_url($attachment_id);
    if (!$url) {
        return null;
    }

    $mime     = (string) get_post_mime_type($attachment_id);
    $is_video = (strpos($mime, 'video/') === 0);
    $local    = get_attached_file($attachment_id);

    if ($local && file_exists($local) && is_readable($local)) {
        return array(
            'path'     => $local,
            'url'      => $url,
            'is_temp'  => false,
            'is_video' => $is_video,
        );
    }

    $res = wp_remote_get($url, array('timeout' => 30));
    if (is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200) {
        return null;
    }

    $ext = pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION);
    $ext = $ext !== '' ? preg_replace('/[^a-zA-Z0-9]/', '', $ext) : ($is_video ? 'mp4' : 'jpg');
    $tmp = trailingslashit(sys_get_temp_dir()) . 'mp-camp-' . $attachment_id . '-' . wp_rand(1000, 9999) . '.' . $ext;
    if (@file_put_contents($tmp, (string) wp_remote_retrieve_body($res)) === false) {
        return null;
    }

    return array(
        'path'     => $tmp,
        'url'      => $url,
        'is_temp'  => true,
        'is_video' => $is_video,
    );
}

/**
 * Builds the complete text + media payload for a campaign post/message.
 *
 * @return array{text: string, subject: string, images: array[], video: array|null, post_kind: string}
 */
function mp_campaigns_prepare_post_payload($template_id, $vendor_id = 0, $campaign = null, $cv_row = null) {
    $template_id = absint($template_id);
    $vendor_id   = absint($vendor_id);
    $vars        = mp_campaigns_build_vendor_vars($vendor_id, $campaign, $cv_row);

    $raw_subject = (string) get_post_meta($template_id, '_mp_msg_subject', true);
    $raw_body    = (string) get_post_meta($template_id, '_mp_msg_body', true);
    $post_kind   = (string) get_post_meta($template_id, '_mp_msg_post_kind', true) ?: 'vendor';
    $media_mode  = (string) get_post_meta($template_id, '_mp_msg_media_mode', true) ?: 'none';

    if (function_exists('mp_messaging_interpolate')) {
        $subject = mp_messaging_interpolate($raw_subject, $vars);
        $text    = mp_messaging_interpolate($raw_body, $vars);
    } else {
        $subject = $raw_subject;
        $text    = $raw_body;
    }

    $text = trim($text);
    if (get_post_meta($template_id, '_mp_msg_append_vendor_link', true) === '1' && $vendor_id > 0 && $vars['link_vendor'] !== '') {
        if (strpos($text, $vars['link_vendor']) === false) {
            $text = trim($text . "\n" . $vars['link_vendor']);
        }
    }
    if (get_post_meta($template_id, '_mp_msg_append_site_link', true) === '1' && $vars['link_sitio'] !== '') {
        if (strpos($text, $vars['link_sitio']) === false) {
            $text = trim($text . "\n" . $vars['link_sitio']);
        }
    }
    if (get_post_meta($template_id, '_mp_msg_append_hashtags', true) === '1' && $vars['hashtags'] !== '') {
        if (strpos($text, $vars['hashtags']) === false) {
            $text = trim($text . "\n" . $vars['hashtags']);
        }
    }

    $images = array();
    $video  = null;
    $promo  = $vendor_id > 0 ? mp_campaigns_get_vendor_promo($vendor_id) : array('gallery_ids' => array(), 'video_id' => 0);

    $resolve_main = function () use ($vendor_id, $promo) {
        $main_id = mp_campaigns_get_vendor_main_image_id($vendor_id);
        if ($main_id < 1 && !empty($promo['gallery_ids'])) {
            $main_id = (int) $promo['gallery_ids'][0];
        }
        return $main_id > 0 ? mp_campaigns_resolve_attachment_file($main_id) : null;
    };

    switch ($media_mode) {
        case 'main_photo':
            $item = $resolve_main();
            if ($item && !$item['is_video']) {
                $images[] = $item;
            }
            break;

        case 'gallery':
            $ids = $promo['gallery_ids'];
            if (empty($ids)) {
                $m = $resolve_main();
                if ($m && !$m['is_video']) {
                    $images[] = $m;
                }
            } else {
                foreach (array_slice($ids, 0, 4) as $aid) {
                    $item = mp_campaigns_resolve_attachment_file($aid);
                    if ($item && !$item['is_video']) {
                        $images[] = $item;
                    }
                }
            }
            break;

        case 'video':
            if (!empty($promo['video_id'])) {
                $v = mp_campaigns_resolve_attachment_file($promo['video_id']);
                if ($v && $v['is_video']) {
                    $video = $v;
                }
            }
            break;

        case 'qr_only':
            $qr = mp_campaigns_get_vendor_qr($vendor_id);
            if ($qr) {
                $images[] = array('path' => $qr['path'], 'url' => $qr['url'], 'is_temp' => false, 'is_video' => false);
            }
            break;

        case 'photo_qr':
            $item = $resolve_main();
            if ($item && !$item['is_video']) {
                $images[] = $item;
            }
            $qr = mp_campaigns_get_vendor_qr($vendor_id);
            if ($qr) {
                $images[] = array('path' => $qr['path'], 'url' => $qr['url'], 'is_temp' => false, 'is_video' => false);
            }
            break;

        case 'gallery_qr':
            foreach (array_slice($promo['gallery_ids'], 0, 3) as $aid) {
                $item = mp_campaigns_resolve_attachment_file($aid);
                if ($item && !$item['is_video']) {
                    $images[] = $item;
                }
            }
            if (empty($images)) {
                $m = $resolve_main();
                if ($m && !$m['is_video']) {
                    $images[] = $m;
                }
            }
            $qr = mp_campaigns_get_vendor_qr($vendor_id);
            if ($qr) {
                $images[] = array('path' => $qr['path'], 'url' => $qr['url'], 'is_temp' => false, 'is_video' => false);
            }
            break;

        case 'custom_media':
            $custom_ids = get_post_meta($template_id, '_mp_msg_custom_media_ids', true);
            if (is_array($custom_ids)) {
                foreach (array_slice($custom_ids, 0, 4) as $aid) {
                    $item = mp_campaigns_resolve_attachment_file($aid);
                    if (!$item) {
                        continue;
                    }
                    if ($item['is_video']) {
                        $video  = $item;
                        $images = array(); // Never mix video + images for X compatibility.
                        break;
                    }
                    $images[] = $item;
                }
            }
            break;
    }

    return array(
        'text'      => $text,
        'subject'   => $subject,
        'images'    => array_slice($images, 0, 4),
        'video'     => $video,
        'post_kind' => $post_kind,
    );
}
