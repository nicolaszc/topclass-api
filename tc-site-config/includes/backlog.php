<?php

if (!defined('ABSPATH')) {
    exit;
}

define('MP_SITE_BACKLOG_OPTION', 'mp_site_backlog_items');
define('MP_SITE_BACKLOG_SEEDED_OPTION', 'mp_site_backlog_seeded');

/**
 * Allowed backlog task statuses.
 *
 * @return array<string, string>
 */
function mp_site_get_backlog_statuses() {
    return array(
        'TODO'  => 'TODO',
        'DOING' => 'DOING',
        'DONE'  => 'DONE',
    );
}

/**
 * Returns the initial backlog seed covering pending platform work and strategic ideas.
 *
 * @return array<int, array<string, string>>
 */
function mp_site_get_initial_backlog_seed() {
    return array(
        array(
            'id'            => 'seed-backlog-crud-wa-review',
            'title'         => 'API CRUD de Backlog + estado REVIEW + aviso WhatsApp agrupado',
            'description'   => 'Exponer endpoint REST privado /wp-json/mp/v1/backlog (GET/POST/PATCH/DELETE con secret header) para que Finn gestione tareas directamente. Sumar estado REVIEW + notas de revisión y disparar notificación por WhatsApp (CallMeBot / mp_site_send_admin_alert) con la tarea o el listado consolidado cuando varias pasan a REVIEW.',
            'status'        => 'TODO',
            'estimatedTime' => '2-3h',
            'estimatedDate' => '2027-01-01',
        ),
        array(
            'id'            => 'seed-progressive-takeover-ai',
            'title'         => 'Takeover Progresivo + Comparativa + Asistente Virtual IA (<=3 resultados)',
            'description'   => 'A medida que el usuario filtra y bajan los resultados, las cards crecen de forma progresiva y animada mostrando más datos del perfil según cortes configurables en admin (cantidad de tramos, umbrales y campos visibles por tramo). Al llegar a <=3 resultados, se dispara un takeover dramático a pantalla completa con: (1) cards expandidas con información detallada, (2) tabla comparativa estilo planes SaaS marcando atributos de cada opción, y (3) asistente virtual tipo chat (no humanizado, tono cercano y empático) que recomienda sin forzar la decisión y guía a la conversión final (compra, reserva o contacto). Impacto diferencial especialmente en Zervired.',
            'status'        => 'TODO',
            'estimatedTime' => '3-5d',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-static-json-failover',
            'title'         => 'Snapshots JSON Estáticos + Failover Automático (apagado de compras)',
            'description'   => 'Generar archivos JSON estáticos (cron + al guardar + botón manual) en /wp-content/uploads/mp-snapshots/*.json (con URL base opcional para S3/CDN). Si la API REST falla o hace timeout, el frontend conmuta automáticamente a los JSON estáticos y desactiva carrito/checkout/compras manteniendo catálogo y WhatsApp activos.',
            'status'        => 'TODO',
            'estimatedTime' => '4-6h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-home-tabs-threshold',
            'title'         => 'Condición de aparición de Tabs del Home por mínimo de contenidos',
            'description'   => 'Agregar campo configurable en Plataforma -> Configuración (ej. 5, 10, 15) y stats.contentCount en /site-config para mostrar HomeTabs únicamente cuando exista suficiente contenido para llenar una fila completa.',
            'status'        => 'TODO',
            'estimatedTime' => '1-2h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-related-profiles-freemium',
            'title'         => 'Related Profiles inteligente + Prioridad Máxima (Freemium)',
            'description'   => 'Checkbox de Prioridad Máxima en Campañas -> Audiencia (con opción de cargo adicional en tc-billing durante marcha blanca con fee base $0). Selección de 7 perfiles: 1) prioridad máxima aleatoria, 2) afinidad por comuna, categorías y banda de precio mezclada al azar, 3) relleno aleatorio.',
            'status'        => 'TODO',
            'estimatedTime' => '3-4h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-profile-moods-avatar',
            'title'         => 'Vincular Moods al avatar circular del Perfil',
            'description'   => 'Cuando la vendor tenga moods activos, mostrar el indicador visual en el avatar circular de ProviderProfile.tsx y abrir MoodViewerModal directamente en su historia al hacer clic.',
            'status'        => 'TODO',
            'estimatedTime' => '1-2h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-channel-credentials',
            'title'         => 'Permisos y credenciales por canal (X, Telegram, Mercado Pago, Rol Socio)',
            'description'   => 'Configurar app X API OAuth 1.0a (Read and write + flag contenido sensible + MP_X_*), bot/canal de Telegram (MP_TG_CHANNEL_*), validar webhook Mercado Pago (MP_BILLING_ACCESS_TOKEN) y crear rol Socio/Colaborador con capacidades granulares mp_manage_*.',
            'status'        => 'TODO',
            'estimatedTime' => '2-3h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-qa-migration-prod',
            'title'         => 'QA Global Pre-Producción + Migración girls + Deploy Producción & Cloudflare DNS',
            'description'   => 'Ejecutar checklist completo de pruebas (incluyendo compra/reproducción de contenido privado), levantar instancias api-trans/api-girls, migrar catálogo legacy, activar deploy-prod.yml y mover DNS a Cloudflare.',
            'status'        => 'TODO',
            'estimatedTime' => '2-3d',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-cloudfront-pem-watermark',
            'title'         => 'Centralizar clave CloudFront (/etc/mp-keys/) y config compartida de watermark',
            'description'   => 'Mover clave privada .pem a /etc/mp-keys/cloudfront-private.pem (root:www-data, chmod 640) y centralizar tamaño/posición/opacidad de watermark en capa compartida Lambda o watermark-config.json.',
            'status'        => 'TODO',
            'estimatedTime' => '2-3h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-ssh-deploy-user',
            'title'         => 'Usuario SSH deploy no-root en VPS',
            'description'   => 'Crear usuario dedicado sin privilegios root para los deploys de GitHub Actions y restringir permisos únicamente a los directorios de plugins.',
            'status'        => 'TODO',
            'estimatedTime' => '1h',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-tc-pricing',
            'title'         => 'Módulo tc-pricing (Dynamic Pricing para Zervired)',
            'description'   => 'Módulo opcional e independiente de precios dinámicos por demanda/horario/ubicación para verticales que lo requieran (desactivado en TopClass).',
            'status'        => 'TODO',
            'estimatedTime' => '2-4d',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-hub-sync-sso-subs',
            'title'         => 'Hub / Club Sync (tc-hub-sync) + SSO entre subdominios + Suscripciones Club',
            'description'   => 'Sincronización inicial y hooks de usuarios hacia BuddyPress Club, SSO transversal en .topclassclub.com y módulo propio de membresía/suscripción de bajo costo.',
            'status'        => 'TODO',
            'estimatedTime' => '3-5d',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-replace-acf-wcpv',
            'title'         => 'Reemplazar ACF Pro y WCPV por meta nativa + roles/capacidades propias',
            'description'   => 'Migrar campos de perfil a UI nativa sobre user_meta (manteniendo claves provider_*) y sustituir WooCommerce Product Vendors por taxonomía/roles propios (Woo estrictamente como pasarela).',
            'status'        => 'TODO',
            'estimatedTime' => '4-6d',
            'estimatedDate' => '',
        ),
        array(
            'id'            => 'seed-whitelabel-capacitor',
            'title'         => 'Consolidación white-label Zervicorp + App móvil Capacitor (iOS/Android)',
            'description'   => 'Consolidar repos universales api + client listos para desplegar nuevos proyectos rápidamente e integrar wrapper móvil con Capacitor.',
            'status'        => 'TODO',
            'estimatedTime' => '5-7d',
            'estimatedDate' => '',
        ),
    );
}

