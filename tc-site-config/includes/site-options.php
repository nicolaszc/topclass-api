<?php

if (!defined('ABSPATH')) {
    exit;
}

define('MP_SITE_THEME_OPTION_KEY', 'mp_site_theme_config');

/**
 * Self-hosted font catalog mirrored from Next.js `src/styles/fonts/fonts.ts`.
 */
function mp_site_get_available_fonts() {
    return array(
        'montserrat' => array(
            'label' => 'Montserrat (Sans-serif)',
            'role'  => 'sans',
        ),
        'six-caps'   => array(
            'label' => 'Six Caps (Display / Logo)',
            'role'  => 'display',
        ),
        'poppins'    => array(
            'label' => 'Poppins (Sans-serif)',
            'role'  => 'sans',
        ),
    );
}

/**
 * Background animation catalog split by DOM slot.
 */
function mp_site_get_available_animations() {
    return array(
        'body' => array(
            'smoke'    => 'Humo (Video)',
            'circuits' => 'Circuitos (SVG)',
        ),
        'main' => array(
            'bubbles'  => 'Burbujas (CSS)',
        ),
    );
}

/**
 * Supported CSS mix-blend-mode options.
 */
function mp_site_get_blend_modes() {
    return array(
        'normal'      => 'Normal',
        'multiply'    => 'Multiply',
        'screen'      => 'Screen',
        'overlay'     => 'Overlay',
        'darken'      => 'Darken',
        'lighten'     => 'Lighten',
        'color-dodge' => 'Color-dodge',
        'color-burn'  => 'Color-burn',
        'hard-light'  => 'Hard-light',
        'soft-light'  => 'Soft-light',
        'difference'  => 'Difference',
        'exclusion'   => 'Exclusion',
        'hue'         => 'Hue',
        'saturation'  => 'Saturation',
        'color'       => 'Color',
        'luminosity'  => 'Luminosity',
        'plus-lighter'=> 'Plus lighter',
    );
}

/**
 * Grouped palette schema mirroring the 29 symmetric tokens in Next.js `site-theme.json`.
 */
function mp_site_get_palette_schema() {
    return array(
        'Base y Superficies' => array(
            'bg'          => array('label' => 'Fondo principal (bg)', 'type' => 'color'),
            'bgDeep'      => array('label' => 'Fondo profundo / overscroll (bgDeep)', 'type' => 'color'),
            'surface'     => array('label' => 'Superficie secundaria (surface)', 'type' => 'color'),
            'textDark'    => array('label' => 'Texto oscuro (textDark)', 'type' => 'color'),
            'gradientMid' => array('label' => 'Color medio gradiente (gradientMid)', 'type' => 'color'),
        ),
        'Botones y Acentos' => array(
            'cta'      => array('label' => 'Color CTA (cta)', 'type' => 'color'),
            'ctaHover' => array('label' => 'CTA hover (ctaHover)', 'type' => 'color'),
            'accent'   => array('label' => 'Color acento (accent)', 'type' => 'color'),
        ),
        'Glass y Blur' => array(
            'glassBg'       => array('label' => 'Fondo glass (glassBg)', 'type' => 'color'),
            'glassHoverBg'  => array('label' => 'Glass hover (glassHoverBg)', 'type' => 'color'),
            'glassActiveBg' => array('label' => 'Glass activo (glassActiveBg)', 'type' => 'color'),
            'glassBlur'     => array('label' => 'Desenfoque glass (glassBlur)', 'type' => 'px'),
        ),
        'Formularios' => array(
            'formFocus'         => array('label' => 'Foco de campo (formFocus)', 'type' => 'color'),
            'formErrorBg'       => array('label' => 'Fondo error (formErrorBg)', 'type' => 'color'),
            'formErrorText'     => array('label' => 'Texto error (formErrorText)', 'type' => 'color'),
            'formErrorBorder'   => array('label' => 'Borde error (formErrorBorder)', 'type' => 'color'),
            'formWarningBg'     => array('label' => 'Fondo aviso (formWarningBg)', 'type' => 'color'),
            'formWarningText'   => array('label' => 'Texto aviso (formWarningText)', 'type' => 'color'),
            'formWarningBorder' => array('label' => 'Borde aviso (formWarningBorder)', 'type' => 'color'),
            'formSuccessBg'     => array('label' => 'Fondo éxito (formSuccessBg)', 'type' => 'color'),
            'formSuccessText'   => array('label' => 'Texto éxito (formSuccessText)', 'type' => 'color'),
            'formSuccessBorder' => array('label' => 'Borde éxito (formSuccessBorder)', 'type' => 'color'),
        ),
        'Footer y Banners' => array(
            'silhouette'    => array('label' => 'Silueta footer (silhouette)', 'type' => 'color'),
            'stickerFrom'   => array('label' => 'Sticker gradiente inicio (stickerFrom)', 'type' => 'color'),
            'stickerTo'     => array('label' => 'Sticker gradiente fin (stickerTo)', 'type' => 'color'),
            'bannerEdge'    => array('label' => 'Banner borde (bannerEdge)', 'type' => 'color'),
            'bannerMid'     => array('label' => 'Banner medio (bannerMid)', 'type' => 'color'),
            'bannerCenter'  => array('label' => 'Banner centro (bannerCenter)', 'type' => 'color'),
            'bannerEyebrow' => array('label' => 'Banner eyebrow (bannerEyebrow)', 'type' => 'color'),
        ),
    );
}

