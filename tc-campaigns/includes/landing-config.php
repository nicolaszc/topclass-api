<?php

if (!defined('ABSPATH')) {
    exit;
}

define('MP_CAMPAIGNS_LANDING_OPTION', 'mp_campaigns_landing_content');

/**
 * Curated FontAwesome solid icon keys supported by the frontend landing renderer.
 *
 * @return array<string, string>
 */
function mp_campaigns_get_landing_icon_choices() {
    return array(
        'user'        => 'Perfil / Usuario',
        'credit-card' => 'Pago / Tarjeta',
        'film'        => 'Video / Contenido',
        'bolt'        => 'Moods / Rayo',
        'bullhorn'    => 'Campañas / Altavoz',
        'dice'        => 'Aleatorio / Dado',
        'shield'      => 'Seguridad / Escudo',
        'chart-line'  => 'Crecimiento / Gráfico',
        'star'        => 'Destacado / Estrella',
        'qrcode'      => 'Código QR',
        'comments'    => 'Comentarios',
        'rocket'      => 'Lanzamiento / Cohete',
    );
}

/**
 * Returns default editable content for the unified activation & campaign landing.
 * Uses `{{sitio}}` placeholder so zero brand names are hardcoded.
 *
 * @return array<string, mixed>
 */
function mp_campaigns_get_default_landing_content() {
    return array(
        'heroTitle'           => '{{sitio}}: tu vitrina digital para brillar y ganar más',
        'heroSubtitle'        => 'Muestra tu trabajo, tus servicios y tus contenidos de manera profesional, directa y segura. Tú decides cómo presentarte, cuánto cobrar y cómo conectar con tus clientes sin intermediarios.',
        'heroCtaLogin'        => 'Edita tu perfil',
        'heroCtaActivate'     => 'Aceptar y activar mi perfil',
        'heroFormNoteActive'  => 'Tu cuenta ya está lista. Verifica tus datos e ingresa directo a tu panel para editar tu perfil.',
        'heroFormNotePending' => 'Preparamos tu perfil borrador (oculto al público). Crea tu contraseña y acepta para activarlo al instante.',

        'featuresTitle'       => 'Todo lo que necesitas para destacar',
        'featuresSubtitle'    => 'Tu perfil SEO, tus contenidos protegidos, pagos seguros y promoción automática en un solo lugar.',
        'featuresCtaLabel'    => 'Visita tu perfil',
        'features'            => array(
            array(
                'icon'        => 'user',
                'title'       => 'Perfil que seduce + SEO automático',
                'description' => 'Fotos, videos, horarios, mapa interactivo y posicionamiento en Google para que tus clientes siempre encuentren lo mejor de ti.',
                'fullWidth'   => false,
            ),
            array(
                'icon'        => 'credit-card',
                'title'       => 'Pagos directos con respaldo V°B°',
                'description' => 'Cobra servicios y contenido con Mercado Pago bajo confirmación simétrica y liquidaciones transparentes a tu cuenta.',
                'fullWidth'   => false,
            ),
            array(
                'icon'        => 'film',
                'title'       => 'Vende tu contenido protegido',
                'description' => 'Fotos y videos exclusivos con streaming firmado anti-descarga y marca de agua automática para cuidar tu material.',
                'fullWidth'   => false,
            ),
            array(
                'icon'        => 'bolt',
                'title'       => 'Moods 24h en portada y perfil',
                'description' => 'Publica historias en foto o video que se muestran arriba en el Home y directamente en el avatar circular de tu perfil.',
                'fullWidth'   => false,
            ),
            array(
                'icon'        => 'bullhorn',
                'title'       => 'Promoción automática en redes + QR',
                'description' => 'Publicaciones programadas en X y Telegram con tus fotos, links con seguimiento y tu código QR descargable sin costo extra.',
                'fullWidth'   => false,
            ),
            array(
                'icon'        => 'dice',
                'title'       => 'Posicionamiento justo + Prioridad Máxima opcional',
                'description' => 'El orden rota dinámicamente para dar visibilidad real a todas, eliminando viejos vicios de ranking. Si quieres acelerar aún más, puedes activar Prioridad Máxima en recomendados.',
                'fullWidth'   => true,
            ),
        ),

        'pricingTitle'        => 'Compara planes y beneficios',
        'pricingCards'        => array(
            array(
                'title'         => 'Otros sitios',
                'price'         => '+$150.000',
                'originalPrice' => '',
                'period'        => '/mes',
                'highlighted'   => false,
                'promoTitle'    => '',
                'promoPrice'    => '',
                'bullets'       => array(
                    'Planes caros',
                    'Pocas herramientas',
                    'Sin guía personalizada',
                    'Soporte limitado',
                ),
                'footnotes'     => array(),
                'ctaLabel'      => '',
                'ctaUrl'        => '',
                'transferInfo'  => '',
            ),
            array(
                'title'         => 'Competencia',
                'price'         => '+$200.000',
                'originalPrice' => '',
                'period'        => '/mes',
                'highlighted'   => false,
                'promoTitle'    => '',
                'promoPrice'    => '',
                'bullets'       => array(
                    'Comisiones ocultas',
                    'Restricciones en tu contenido',
                    'Perfiles poco personalizados',
                    'Sin comunidad real',
                ),
                'footnotes'     => array(),
                'ctaLabel'      => '',
                'ctaUrl'        => '',
                'transferInfo'  => '',
            ),
            array(
                'title'         => '{{sitio}}',
                'price'         => '$75.000',
                'originalPrice' => '$100.000',
                'period'        => '/mes',
                'highlighted'   => true,
                'promoTitle'    => 'Etapa de lanzamiento / Marcha blanca',
                'promoPrice'    => '$0 / mes',
                'bullets'       => array(
                    'Todo lo que necesitas para destacar',
                    'Soporte real y cercano',
                    'Sin comisiones ocultas',
                    'Comunidad activa y fanbase propia',
                ),
                'footnotes'     => array(
                    'Durante la marcha blanca el fee base es $0. Solo pagas si decides sumar impulsos opcionales como Prioridad Máxima o campañas pagadas.',
                    'Todo el detalle de cobros, adicionales y aplazamiento flexible vive en la pestaña Pago de tu perfil.',
                ),
                'ctaLabel'      => 'Activar / Ingresar ahora',
                'ctaUrl'        => '#landing-auth-card',
                'transferInfo'  => '',
            ),
        ),

        'comparisonTitle'     => 'Compara y elige',
        'colOtherLabel'       => 'Otros sitios',
        'colCompetitorLabel'  => 'Competencia',
        'colUsLabel'          => '{{sitio}}',
        'comparisonRows'      => array(
            array('label' => 'Planes accesibles / marcha blanca', 'sublabel' => '', 'badge' => '', 'other' => 'partial', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Venta de contenido protegido anti-descarga', 'sublabel' => '', 'badge' => 'Destacado', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Pago online + respaldo V°B°', 'sublabel' => '', 'badge' => 'Destacado', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Promoción automática en X / Telegram + QR', 'sublabel' => '', 'badge' => 'Destacado', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Moods 24h en Home y Perfil', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'SEO automático + per-vendor', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'partial', 'us' => 'yes'),
            array('label' => 'Control total', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'partial', 'us' => 'yes'),
            array('label' => 'Comunidad y fans', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Soporte cercano', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Talleres de capacitación', 'sublabel' => '(Edición de video, retoque fotográfico, maquillaje, etc.)', 'badge' => 'Destacado', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Apoyo en gestión de arriendos', 'sublabel' => '(Disponible al alcanzar suficiente volumen)', 'badge' => 'Destacado', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Comentarios con respuesta directa', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Posicionamiento aleatorio justo', 'sublabel' => '', 'badge' => 'Destacado', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
            array('label' => 'Prioridad Máxima opcional en recomendados', 'sublabel' => '', 'badge' => '', 'other' => 'no', 'competitor' => 'no', 'us' => 'yes'),
        ),

        'finalCtaTitle'       => '¿Lista para brillar y ganar más?',
        'finalCtaSubtitle'    => 'Tu vitrina digital está lista. Activa tu cuenta, personaliza tu perfil y comienza a crecer hoy mismo.',
        'finalCtaButtonLabel' => 'Ingresar / Activar ahora',
        'finalCtaButtonUrl'   => '#landing-auth-card',
    );
}

/**
 * Splits a newline-delimited textarea string into trimmed non-empty lines.
 *
 * @param mixed $raw Array or textarea string.
 * @return string[]
 */
function mp_campaigns_split_lines($raw) {
    if (is_array($raw)) {
        $items = array_map(function ($line) {
            return sanitize_text_field(trim((string) wp_unslash($line)));
        }, $raw);
        return array_values(array_filter($items, function ($v) { return $v !== ''; }));
    }

    $text  = str_replace(array("\r\n", "\r"), "\n", (string) wp_unslash($raw));
    $lines = explode("\n", $text);
    $clean = array();
    foreach ($lines as $line) {
        $trimmed = sanitize_text_field(trim($line));
        if ($trimmed !== '') {
            $clean[] = $trimmed;
        }
    }
    return $clean;
}

/**
 * Sanitizes landing content posted from WP Admin.
 *
 * @param array<string, mixed> $raw Raw POST array.
 * @return array<string, mixed>
 */
function mp_campaigns_sanitize_landing_content($raw) {
    $defaults   = mp_campaigns_get_default_landing_content();
    $icon_keys  = array_keys(mp_campaigns_get_landing_icon_choices());
    $cell_vals  = array('yes', 'partial', 'no');

    $text_field = function ($key) use ($raw, $defaults) {
        if (!isset($raw[$key])) {
            return (string) $defaults[$key];
        }
        return sanitize_text_field(trim((string) wp_unslash($raw[$key])));
    };

    $textarea_field = function ($key) use ($raw, $defaults) {
        if (!isset($raw[$key])) {
            return (string) $defaults[$key];
        }
        return sanitize_textarea_field(trim((string) wp_unslash($raw[$key])));
    };

    $features = array();
    if (isset($raw['features']) && is_array($raw['features'])) {
        foreach ($raw['features'] as $row) {
            if (!is_array($row)) continue;
            $title = isset($row['title']) ? sanitize_text_field(trim((string) wp_unslash($row['title']))) : '';
            $desc  = isset($row['description']) ? sanitize_textarea_field(trim((string) wp_unslash($row['description']))) : '';
            if ($title === '' && $desc === '') continue;
            $icon = isset($row['icon']) ? sanitize_key((string) $row['icon']) : 'star';
            if (!in_array($icon, $icon_keys, true)) {
                $icon = 'star';
            }
            $features[] = array(
                'icon'        => $icon,
                'title'       => $title,
                'description' => $desc,
                'fullWidth'   => !empty($row['fullWidth']),
            );
        }
    } else {
        $features = $defaults['features'];
    }

    $pricing_cards = array();
    if (isset($raw['pricingCards']) && is_array($raw['pricingCards'])) {
        foreach ($raw['pricingCards'] as $row) {
            if (!is_array($row)) continue;
            $title = isset($row['title']) ? sanitize_text_field(trim((string) wp_unslash($row['title']))) : '';
            if ($title === '') continue;
            $cta_url_raw = isset($row['ctaUrl']) ? trim((string) wp_unslash($row['ctaUrl'])) : '';
            $cta_url     = (strpos($cta_url_raw, '#') === 0)
                ? sanitize_text_field($cta_url_raw)
                : esc_url_raw($cta_url_raw);

            $pricing_cards[] = array(
                'title'         => $title,
                'price'         => isset($row['price']) ? sanitize_text_field(trim((string) wp_unslash($row['price']))) : '',
                'originalPrice' => isset($row['originalPrice']) ? sanitize_text_field(trim((string) wp_unslash($row['originalPrice']))) : '',
                'period'        => isset($row['period']) ? sanitize_text_field(trim((string) wp_unslash($row['period']))) : '',
                'highlighted'   => !empty($row['highlighted']),
                'promoTitle'    => isset($row['promoTitle']) ? sanitize_text_field(trim((string) wp_unslash($row['promoTitle']))) : '',
                'promoPrice'    => isset($row['promoPrice']) ? sanitize_text_field(trim((string) wp_unslash($row['promoPrice']))) : '',
                'bullets'       => isset($row['bullets']) ? mp_campaigns_split_lines($row['bullets']) : array(),
                'footnotes'     => isset($row['footnotes']) ? mp_campaigns_split_lines($row['footnotes']) : array(),
                'ctaLabel'      => isset($row['ctaLabel']) ? sanitize_text_field(trim((string) wp_unslash($row['ctaLabel']))) : '',
                'ctaUrl'        => $cta_url,
                'transferInfo'  => isset($row['transferInfo']) ? sanitize_textarea_field(trim((string) wp_unslash($row['transferInfo']))) : '',
            );
        }
    } else {
        $pricing_cards = $defaults['pricingCards'];
    }

    $comparison_rows = array();
    if (isset($raw['comparisonRows']) && is_array($raw['comparisonRows'])) {
        foreach ($raw['comparisonRows'] as $row) {
            if (!is_array($row)) continue;
            $label = isset($row['label']) ? sanitize_text_field(trim((string) wp_unslash($row['label']))) : '';
            if ($label === '') continue;
            $pick = function ($k) use ($row, $cell_vals) {
                $v = isset($row[$k]) ? sanitize_key((string) $row[$k]) : 'no';
                return in_array($v, $cell_vals, true) ? $v : 'no';
            };
            $comparison_rows[] = array(
                'label'      => $label,
                'sublabel'   => isset($row['sublabel']) ? sanitize_text_field(trim((string) wp_unslash($row['sublabel']))) : '',
                'badge'      => isset($row['badge']) ? sanitize_text_field(trim((string) wp_unslash($row['badge']))) : '',
                'other'      => $pick('other'),
                'competitor' => $pick('competitor'),
                'us'         => $pick('us'),
            );
        }
    } else {
        $comparison_rows = $defaults['comparisonRows'];
    }

    $final_url_raw = isset($raw['finalCtaButtonUrl']) ? trim((string) wp_unslash($raw['finalCtaButtonUrl'])) : '#landing-auth-card';
    $final_url     = (strpos($final_url_raw, '#') === 0)
        ? sanitize_text_field($final_url_raw)
        : esc_url_raw($final_url_raw);

    return array(
        'heroTitle'           => $text_field('heroTitle'),
        'heroSubtitle'        => $textarea_field('heroSubtitle'),
        'heroCtaLogin'        => $text_field('heroCtaLogin'),
        'heroCtaActivate'     => $text_field('heroCtaActivate'),
        'heroFormNoteActive'  => $textarea_field('heroFormNoteActive'),
        'heroFormNotePending' => $textarea_field('heroFormNotePending'),
        'featuresTitle'       => $text_field('featuresTitle'),
        'featuresSubtitle'    => $textarea_field('featuresSubtitle'),
        'featuresCtaLabel'    => $text_field('featuresCtaLabel'),
        'features'            => $features,
        'pricingTitle'        => $text_field('pricingTitle'),
        'pricingCards'        => $pricing_cards,
        'comparisonTitle'     => $text_field('comparisonTitle'),
        'colOtherLabel'       => $text_field('colOtherLabel'),
        'colCompetitorLabel'  => $text_field('colCompetitorLabel'),
        'colUsLabel'          => $text_field('colUsLabel'),
        'comparisonRows'      => $comparison_rows,
        'finalCtaTitle'       => $text_field('finalCtaTitle'),
        'finalCtaSubtitle'    => $textarea_field('finalCtaSubtitle'),
        'finalCtaButtonLabel' => $text_field('finalCtaButtonLabel'),
        'finalCtaButtonUrl'   => $final_url !== '' ? $final_url : '#landing-auth-card',
    );
}

/**
 * Recursively replaces `{{sitio}}` placeholders with the active site brand label.
 */
function mp_campaigns_interpolate_brand_recursive($value, $brand_name) {
    if (is_string($value)) {
        return str_replace('{{sitio}}', $brand_name, $value);
    }
    if (is_array($value)) {
        $out = array();
        foreach ($value as $k => $v) {
            $out[$k] = mp_campaigns_interpolate_brand_recursive($v, $brand_name);
        }
        return $out;
    }
    return $value;
}

/**
 * Resolves the saved campaign landing content merged over defaults.
 *
 * @param bool $interpolate Replace `{{sitio}}` with the live site brand name.
 * @return array<string, mixed>
 */
function mp_campaigns_get_landing_content($interpolate = false) {
    $defaults = mp_campaigns_get_default_landing_content();
    $saved    = get_option(MP_CAMPAIGNS_LANDING_OPTION, array());
    $merged   = is_array($saved) ? array_merge($defaults, $saved) : $defaults;

    if ($interpolate) {
        $brand = '';
        if (function_exists('mp_site_get_saved_options') && function_exists('mp_site_get_config')) {
            $opts  = mp_site_get_saved_options();
            $cfg   = mp_site_get_config();
            $brand = trim((string) ($opts['branding']['brandText'] ?? ''));
            if ($brand === '') {
                $brand = trim((string) ($cfg['brand_name'] ?? ''));
            }
        }
        if ($brand === '') {
            $brand = trim((string) get_bloginfo('name'));
        }
        if ($brand === '') {
            $brand = 'Plataforma';
        }
        $merged = mp_campaigns_interpolate_brand_recursive($merged, $brand);
    }

    return $merged;
}
