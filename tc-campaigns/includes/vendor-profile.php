<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Enqueues the WordPress Media Library on user profile screens for promo gallery/video picking.
 */
function mp_campaigns_enqueue_profile_media($hook) {
    if (in_array($hook, array('profile.php', 'user-edit.php'), true)) {
        wp_enqueue_media();
    }
}
add_action('admin_enqueue_scripts', 'mp_campaigns_enqueue_profile_media');

/**
 * Saves vendor promo/social metadata submitted via standalone footer form.
 */
function mp_campaigns_handle_save_promo() {
    $vendor_id = isset($_POST['vendor_id']) ? absint($_POST['vendor_id']) : 0;
    check_admin_referer('mp_campaigns_save_promo_' . $vendor_id, 'mp_campaigns_promo_nonce');

    $current = get_current_user_id();
    $is_ok   = ($current === $vendor_id || mp_campaigns_current_user_can());
    if (!$is_ok) {
        wp_die('No tienes permisos para editar estos datos promocionales.', 403);
    }

    mp_campaigns_save_vendor_promo($vendor_id, array(
        'gallery_ids' => isset($_POST['mp_promo_gallery_ids']) ? (string) wp_unslash($_POST['mp_promo_gallery_ids']) : '',
        'video_id'    => isset($_POST['mp_promo_video_id']) ? absint($_POST['mp_promo_video_id']) : 0,
        'x_handle'    => isset($_POST['mp_promo_x_handle']) ? (string) wp_unslash($_POST['mp_promo_x_handle']) : '',
        'telegram'    => isset($_POST['mp_promo_telegram']) ? (string) wp_unslash($_POST['mp_promo_telegram']) : '',
        'hashtags'        => isset($_POST['mp_promo_hashtags']) ? (string) wp_unslash($_POST['mp_promo_hashtags']) : '',
        'seo_title'       => isset($_POST['mp_seo_title']) ? (string) wp_unslash($_POST['mp_seo_title']) : '',
        'seo_description' => isset($_POST['mp_seo_description']) ? (string) wp_unslash($_POST['mp_seo_description']) : '',
    ));

    set_transient('mp_campaigns_promo_flash_' . $current, 'Datos promocionales y medios para campañas guardados.', 60);

    $redirect = ($current === $vendor_id)
        ? admin_url('profile.php')
        : add_query_arg('user_id', $vendor_id, admin_url('user-edit.php'));
    wp_safe_redirect($redirect . '#mp-vendor-promo-section');
    exit;
}
add_action('admin_post_mp_campaigns_save_promo', 'mp_campaigns_handle_save_promo');

/**
 * Renders the Promo / Redes section inside the vendor profile (NO nested forms inside #your-profile).
 */