/**
 * Flat list of all 29 theme token keys.
 */
function mp_site_get_palette_keys() {
    $keys = array();
    foreach (mp_site_get_palette_schema() as $fields) {
        foreach ($fields as $key => $meta) {
            $keys[] = $key;
        }
    }
    return $keys;
}

/**
 * Default admin-managed provider categories.
 *
 * @return array<int, array{slug: string, label: string}>
 */
function mp_site_get_default_categories() {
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
 * Sanitizes admin-managed provider category rows.
 *
 * @return array<int, array{slug: string, label: string}>
 */
function mp_site_sanitize_categories($raw) {
    if (!is_array($raw)) {
        return mp_site_get_default_categories();
    }

    $seen   = array();
    $result = array();

    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $label = isset($row['label']) ? sanitize_text_field(trim((string) wp_unslash($row['label']))) : '';
        $slug  = isset($row['slug']) ? sanitize_title(trim((string) wp_unslash($row['slug']))) : '';

        if ($slug === '' && $label !== '') {
            $slug = sanitize_title($label);
        }
        if ($label === '' && $slug !== '') {
            $label = ucfirst(str_replace('-', ' ', $slug));
        }

        if ($slug === '' || $label === '' || isset($seen[$slug])) {
            continue;
        }

        $seen[$slug] = true;
        $result[]    = array(
            'slug'  => $slug,
            'label' => $label,
        );
    }

    return !empty($result) ? $result : mp_site_get_default_categories();
}

/**
 * Canonical default site configuration matching `src/config/site-theme.json`.
 */
