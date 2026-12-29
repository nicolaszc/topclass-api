<?php
/**
 * Seeds the 3 current admin hero banners plus test moods and vendor hero banners.
 *
 * Usage:
 *   wp eval-file wp-content/plugins/tc-moods-banners/assets/scripts/seed-moods-banners.php
 *
 * Flags (env vars):
 *   MP_SEED_FORCE=1       Overwrite existing admin banners, moods, and vendor sliders.
 *   MP_SEED_CLEAN=1       Clear provider moods & vendor slider meta before seeding.
 *   MP_SEED_CLEAN_ADMIN=1 Also clear admin banners option when MP_SEED_CLEAN=1.
 *   MP_SEED_CLEAN_ONLY=1  Exit immediately after cleaning.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "Run this script through WP-CLI (wp eval-file).\n");
    exit(1);
}

$force       = getenv('MP_SEED_FORCE') === '1';
$clean       = getenv('MP_SEED_CLEAN') === '1';
$clean_admin = getenv('MP_SEED_CLEAN_ADMIN') === '1';
$clean_only  = getenv('MP_SEED_CLEAN_ONLY') === '1';

if (!function_exists('mp_moods_banners_get_config')) {
    fwrite(STDERR, "Plugin 'Moods & Hero Banners' must be active before running this seed.\n");
    exit(1);
}

$config = mp_moods_banners_get_config();

/* -------------------------------------------------------------------------
 * 0. Optional clean step (MP_SEED_CLEAN=1)
 * ---------------------------------------------------------------------- */
if ($clean) {
    $all_for_clean = mp_moods_get_provider_users();
    $cleaned_users = 0;

    foreach ($all_for_clean as $u) {
        $uid = (int) $u->ID;
        $old_count = (int) get_user_meta($uid, 'provider_moods', true);
        if ($old_count > 0) {
            for ($i = 0; $i < $old_count; $i++) {
                foreach (array('type', 'image', 'video') as $sub) {
                    delete_user_meta($uid, "provider_moods_{$i}_{$sub}");
                    delete_user_meta($uid, "_provider_moods_{$i}_{$sub}");
                }
            }
        }
        delete_user_meta($uid, 'provider_moods');
        delete_user_meta($uid, '_provider_moods');
        delete_user_meta($uid, 'provider_slider_home_image');
        delete_user_meta($uid, '_provider_slider_home_image');
        delete_user_meta($uid, 'provider_slider_home_description');
        delete_user_meta($uid, '_provider_slider_home_description');
        $cleaned_users++;
    }

    if ($clean_admin) {
        delete_option($config['admin_banners_option']);
        delete_option($config['settings_option']);
        echo "[CLEAN] Cleared admin banners and settings options.\n";
    }

    echo "[CLEAN] Cleared provider_moods & provider_slider_home on {$cleaned_users} providers.\n";

    if ($clean_only) {
        echo "[CLEAN] MP_SEED_CLEAN_ONLY=1 set; exiting.\n";
        exit(0);
    }

    // After cleaning, seed cleanly without skipping existing checks
    $force = true;
}

/**
 * Ensures the watermark-free hero-banner (-WxH.webp) sub-size exists for an attachment.
 * Runs wp_update_image_subsizes() only when hero-banner is missing and local file exists.
 */
function mp_seed_ensure_banner_subsize($attachment_id) {
    $attachment_id = absint($attachment_id);
    if ($attachment_id < 1) {
        return '';
    }

    $config      = mp_moods_banners_get_config();
    $banner_size = $config['banner_size'];
    $att_meta    = wp_get_attachment_metadata($attachment_id);
    $has_size    = is_array($att_meta) && !empty($att_meta['sizes'][$banner_size]);

    if (!$has_size) {
        $file = get_attached_file($attachment_id);
        if ($file && file_exists($file)) {
            if (!function_exists('wp_update_image_subsizes')) {
                require_once ABSPATH . 'wp-admin/includes/image.php';
            }
            $updated = wp_update_image_subsizes($attachment_id);
            if (!is_wp_error($updated) && is_array($updated) && !empty($updated['sizes'][$banner_size])) {
                $sz = $updated['sizes'][$banner_size];
                echo "   -> Generated {$banner_size} ({$sz['width']}x{$sz['height']}) for attachment #{$attachment_id}\n";
            }
        } else {
            echo "   -> [WARN] Local file missing for attachment #{$attachment_id}; cannot generate {$banner_size}\n";
        }
    }

    $url = wp_get_attachment_image_url($attachment_id, $banner_size);
    return $url ? (string) $url : (string) wp_get_attachment_url($attachment_id);
}