function mp_campaigns_render_vendor_promo_section($profile_user) {
    if (!$profile_user instanceof WP_User || !mp_campaigns_is_vendor_user($profile_user)) {
        return;
    }

    $current = get_current_user_id();
    if ($current !== (int) $profile_user->ID && !mp_campaigns_current_user_can()) {
        return;
    }

    $vendor_id = (int) $profile_user->ID;
    $promo     = mp_campaigns_get_vendor_promo($vendor_id);
    $qr        = mp_campaigns_get_vendor_qr($vendor_id);
    $flash     = get_transient('mp_campaigns_promo_flash_' . $current);
    if ($flash) {
        delete_transient('mp_campaigns_promo_flash_' . $current);
    }

    $GLOBALS['mp_campaigns_promo_vendor_id'] = $vendor_id;
    ?>
    <div id="mp-vendor-promo-section" style="max-width:720px;margin:20px 0;background:#fff;border:1px solid #c3c4c7;border-radius:8px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <h2 style="margin:0 0 10px;font-size:18px;">Promo / Redes y Campañas</h2>
        <p style="margin:0 0 14px;color:#555;font-size:13px;">Sube fotos teaser (máx. 4 para carrusel en X) o un video promo para las publicaciones en redes. Todos los medios quedan en la biblioteca multimedia.</p>

        <?php if ($flash) : ?>
            <div style="margin:0 0 12px;padding:10px 12px;border-radius:6px;background:#dcfce7;color:#166534;border:1px solid #86efac;font-size:13px;">
                <?php echo esc_html($flash); ?>
            </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:14px;">
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Cuenta de X (@usuario)</label>
                <input type="text" name="mp_promo_x_handle" form="mp-campaigns-promo-form" value="<?php echo esc_attr($promo['x_handle']); ?>" style="width:100%;" placeholder="@usuario" />
            </div>
            <div>
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Telegram (@usuario)</label>
                <input type="text" name="mp_promo_telegram" form="mp-campaigns-promo-form" value="<?php echo esc_attr($promo['telegram']); ?>" style="width:100%;" placeholder="@usuario_tg" />
            </div>
            <div style="grid-column:1 / -1;">
                <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Hashtags personalizados</label>
                <input type="text" name="mp_promo_hashtags" form="mp-campaigns-promo-form" value="<?php echo esc_attr($promo['hashtags']); ?>" style="width:100%;" placeholder="#ejemplo #ciudad #vip" />
            </div>
            <div style="grid-column:1 / -1;border-top:1px solid #eee;padding-top:10px;margin-top:4px;">
                <strong style="display:block;font-size:12px;margin-bottom:6px;">SEO personalizado del perfil (opcional)</strong>
                <label style="display:block;font-size:12px;margin-bottom:3px;">Título SEO (vacío = usa plantilla global)</label>
                <input type="text" name="mp_seo_title" form="mp-campaigns-promo-form" value="<?php echo esc_attr($promo['seo_title']); ?>" style="width:100%;margin-bottom:8px;" placeholder="Ej: Nombre en Comuna – Servicios y contenido exclusivo" />
                <label style="display:block;font-size:12px;margin-bottom:3px;">Descripción SEO (vacío = usa plantilla global)</label>
                <textarea name="mp_seo_description" form="mp-campaigns-promo-form" rows="2" style="width:100%;" placeholder="Máx. 160 caracteres recomendados..."><?php echo esc_textarea($promo['seo_description']); ?></textarea>
            </div>
        </div>

        <div style="margin-bottom:14px;">
            <strong style="display:block;font-size:12px;margin-bottom:6px;">Galería promo (fotos teaser)</strong>
            <input type="hidden" id="mp_promo_gallery_ids" name="mp_promo_gallery_ids" form="mp-campaigns-promo-form" value="<?php echo esc_attr(implode(',', $promo['gallery_ids'])); ?>" />
            <div id="mp-promo-gallery-preview" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                <?php foreach ($promo['gallery_ids'] as $aid) :
                    $thumb = wp_get_attachment_image_url($aid, 'thumbnail');
                    if ($thumb) : ?>
                        <img src="<?php echo esc_url($thumb); ?>" style="width:72px;height:72px;object-fit:cover;border-radius:4px;border:1px solid #ccc;" />
                    <?php endif;
                endforeach; ?>
            </div>
            <button type="button" class="button" id="mp-promo-pick-gallery">Seleccionar fotos</button>
            <button type="button" class="button" id="mp-promo-clear-gallery">Limpiar</button>
        </div>

        <div style="margin-bottom:14px;">
            <strong style="display:block;font-size:12px;margin-bottom:6px;">Video promo (MP4)</strong>
            <input type="hidden" id="mp_promo_video_id" name="mp_promo_video_id" form="mp-campaigns-promo-form" value="<?php echo (int) $promo['video_id']; ?>" />
            <div id="mp-promo-video-preview" style="margin-bottom:8px;font-size:12px;color:#444;">
                <?php if ($promo['video_id'] > 0) :
                    $v_url = wp_get_attachment_url($promo['video_id']);
                    echo 'Video seleccionado: <strong>' . esc_html(basename((string) $v_url)) . '</strong>';
                else :
                    echo 'Sin video promo seleccionado.';
                endif; ?>
            </div>
            <button type="button" class="button" id="mp-promo-pick-video">Seleccionar video</button>
            <button type="button" class="button" id="mp-promo-clear-video">Quitar video</button>
        </div>

        <?php if ($qr) : ?>
            <div style="margin-bottom:14px;padding:10px;background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;display:flex;gap:14px;align-items:center;">
                <img src="<?php echo esc_url($qr['url']); ?>" alt="QR Perfil" style="width:84px;height:84px;border-radius:4px;border:1px solid #ddd;" />
                <div style="font-size:12px;">
                    <strong>QR automático de tu perfil</strong><br />
                    <span style="color:#555;">Disponible para posts en X / Telegram.</span><br />
                    <a href="<?php echo esc_url($qr['url']); ?>" download class="button button-small" style="margin-top:6px;">Descargar QR PNG</a>
                </div>
            </div>
        <?php endif; ?>

        <p style="margin:0;">
            <button type="submit" form="mp-campaigns-promo-form" class="button button-primary">Guardar Promo / Redes</button>
        </p>
    </div>
    <script>
    (function(){
        var pickGal = document.getElementById('mp-promo-pick-gallery');
        var clrGal = document.getElementById('mp-promo-clear-gallery');
        var galInput = document.getElementById('mp_promo_gallery_ids');
        var galPrev = document.getElementById('mp-promo-gallery-preview');
        if (pickGal && typeof wp !== 'undefined' && wp.media) {
            pickGal.addEventListener('click', function(){
                var frame = wp.media({ title: 'Fotos promo para campañas', library: { type: 'image' }, multiple: true });
                frame.on('select', function(){
                    var items = frame.state().get('selection').toJSON();
                    var ids = [];
                    galPrev.innerHTML = '';
                    items.forEach(function(att){
                        ids.push(att.id);
                        var img = document.createElement('img');
                        img.src = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
                        img.style.cssText = 'width:72px;height:72px;object-fit:cover;border-radius:4px;border:1px solid #ccc;';
                        galPrev.appendChild(img);
                    });
                    galInput.value = ids.join(',');
                });
                frame.open();
            });
        }
        if (clrGal) clrGal.addEventListener('click', function(){ galInput.value = ''; galPrev.innerHTML = ''; });

        var pickVid = document.getElementById('mp-promo-pick-video');
        var clrVid = document.getElementById('mp-promo-clear-video');
        var vidInput = document.getElementById('mp_promo_video_id');
        var vidPrev = document.getElementById('mp-promo-video-preview');
        if (pickVid && typeof wp !== 'undefined' && wp.media) {
            pickVid.addEventListener('click', function(){
                var frame = wp.media({ title: 'Video promo (MP4)', library: { type: 'video' }, multiple: false });
                frame.on('select', function(){
                    var att = frame.state().get('selection').first().toJSON();
                    vidInput.value = att.id;
                    vidPrev.innerHTML = 'Video seleccionado: <strong>' + (att.filename || att.id) + '</strong>';
                });
                frame.open();
            });
        }
        if (clrVid) clrVid.addEventListener('click', function(){ vidInput.value = '0'; vidPrev.textContent = 'Sin video promo seleccionado.'; });
    })();
    </script>
    <?php
}
add_action('show_user_profile', 'mp_campaigns_render_vendor_promo_section', 35);
add_action('edit_user_profile', 'mp_campaigns_render_vendor_promo_section', 35);

/**
 * Outputs standalone POST form outside WP's #your-profile form so HTML5 form="" inputs submit cleanly.
 */
function mp_campaigns_render_footer_form() {
    if (empty($GLOBALS['mp_campaigns_promo_vendor_id'])) {
        return;
    }
    $vendor_id = absint($GLOBALS['mp_campaigns_promo_vendor_id']);
    if ($vendor_id < 1) {
        return;
    }
    ?>
    <form id="mp-campaigns-promo-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
        <input type="hidden" name="action" value="mp_campaigns_save_promo" />
        <input type="hidden" name="vendor_id" value="<?php echo $vendor_id; ?>" />
        <?php wp_nonce_field('mp_campaigns_save_promo_' . $vendor_id, 'mp_campaigns_promo_nonce'); ?>
    </form>
    <?php
}
add_action('admin_footer-profile.php', 'mp_campaigns_render_footer_form');
add_action('admin_footer-user-edit.php', 'mp_campaigns_render_footer_form');