function mp_site_get_default_options() {
    return array(
        'branding'   => array(
            'brandText'    => '',
            'subBrandText' => '',
            'isoId'        => 0,
            'isoUrl'       => '',
            'copyright'    => true,
        ),
        'typography' => array(
            'enabled' => array('montserrat', 'six-caps'),
            'primary' => 'montserrat',
            'display' => 'six-caps',
            'accent'  => '',
        ),
        'animations' => array(
            'body' => array(
                'effects'   => array('smoke'),
                'desktop'   => true,
                'mobile'    => true,
                'blendMode' => 'difference',
                'opacity'   => 0.8,
            ),
            'main' => array(
                'effects'   => array('bubbles'),
                'desktop'   => true,
                'mobile'    => true,
                'blendMode' => 'normal',
                'opacity'   => 1.0,
            ),
        ),
        'theme'      => array(
            'light' => array(
                'bg'                => '#9d0e49',
                'bgDeep'            => '#61042b',
                'surface'           => '#87053f',
                'cta'               => '#eb0063',
                'ctaHover'          => '#ca0256',
                'accent'            => '#6ecdff',
                'textDark'          => '#360218',
                'gradientMid'       => '#dd357b',
                'glassBg'           => 'rgba(255, 255, 255, 0.15)',
                'glassHoverBg'      => 'rgba(255, 255, 255, 0.25)',
                'glassActiveBg'     => 'rgba(0, 0, 0, 0.125)',
                'glassBlur'         => '8px',
                'formFocus'         => '#6ecdff',
                'formErrorBg'       => 'rgba(239, 68, 68, 0.18)',
                'formErrorText'     => '#fecaca',
                'formErrorBorder'   => 'rgba(248, 113, 113, 0.45)',
                'formWarningBg'     => 'rgba(245, 158, 11, 0.18)',
                'formWarningText'   => '#fde68a',
                'formWarningBorder' => 'rgba(251, 191, 36, 0.45)',
                'formSuccessBg'     => 'rgba(16, 185, 129, 0.18)',
                'formSuccessText'   => '#a7f3d0',
                'formSuccessBorder' => 'rgba(52, 211, 153, 0.45)',
                'silhouette'        => '#31151a',
                'stickerFrom'       => '#6ecdff',
                'stickerTo'         => '#1783bb',
                'bannerEdge'        => '#87053f',
                'bannerMid'         => '#d5025a',
                'bannerCenter'      => '#dd357b',
                'bannerEyebrow'     => 'rgba(97, 4, 43, 0.75)',
            ),
            'dark'  => array(
                'bg'                => '#041926',
                'bgDeep'            => '#010910',
                'surface'           => '#062235',
                'cta'               => '#6ecdff',
                'ctaHover'          => '#1783bb',
                'accent'            => '#eb0063',
                'textDark'          => '#041926',
                'gradientMid'       => '#0369a1',
                'glassBg'           => 'rgba(255, 255, 255, 0.125)',
                'glassHoverBg'      => 'rgba(255, 255, 255, 0.22)',
                'glassActiveBg'     => 'rgba(255, 255, 255, 0.25)',
                'glassBlur'         => '8px',
                'formFocus'         => '#eb0063',
                'formErrorBg'       => 'rgba(239, 68, 68, 0.18)',
                'formErrorText'     => '#fecaca',
                'formErrorBorder'   => 'rgba(248, 113, 113, 0.45)',
                'formWarningBg'     => 'rgba(245, 158, 11, 0.18)',
                'formWarningText'   => '#fde68a',
                'formWarningBorder' => 'rgba(251, 191, 36, 0.45)',
                'formSuccessBg'     => 'rgba(16, 185, 129, 0.18)',
                'formSuccessText'   => '#a7f3d0',
                'formSuccessBorder' => 'rgba(52, 211, 153, 0.45)',
                'silhouette'        => '#0f2b3c',
                'stickerFrom'       => '#eb0063',
                'stickerTo'         => '#9d0e49',
                'bannerEdge'        => '#0d5d8a',
                'bannerMid'         => '#1783bb',
                'bannerCenter'      => '#6ecdff',
                'bannerEyebrow'     => 'rgba(4, 25, 38, 0.8)',
            ),
        ),
        'contact'    => array(
            'formId' => '',
        ),
        'categories' => mp_site_get_default_categories(),
        'customCss'  => '',
        'customJs'   => '',
        'integrations' => array(
            'gtagId'           => (defined('MP_SITE_ANALYTICS_ID') && trim((string) MP_SITE_ANALYTICS_ID) !== '')
                ? trim((string) MP_SITE_ANALYTICS_ID)
                : 'G-GDY39XBR13',
            'metaPixelId'      => '',
            'googleMapsApiKey' => '',
        ),
        'visibility' => array(
            'hiddenSlugs' => array(),
        ),
        'seo'        => array(
            'homeTitle'                  => '{{marca}} {{submarca}} – Adult Entertainment Network',
            'homeDescription'            => 'Explora perfiles verificados, fotos, videos exclusivos y servicios en {{marca}} {{submarca}}.',
            'profileTitleTemplate'       => '{{nombre}} en {{comuna}} – {{marca}} {{submarca}}',
            'profileDescriptionTemplate' => 'Conoce a {{nombre}} en {{comuna}}. Fotos, videos exclusivos y servicios en {{marca}} {{submarca}}.',
            'keywords'                   => '',
        ),
        'privateVideo' => array(
            'accessPassword'       => '',
            'introCaptionTemplate' => '{{name}} · Contenido exclusivo',
            'outroCaptionTemplate' => '{{name}} · {{site}}',
        ),
        'adminSkin'    => array(
            'enabled'        => true,
            'disableWpLogin' => false,
            'frontendUrl'    => '',
        ),
        'layout'       => array(
            'homeTabsMinContent' => 5,
        ),
        'failover'     => array(
            'readMode'        => 'auto',
            'snapshotBaseUrl' => '',
            'autoRegenOnSave' => true,
        ),
    );
}

/**
 * Sanitizes emergency custom JS injected via Next.js `<Script strategy="afterInteractive">`.
 * Strips any `<script>` wrapper tags so raw JS runs cleanly without breaking script parsing.
 */
function mp_site_sanitize_custom_js($raw) {
    if (!is_string($raw)) {
        return '';
    }

    $js = wp_unslash($raw);
    $js = preg_replace('/<\/?script\b[^>]*>/i', '', $js);
    $js = trim((string) $js);

    if (strlen($js) > 65536) {
        $js = substr($js, 0, 65536);
    }

    return $js;
}

/**
 * Sanitizes emergency custom CSS injected inside `<style id="site-custom-css">`.
 * Strips any `<style>` or `<script>` tags to prevent breaking out of the style block.
 */
function mp_site_sanitize_custom_css($raw) {
    if (!is_string($raw)) {
        return '';
    }

    $css = wp_unslash($raw);
    $css = preg_replace('/<\/?style\b[^>]*>/i', '', $css);
    $css = preg_replace('/<\/?script\b[^>]*>/i', '', $css);
    $css = trim((string) $css);

    if (strlen($css) > 65536) {
        $css = substr($css, 0, 65536);
    }

    return $css;
}

/**
 * Sanitizes a list of provider slugs (checkbox array and/or comma/newline string).
 *
 * @return array<int, string>
 */