/* -------------------------------------------------------------------------
 * 1. Seed 3 current admin hero banners + max_slides = 5
 * ---------------------------------------------------------------------- */
$existing_admin = get_option($config['admin_banners_option'], array());
if ($force || empty($existing_admin)) {
    $admin_banners = array(
        array(
            'id'       => 'admin-1',
            'active'   => true,
            'position' => 1,
            'image_id' => 0,
            'image'    => 'https://cdn.topclassclub.com/trans/public/topclasstrans/2026/12/10220325/topclasstrans-1.webp',
            'eyebrow'  => 'Sé una',
            'title'    => 'Modelo TopClassClub',
            'subtitle' => 'Elegancia, pasión, diseño y tecnología',
            'cta'      => 'Saber Más',
            'cta_url'  => '#home-models',
        ),
        array(
            'id'       => 'admin-2',
            'active'   => true,
            'position' => 3,
            'image_id' => 0,
            'image'    => 'https://cdn.topclassclub.com/trans/public/topclasstrans/2026/12/10220323/topclasstrans.webp',
            'eyebrow'  => 'Descubre',
            'title'    => 'Experiencias Exclusivas',
            'subtitle' => 'Perfiles verificados, privacidad y estilo único',
            'cta'      => 'Explorar',
            'cta_url'  => '#home-models',
        ),
        array(
            'id'       => 'admin-3',
            'active'   => false,
            'position' => 5,
            'image_id' => 0,
            'image'    => 'https://cdn.topclassclub.com/trans/public/topclasstrans/2026/12/10220602/topclasstrans-30.webp',
            'eyebrow'  => 'Destaca en',
            'title'    => 'TopClass Trans',
            'subtitle' => 'Tu imagen, tu marca, al más alto nivel',
            'cta'      => 'Publicar Perfil',
            'cta_url'  => '#home-models',
        ),
    );

    update_option($config['settings_option'], array('max_slides' => 5), false);
    update_option($config['admin_banners_option'], $admin_banners, false);
    echo "[ADMIN] Seeded 3 admin banners (2 active, 1 inactive, max_slides=5).\n";
} else {
    echo "[ADMIN] Skipped (existing banners found). Use MP_SEED_FORCE=1 to overwrite.\n";
}

/* -------------------------------------------------------------------------
 * 2. Helper to read gallery items safely (with raw user_meta fallback)
 * ---------------------------------------------------------------------- */
function mp_seed_get_gallery_items($user_id) {
    if (function_exists('mp_providers_get_gallery_raw')) {
        return mp_providers_get_gallery_raw($user_id);
    }

    $meta   = get_user_meta($user_id);
    $prefix = '';
    $count  = 0;

    foreach (array('provider_gallery', 'vendor_gallery') as $cand) {
        if (isset($meta[$cand][0]) && is_numeric($meta[$cand][0]) && (int) $meta[$cand][0] > 0) {
            $prefix = $cand;
            $count  = (int) $meta[$cand][0];
            break;
        }
    }

    if ($prefix === '' || $count < 1) {
        return array();
    }

    $items = array();
    for ($i = 0; $i < $count; $i++) {
        $type      = isset($meta[$prefix . '_' . $i . '_type'][0]) ? strtolower(trim((string) $meta[$prefix . '_' . $i . '_type'][0])) : 'image';
        $image_id  = (isset($meta[$prefix . '_' . $i . '_image'][0]) && is_numeric($meta[$prefix . '_' . $i . '_image'][0])) ? (int) $meta[$prefix . '_' . $i . '_image'][0] : 0;
        $video_raw = $meta[$prefix . '_' . $i . '_video'][0] ?? '';
        $video_url = is_numeric($video_raw) ? (string) wp_get_attachment_url((int) $video_raw) : trim((string) $video_raw);

        $items[] = array(
            'type'      => $type !== '' ? $type : 'image',
            'image_id'  => $image_id,
            'video_url' => $video_url,
        );
    }

    return $items;
}