/**
 * Sanitizes backlog repeater rows.
 *
 * @param mixed $raw Raw POST array.
 * @return array<int, array<string, string>>
 */
function mp_site_sanitize_backlog_items($raw) {
    if (!is_array($raw)) {
        return array();
    }

    $allowed_statuses = array('TODO', 'DOING', 'DONE');
    $result           = array();

    foreach ($raw as $row) {
        if (!is_array($row)) {
            continue;
        }

        $title = isset($row['title']) ? sanitize_text_field(trim((string) wp_unslash($row['title']))) : '';
        $desc  = isset($row['description']) ? sanitize_textarea_field(trim((string) wp_unslash($row['description']))) : '';

        if ($title === '' && $desc === '') {
            continue;
        }

        $id_raw = isset($row['id']) ? (string) wp_unslash($row['id']) : '';
        $id     = sanitize_key($id_raw);
        if ($id === '') {
            $id = 'bl-' . substr(md5($title . microtime(true) . wp_rand()), 0, 10);
        }

        $status_raw = isset($row['status']) ? strtoupper(trim((string) wp_unslash($row['status']))) : 'TODO';
        $status     = in_array($status_raw, $allowed_statuses, true) ? $status_raw : 'TODO';

        $est_time = isset($row['estimatedTime']) ? sanitize_text_field(trim((string) wp_unslash($row['estimatedTime']))) : '';
        $est_date = isset($row['estimatedDate']) ? trim((string) wp_unslash($row['estimatedDate'])) : '';
        if ($est_date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $est_date)) {
            $est_date = '';
        }

        $result[] = array(
            'id'            => $id,
            'title'         => $title,
            'description'   => $desc,
            'status'        => $status,
            'estimatedTime' => $est_time,
            'estimatedDate' => $est_date,
        );
    }

    return $result;
}

/**
 * Seeds the backlog option idempotently (merges missing seed IDs without overwriting edits).
 *
 * @param bool $merge When true, keeps existing rows and appends missing seed rows.
 * @return int Number of newly added rows.
 */
function mp_site_seed_backlog($merge = true) {
    $seed     = mp_site_get_initial_backlog_seed();
    $existing = get_option(MP_SITE_BACKLOG_OPTION, array());
    if (!is_array($existing)) {
        $existing = array();
    }

    if (!$merge || empty($existing)) {
        update_option(MP_SITE_BACKLOG_OPTION, $seed, false);
        update_option(MP_SITE_BACKLOG_SEEDED_OPTION, '1', false);
        return count($seed);
    }

    $seen_ids = array();
    foreach ($existing as $item) {
        if (!empty($item['id'])) {
            $seen_ids[(string) $item['id']] = true;
        }
    }

    $added = 0;
    foreach ($seed as $row) {
        if (!isset($seen_ids[$row['id']])) {
            $existing[] = $row;
            $added++;
        }
    }

    update_option(MP_SITE_BACKLOG_OPTION, $existing, false);
    update_option(MP_SITE_BACKLOG_SEEDED_OPTION, '1', false);

    return $added;
}

/**
 * Returns saved backlog tasks (auto-seeding once on first read).
 *
 * @return array<int, array<string, string>>
 */
function mp_site_get_backlog_items() {
    $seeded = get_option(MP_SITE_BACKLOG_SEEDED_OPTION, '');
    if ($seeded !== '1') {
        mp_site_seed_backlog(true);
    }

    $items = get_option(MP_SITE_BACKLOG_OPTION, array());
    if (!is_array($items)) {
        return array();
    }

    return array_values($items);
}

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('mp backlog seed', function () {
        $added = mp_site_seed_backlog(true);
        WP_CLI::success(sprintf('Backlog seed complete (%d new items added).', $added));
    });
}