function mp_site_sanitize_slug_list($raw_list, $extra_raw = '') {
    $candidates = array();

    if (is_array($raw_list)) {
        foreach ($raw_list as $item) {
            if (is_string($item)) {
                $candidates[] = wp_unslash($item);
            }
        }
    }

    if (is_string($extra_raw) && trim($extra_raw) !== '') {
        $parts = preg_split('/[\s,;]+/', wp_unslash($extra_raw));
        if (is_array($parts)) {
            foreach ($parts as $part) {
                $candidates[] = $part;
            }
        }
    }

    $slugs = array();
    foreach ($candidates as $candidate) {
        $slug = sanitize_title(trim((string) $candidate));
        if ($slug !== '' && !in_array($slug, $slugs, true)) {
            $slugs[] = $slug;
        }
    }

    return $slugs;
}

/**
 * Validates a CSS color token (#hex / rgb / rgba) or px size (glassBlur).
 */
function mp_site_sanitize_css_token($key, $value, $fallback) {
    if (!is_string($value)) {
        return $fallback;
    }

    $trimmed = trim($value);
    if ($trimmed === '') {
        return $fallback;
    }

    if ($key === 'glassBlur') {
        return preg_match('/^\d+(?:\.\d+)?px$/', $trimmed) ? $trimmed : $fallback;
    }

    if (
        preg_match('/^#[0-9a-fA-F]{3,8}$/', $trimmed) ||
        preg_match('/^rgba?\(\s*[\d.\s,%\/]+\)$/', $trimmed)
    ) {
        return $trimmed;
    }

    return $fallback;
}

/**
 * Sanitizes the full site configuration array before saving to wp_options.
 */