/* -------------------------------------------------------------------------
 * 3. Select up to 12 providers (prioritizing modelo-testing first)
 * ---------------------------------------------------------------------- */
$all_users = mp_moods_get_provider_users();
usort($all_users, function ($a, $b) {
    $a_slug = sanitize_title($a->user_nicename !== '' ? $a->user_nicename : $a->user_login);
    $b_slug = sanitize_title($b->user_nicename !== '' ? $b->user_nicename : $b->user_login);
    if ($a_slug === 'modelo-testing') return -1;
    if ($b_slug === 'modelo-testing') return 1;
    return ((int) $a->ID) <=> ((int) $b->ID);
});

$promo_subtitles = array(
    'Experiencias exclusivas con atención personalizada',
    'Agenda abierta esta semana, perfiles verificados',
    'Elegancia, discreción y el mejor estilo del club',
    'Sesiones privadas con estilo único',
    'Descubre sus nuevos estados y galería actualizada',
    'Disponible para encuentros y contenido exclusivo',
);

$mood_target   = 12;
$banner_target = 6;
$moods_seeded  = 0;
$banners_seeded = 0;

foreach ($all_users as $user) {
    if ($moods_seeded >= $mood_target) {
        break;
    }

    $user_id = (int) $user->ID;
    $slug    = sanitize_title($user->user_nicename !== '' ? $user->user_nicename : $user->user_login);
    $gallery = mp_seed_get_gallery_items($user_id);

    $cover_raw = get_user_meta($user_id, 'provider_image', true);
    if (!$cover_raw) {
        $cover_raw = get_user_meta($user_id, 'vendor_image', true);
    }
    $cover_id = is_numeric($cover_raw) ? (int) $cover_raw : 0;

    // Collect candidate mood rows (prefer keeping videos if present, up to 4 items)
    $video_rows = array();
    $image_rows = array();

    foreach ($gallery as $g) {
        $g_type  = strtolower($g['type'] ?? 'image');
        $g_img   = (int) ($g['image_id'] ?? 0);
        $g_video = trim((string) ($g['video_url'] ?? ''));

        if ($g_type === 'video' && $g_video !== '') {
            $video_rows[] = array(
                'type'  => 'video',
                'image' => $g_img > 0 ? $g_img : $cover_id,
                'video' => $g_video,
            );
        } elseif ($g_img > 0) {
            $image_rows[] = array(
                'type'  => 'image',
                'image' => $g_img,
                'video' => '',
            );
        }
    }

    if (empty($video_rows) && empty($image_rows) && $cover_id > 0) {
        $image_rows[] = array(
            'type'  => 'image',
            'image' => $cover_id,
            'video' => '',
        );
    }

    $picked = array();
    foreach (array_slice($video_rows, 0, 2) as $vr) {
        $picked[] = $vr;
    }
    foreach ($image_rows as $ir) {
        if (count($picked) >= 4) {
            break;
        }
        $picked[] = $ir;
    }

    if (count($picked) < 1) {
        echo "[MOOD] Skipped {$slug} (ID {$user_id}): no gallery/cover media.\n";
        continue;
    }

    // Desired count between 2 and 4 when provider has enough media
    $existing_moods = (int) get_user_meta($user_id, 'provider_moods', true);
    if ($force || $existing_moods === 0) {
        $target_count = min(count($picked), ($moods_seeded % 3 === 0 ? 4 : ($moods_seeded % 2 === 0 ? 3 : 2)));
        $target_count = max(1, min(count($picked), $target_count));
        $final_rows   = array_slice($picked, 0, $target_count);

        // Clean any old sub-rows if overwriting
        if ($force && $existing_moods > 0) {
            for ($i = 0; $i < $existing_moods; $i++) {
                delete_user_meta($user_id, "provider_moods_{$i}_type");
                delete_user_meta($user_id, "_provider_moods_{$i}_type");
                delete_user_meta($user_id, "provider_moods_{$i}_image");
                delete_user_meta($user_id, "_provider_moods_{$i}_image");
                delete_user_meta($user_id, "provider_moods_{$i}_video");
                delete_user_meta($user_id, "_provider_moods_{$i}_video");
            }
        }

        update_user_meta($user_id, 'provider_moods', count($final_rows));
        update_user_meta($user_id, '_provider_moods', 'field_688c6eafb0b5c');

        $video_cnt = 0;
        $image_cnt = 0;
        foreach ($final_rows as $i => $row) {
            update_user_meta($user_id, "provider_moods_{$i}_type", $row['type']);
            update_user_meta($user_id, "_provider_moods_{$i}_type", 'field_688c6eafb0b5d');

            update_user_meta($user_id, "provider_moods_{$i}_image", $row['image'] > 0 ? $row['image'] : '');
            update_user_meta($user_id, "_provider_moods_{$i}_image", 'field_688c6eafb0b5e');

            if ($row['type'] === 'video') {
                update_user_meta($user_id, "provider_moods_{$i}_video", $row['video']);
                update_user_meta($user_id, "_provider_moods_{$i}_video", 'field_688c6eafb0b5f');
                $video_cnt++;
            } else {
                $image_cnt++;
            }
        }

        echo "[MOOD] Seeded {$slug} (ID {$user_id}): {$image_cnt} img, {$video_cnt} vid.\n";
    } else {
        echo "[MOOD] Kept existing moods for {$slug} (ID {$user_id}): {$existing_moods} rows.\n";
    }

    // Seed vendor hero banner on up to 6 mood-enabled providers
    if ($banners_seeded < $banner_target) {
        $existing_banner = get_user_meta($user_id, 'provider_slider_home_image', true);
        if ($force || empty($existing_banner)) {
            $banner_image_id = 0;

            // Prefer a landscape gallery image when metadata indicates width > height
            foreach ($image_rows as $ir) {
                $att_meta = wp_get_attachment_metadata($ir['image']);
                if (is_array($att_meta) && !empty($att_meta['width']) && !empty($att_meta['height']) && $att_meta['width'] > $att_meta['height']) {
                    $banner_image_id = $ir['image'];
                    break;
                }
            }
            if ($banner_image_id === 0) {
                $banner_image_id = !empty($image_rows[0]['image']) ? $image_rows[0]['image'] : $cover_id;
            }

            if ($banner_image_id > 0) {
                $subtitle = $promo_subtitles[$banners_seeded % count($promo_subtitles)];
                update_user_meta($user_id, 'provider_slider_home_image', $banner_image_id);
                update_user_meta($user_id, '_provider_slider_home_image', 'field_688c5d5eeb1a8');
                update_user_meta($user_id, 'provider_slider_home_description', $subtitle);
                update_user_meta($user_id, '_provider_slider_home_description', 'field_688c5d1eeb1a6');
                $banner_url = mp_seed_ensure_banner_subsize($banner_image_id);
                echo "[HERO] Seeded banner for {$slug} (ID {$user_id}): attachment #{$banner_image_id} => {$banner_url}\n";
                $banners_seeded++;
            }
        } else {
            $banner_url = mp_seed_ensure_banner_subsize((int) $existing_banner);
            echo "[HERO] Kept existing banner for {$slug} (ID {$user_id}) => {$banner_url}\n";
            $banners_seeded++;
        }
    }

    $moods_seeded++;
}

echo "\nSUMMARY: moods_providers={$moods_seeded}, vendor_hero_banners={$banners_seeded}\n";