function mp_site_sanitize_options($raw) {
    $defaults        = mp_site_get_default_options();
    $raw             = is_array($raw) ? $raw : array();
    $font_catalog    = mp_site_get_available_fonts();
    $anim_catalog    = mp_site_get_available_animations();
    $blend_modes     = mp_site_get_blend_modes();
    $palette_keys    = mp_site_get_palette_keys();

    // Branding
    $raw_branding = isset($raw['branding']) && is_array($raw['branding']) ? $raw['branding'] : array();
    $branding     = array(
        'brandText'    => isset($raw_branding['brandText']) ? sanitize_text_field(wp_unslash($raw_branding['brandText'])) : '',
        'subBrandText' => isset($raw_branding['subBrandText']) ? sanitize_text_field(wp_unslash($raw_branding['subBrandText'])) : '',
        'isoId'        => isset($raw_branding['isoId']) ? absint($raw_branding['isoId']) : 0,
        'isoUrl'       => isset($raw_branding['isoUrl']) ? esc_url_raw(trim((string) wp_unslash($raw_branding['isoUrl']))) : '',
        'copyright'    => !empty($raw_branding['copyright']),
    );

    // Typography (1..3 fonts from self-hosted catalog)
    $raw_typo    = isset($raw['typography']) && is_array($raw['typography']) ? $raw['typography'] : array();
    $raw_enabled = isset($raw_typo['enabled']) && is_array($raw_typo['enabled']) ? $raw_typo['enabled'] : $defaults['typography']['enabled'];
    $enabled     = array();
    foreach ($raw_enabled as $font_key) {
        $key = sanitize_key((string) $font_key);
        if (isset($font_catalog[$key]) && !in_array($key, $enabled, true)) {
            $enabled[] = $key;
        }
        if (count($enabled) >= 3) {
            break;
        }
    }
    if (empty($enabled)) {
        $enabled = $defaults['typography']['enabled'];
    }

    $primary = isset($raw_typo['primary']) ? sanitize_key((string) $raw_typo['primary']) : '';
    if (!in_array($primary, $enabled, true)) {
        $primary = $enabled[0];
    }

    $display = isset($raw_typo['display']) ? sanitize_key((string) $raw_typo['display']) : '';
    if (!in_array($display, $enabled, true)) {
        $display = $primary;
    }

    $accent = isset($raw_typo['accent']) ? sanitize_key((string) $raw_typo['accent']) : '';
    if ($accent !== '' && !in_array($accent, $enabled, true)) {
        $accent = '';
    }

    $typography = array(
        'enabled' => $enabled,
        'primary' => $primary,
        'display' => $display,
        'accent'  => $accent,
    );

    // Animations
    $raw_anims  = isset($raw['animations']) && is_array($raw['animations']) ? $raw['animations'] : array();
    $animations = array();
    foreach (array('body', 'main') as $slot) {
        $slot_default = $defaults['animations'][$slot];
        $slot_raw     = isset($raw_anims[$slot]) && is_array($raw_anims[$slot]) ? $raw_anims[$slot] : array();
        $slot_catalog = $anim_catalog[$slot];

        $raw_effects = isset($slot_raw['effects']) && is_array($slot_raw['effects']) ? $slot_raw['effects'] : array();
        $effects     = array();
        foreach ($raw_effects as $eff) {
            $eff_key = sanitize_key((string) $eff);
            if (isset($slot_catalog[$eff_key]) && !in_array($eff_key, $effects, true)) {
                $effects[] = $eff_key;
            }
        }

        $blend_mode = isset($slot_raw['blendMode']) ? sanitize_key((string) $slot_raw['blendMode']) : $slot_default['blendMode'];
        if (!isset($blend_modes[$blend_mode])) {
            $blend_mode = $slot_default['blendMode'];
        }

        $opacity = isset($slot_raw['opacity']) && is_numeric($slot_raw['opacity'])
            ? (float) $slot_raw['opacity']
            : (float) $slot_default['opacity'];
        $opacity = max(0.0, min(1.0, round($opacity, 2)));

        $animations[$slot] = array(
            'effects'   => $effects,
            'desktop'   => !empty($slot_raw['desktop']),
            'mobile'    => !empty($slot_raw['mobile']),
            'blendMode' => $blend_mode,
            'opacity'   => $opacity,
        );
    }

    // Theme palettes
    $raw_theme = isset($raw['theme']) && is_array($raw['theme']) ? $raw['theme'] : array();
    $theme     = array(
        'light' => array(),
        'dark'  => array(),
    );
    foreach (array('light', 'dark') as $mode) {
        $mode_raw = isset($raw_theme[$mode]) && is_array($raw_theme[$mode]) ? $raw_theme[$mode] : array();
        foreach ($palette_keys as $token_key) {
            $fallback = $defaults['theme'][$mode][$token_key];
            $value    = isset($mode_raw[$token_key]) ? wp_unslash($mode_raw[$token_key]) : '';
            $theme[$mode][$token_key] = mp_site_sanitize_css_token($token_key, $value, $fallback);
        }
    }

    // Contact
    $raw_contact = isset($raw['contact']) && is_array($raw['contact']) ? $raw['contact'] : array();
    $contact     = array(
        'formId' => isset($raw_contact['formId']) ? sanitize_text_field(wp_unslash($raw_contact['formId'])) : '',
    );

    // Emergency custom CSS & JS
    $custom_css = isset($raw['customCss']) ? mp_site_sanitize_custom_css($raw['customCss']) : '';
    $custom_js  = isset($raw['customJs']) ? mp_site_sanitize_custom_js($raw['customJs']) : '';

    // Built-in script integrations (GA4, Meta Pixel, Google Maps)
    $raw_int = isset($raw['integrations']) && is_array($raw['integrations']) ? $raw['integrations'] : array();
    $gtag_raw = isset($raw_int['gtagId']) ? strtoupper(trim((string) wp_unslash($raw_int['gtagId']))) : '';
    $gtag_id  = ($gtag_raw !== '' && preg_match('/^(G|AW|GT|DC)-[A-Z0-9]{4,20}$/', $gtag_raw)) ? $gtag_raw : '';

    $pixel_raw = isset($raw_int['metaPixelId']) ? (string) wp_unslash($raw_int['metaPixelId']) : '';
    $pixel_id  = preg_replace('/\D+/', '', $pixel_raw);
    $pixel_id  = is_string($pixel_id) ? substr($pixel_id, 0, 25) : '';

    $maps_key = isset($raw_int['googleMapsApiKey'])
        ? sanitize_text_field(trim((string) wp_unslash($raw_int['googleMapsApiKey'])))
        : '';

    $integrations = array(
        'gtagId'           => $gtag_id,
        'metaPixelId'      => $pixel_id,
        'googleMapsApiKey' => $maps_key,
    );

    // Hidden providers (hard-hidden server-side without deleting data)
    $raw_visibility = isset($raw['visibility']) && is_array($raw['visibility']) ? $raw['visibility'] : array();
    $hidden_slugs   = mp_site_sanitize_slug_list(
        isset($raw_visibility['hiddenSlugs']) ? $raw_visibility['hiddenSlugs'] : array(),
        isset($raw_visibility['extraSlugs']) ? $raw_visibility['extraSlugs'] : ''
    );

    // Private video viewer master password & dynamic intro/outro caption templates (never exposed via public REST)
    $raw_pv = isset($raw['privateVideo']) && is_array($raw['privateVideo']) ? $raw['privateVideo'] : array();
    $pv_password = isset($raw_pv['accessPassword'])
        ? trim((string) wp_unslash($raw_pv['accessPassword']))
        : '';
    $pv_intro = isset($raw_pv['introCaptionTemplate'])
        ? sanitize_text_field(trim((string) wp_unslash($raw_pv['introCaptionTemplate'])))
        : $defaults['privateVideo']['introCaptionTemplate'];
    $pv_outro = isset($raw_pv['outroCaptionTemplate'])
        ? sanitize_text_field(trim((string) wp_unslash($raw_pv['outroCaptionTemplate'])))
        : $defaults['privateVideo']['outroCaptionTemplate'];

    // Global SEO & profile meta templates
    $raw_seo = isset($raw['seo']) && is_array($raw['seo']) ? $raw['seo'] : array();
    $seo = array(
        'homeTitle'                  => isset($raw_seo['homeTitle']) ? sanitize_text_field(trim((string) wp_unslash($raw_seo['homeTitle']))) : $defaults['seo']['homeTitle'],
        'homeDescription'            => isset($raw_seo['homeDescription']) ? sanitize_text_field(trim((string) wp_unslash($raw_seo['homeDescription']))) : $defaults['seo']['homeDescription'],
        'profileTitleTemplate'       => isset($raw_seo['profileTitleTemplate']) ? sanitize_text_field(trim((string) wp_unslash($raw_seo['profileTitleTemplate']))) : $defaults['seo']['profileTitleTemplate'],
        'profileDescriptionTemplate' => isset($raw_seo['profileDescriptionTemplate']) ? sanitize_text_field(trim((string) wp_unslash($raw_seo['profileDescriptionTemplate']))) : $defaults['seo']['profileDescriptionTemplate'],
        'keywords'                   => isset($raw_seo['keywords']) ? sanitize_text_field(trim((string) wp_unslash($raw_seo['keywords']))) : '',
    );

    // Admin skin & single-point login settings (never exposed via public REST)
    $raw_skin = isset($raw['adminSkin']) && is_array($raw['adminSkin']) ? $raw['adminSkin'] : array();
    $frontend_url_raw = isset($raw_skin['frontendUrl']) ? trim((string) wp_unslash($raw_skin['frontendUrl'])) : '';
    $frontend_url     = $frontend_url_raw !== '' ? rtrim(esc_url_raw($frontend_url_raw), '/') : '';
    $admin_skin = array(
        'enabled'        => !empty($raw_skin['enabled']),
        'disableWpLogin' => !empty($raw_skin['disableWpLogin']),
        'frontendUrl'    => $frontend_url,
    );

    // Home layout thresholds
    $raw_layout = isset($raw['layout']) && is_array($raw['layout']) ? $raw['layout'] : array();
    $tabs_min   = isset($raw_layout['homeTabsMinContent']) ? (int) $raw_layout['homeTabsMinContent'] : (int) $defaults['layout']['homeTabsMinContent'];
    $tabs_min   = max(0, min(500, $tabs_min));
    $layout     = array(
        'homeTabsMinContent' => $tabs_min,
    );

    // Static JSON snapshot failover settings
    $raw_failover  = isset($raw['failover']) && is_array($raw['failover']) ? $raw['failover'] : array();
    $read_mode_raw = isset($raw_failover['readMode']) ? strtolower(trim((string) wp_unslash($raw_failover['readMode']))) : 'auto';
    $read_mode     = ($read_mode_raw === 'static') ? 'static' : 'auto';
    $snap_base_raw = isset($raw_failover['snapshotBaseUrl']) ? trim((string) wp_unslash($raw_failover['snapshotBaseUrl'])) : '';
    $snap_base     = $snap_base_raw !== '' ? rtrim(esc_url_raw($snap_base_raw), '/') : '';
    $failover      = array(
        'readMode'        => $read_mode,
        'snapshotBaseUrl' => $snap_base,
        'autoRegenOnSave' => !empty($raw_failover['autoRegenOnSave']),
    );

    return array(
        'branding'     => $branding,
        'typography'   => $typography,
        'animations'   => $animations,
        'theme'        => $theme,
        'contact'      => $contact,
        'categories'   => isset($raw['categories']) ? mp_site_sanitize_categories($raw['categories']) : $defaults['categories'],
        'customCss'    => $custom_css,
        'customJs'     => $custom_js,
        'integrations' => $integrations,
        'visibility'   => array(
            'hiddenSlugs' => $hidden_slugs,
        ),
        'seo'          => $seo,
        'privateVideo' => array(
            'accessPassword'       => $pv_password,
            'introCaptionTemplate' => $pv_intro !== '' ? $pv_intro : $defaults['privateVideo']['introCaptionTemplate'],
            'outroCaptionTemplate' => $pv_outro !== '' ? $pv_outro : $defaults['privateVideo']['outroCaptionTemplate'],
        ),
        'adminSkin'    => $admin_skin,
        'layout'       => $layout,
        'failover'     => $failover,
    );
}

/**
 * Reads saved site options merged safely over defaults, resolving `iso` URL.
 */
function mp_site_get_saved_options() {
    $defaults = mp_site_get_default_options();
    $saved    = get_option(MP_SITE_THEME_OPTION_KEY, array());

    if (!is_array($saved) || empty($saved)) {
        $merged = $defaults;
    } else {
        $merged = mp_site_sanitize_options(array(
            'branding'   => isset($saved['branding']) && is_array($saved['branding']) ? array_merge($defaults['branding'], $saved['branding']) : $defaults['branding'],
            'typography' => isset($saved['typography']) && is_array($saved['typography']) ? array_merge($defaults['typography'], $saved['typography']) : $defaults['typography'],
            'animations' => array(
                'body' => isset($saved['animations']['body']) && is_array($saved['animations']['body']) ? array_merge($defaults['animations']['body'], $saved['animations']['body']) : $defaults['animations']['body'],
                'main' => isset($saved['animations']['main']) && is_array($saved['animations']['main']) ? array_merge($defaults['animations']['main'], $saved['animations']['main']) : $defaults['animations']['main'],
            ),
            'theme'      => array(
                'light' => isset($saved['theme']['light']) && is_array($saved['theme']['light']) ? array_merge($defaults['theme']['light'], $saved['theme']['light']) : $defaults['theme']['light'],
                'dark'  => isset($saved['theme']['dark']) && is_array($saved['theme']['dark']) ? array_merge($defaults['theme']['dark'], $saved['theme']['dark']) : $defaults['theme']['dark'],
            ),
            'contact'      => isset($saved['contact']) && is_array($saved['contact']) ? array_merge($defaults['contact'], $saved['contact']) : $defaults['contact'],
            'categories'   => isset($saved['categories']) && is_array($saved['categories']) ? $saved['categories'] : $defaults['categories'],
            'customCss'    => isset($saved['customCss']) ? $saved['customCss'] : $defaults['customCss'],
            'customJs'     => isset($saved['customJs']) ? $saved['customJs'] : $defaults['customJs'],
            'integrations' => isset($saved['integrations']) && is_array($saved['integrations']) ? array_merge($defaults['integrations'], $saved['integrations']) : $defaults['integrations'],
            'visibility'   => isset($saved['visibility']) && is_array($saved['visibility']) ? array_merge($defaults['visibility'], $saved['visibility']) : $defaults['visibility'],
            'seo'          => isset($saved['seo']) && is_array($saved['seo']) ? array_merge($defaults['seo'], $saved['seo']) : $defaults['seo'],
            'privateVideo' => isset($saved['privateVideo']) && is_array($saved['privateVideo']) ? array_merge($defaults['privateVideo'], $saved['privateVideo']) : $defaults['privateVideo'],
            'adminSkin'    => isset($saved['adminSkin']) && is_array($saved['adminSkin']) ? array_merge($defaults['adminSkin'], $saved['adminSkin']) : $defaults['adminSkin'],
            'layout'       => isset($saved['layout']) && is_array($saved['layout']) ? array_merge($defaults['layout'], $saved['layout']) : $defaults['layout'],
            'failover'     => isset($saved['failover']) && is_array($saved['failover']) ? array_merge($defaults['failover'], $saved['failover']) : $defaults['failover'],
        ));
    }

    $iso_url = '';
    if (!empty($merged['branding']['isoId']) && function_exists('wp_get_attachment_url')) {
        $resolved = wp_get_attachment_url((int) $merged['branding']['isoId']);
        if ($resolved) {
            $iso_url = esc_url_raw($resolved);
        }
    }
    if ($iso_url === '' && !empty($merged['branding']['isoUrl'])) {
        $iso_url = esc_url_raw($merged['branding']['isoUrl']);
    }
    $merged['branding']['iso'] = $iso_url !== '' ? $iso_url : null;

    return $merged;
}

/**
 * Returns the normalized list of provider slugs hidden server-side (cached per request).
 *
 * @return array<int, string>
 */
function mp_site_get_hidden_provider_slugs() {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $saved = get_option(MP_SITE_THEME_OPTION_KEY, array());
    if (!is_array($saved) || empty($saved['visibility']['hiddenSlugs']) || !is_array($saved['visibility']['hiddenSlugs'])) {
        $cache = array();
        return $cache;
    }

    $cache = mp_site_sanitize_slug_list($saved['visibility']['hiddenSlugs']);
    return $cache;
}

/**
 * Checks whether a provider WP_User or slug string is currently hidden server-side.
 */
function mp_site_is_provider_hidden($user_or_slug) {
    if ($user_or_slug instanceof WP_User) {
        if (get_user_meta($user_or_slug->ID, '_mp_vendor_onboarding_status', true) === 'pending') {
            return true;
        }
    }

    $hidden = mp_site_get_hidden_provider_slugs();
    if (empty($hidden)) {
        return false;
    }

    if ($user_or_slug instanceof WP_User) {
        $nicename = sanitize_title((string) $user_or_slug->user_nicename);
        $login    = sanitize_title((string) $user_or_slug->user_login);
        return ($nicename !== '' && in_array($nicename, $hidden, true))
            || ($login !== '' && in_array($login, $hidden, true));
    }

    if (is_string($user_or_slug)) {
        $slug = sanitize_title($user_or_slug);
        return $slug !== '' && in_array($slug, $hidden, true);
    }

    return false;
}

/**
 * Removes one or more provider slugs from the manual hidden list in Site Config options.
 *
 * @param string|string[] $slugs Slug or list of slugs to unhide.
 * @return bool Whether options were modified.
 */
function mp_site_unhide_provider_slug($slugs) {
    $targets = is_array($slugs) ? $slugs : array($slugs);
    $targets = array_values(array_filter(array_map('sanitize_title', $targets)));
    if (empty($targets)) {
        return false;
    }

    $saved = get_option(MP_SITE_THEME_OPTION_KEY, array());
    if (!is_array($saved) || empty($saved['visibility']['hiddenSlugs']) || !is_array($saved['visibility']['hiddenSlugs'])) {
        return false;
    }

    $before = $saved['visibility']['hiddenSlugs'];
    $after  = array_values(array_filter($before, function ($slug) use ($targets) {
        return !in_array(sanitize_title((string) $slug), $targets, true);
    }));

    if (count($after) === count($before)) {
        return false;
    }

    $saved['visibility']['hiddenSlugs'] = $after;
    update_option(MP_SITE_THEME_OPTION_KEY, $saved, false);
    return true;
}

/**
 * Returns the active Google Maps API key from Site Config options,
 * falling back to `MP_GOOGLE_MAPS_API_KEY` in wp-config.php.
 */
function mp_site_get_google_maps_api_key() {
    $saved = get_option(MP_SITE_THEME_OPTION_KEY, array());
    if (is_array($saved) && !empty($saved['integrations']['googleMapsApiKey'])) {
        $key = trim((string) $saved['integrations']['googleMapsApiKey']);
        if ($key !== '') {
            return $key;
        }
    }

    $config = mp_site_get_config();
    return $config['google_maps_api_key'];
}

/**
 * Returns the active admin-managed provider categories (cached per request).
 *
 * @return array<int, array{slug: string, label: string}>
 */
function mp_site_get_categories() {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $saved = get_option(MP_SITE_THEME_OPTION_KEY, array());
    if (is_array($saved) && !empty($saved['categories']) && is_array($saved['categories'])) {
        $cache = mp_site_sanitize_categories($saved['categories']);
        return $cache;
    }

    $cache = mp_site_get_default_categories();
    return $cache;
}

/**
 * Server-only helper returning private video access password and dynamic caption templates.
 * Never expose `accessPassword` in public REST payloads.
 *
 * @return array{accessPassword: string, introCaptionTemplate: string, outroCaptionTemplate: string}
 */
function mp_site_get_private_video_settings() {
    $defaults = mp_site_get_default_options()['privateVideo'];
    $saved    = get_option(MP_SITE_THEME_OPTION_KEY, array());
    $pv       = (is_array($saved) && isset($saved['privateVideo']) && is_array($saved['privateVideo']))
        ? $saved['privateVideo']
        : array();

    $intro = isset($pv['introCaptionTemplate']) && trim((string) $pv['introCaptionTemplate']) !== ''
        ? trim((string) $pv['introCaptionTemplate'])
        : $defaults['introCaptionTemplate'];
    $outro = isset($pv['outroCaptionTemplate']) && trim((string) $pv['outroCaptionTemplate']) !== ''
        ? trim((string) $pv['outroCaptionTemplate'])
        : $defaults['outroCaptionTemplate'];

    return array(
        'accessPassword'       => isset($pv['accessPassword']) ? trim((string) $pv['accessPassword']) : '',
        'introCaptionTemplate' => $intro,
        'outroCaptionTemplate' => $outro,
    );
}

/**
 * Resolves the public frontend base URL for single-point login redirects and SSO fallbacks.
 */
function mp_site_get_frontend_base_url() {
    $saved = get_option(MP_SITE_THEME_OPTION_KEY, array());
    if (is_array($saved) && !empty($saved['adminSkin']['frontendUrl'])) {
        $url = rtrim(esc_url_raw((string) $saved['adminSkin']['frontendUrl']), '/');
        if ($url !== '') {
            return $url;
        }
    }

    if (defined('MP_FRONTEND_URL') && trim((string) MP_FRONTEND_URL) !== '') {
        return rtrim(esc_url_raw(trim((string) MP_FRONTEND_URL)), '/');
    }

    $home = home_url('/');
    $host = strtolower((string) wp_parse_url($home, PHP_URL_HOST));
    $scheme = wp_parse_url($home, PHP_URL_SCHEME) ?: 'https';

    if ($host !== '' && strpos($host, 'api-') === 0) {
        return $scheme . '://' . substr($host, 4);
    }

    return rtrim($home, '/');
}

/**
 * Returns the public frontend login URL (opens AuthDrawer on login mode).
 */
function mp_site_get_frontend_login_url() {
    return mp_site_get_frontend_base_url() . '/?auth=login';
}
