# Roadmap — Milestones & Status

---

## Hito 1 — Home & Profile End-to-End in `dev` *(In Progress)*

### Infrastructure & AWS
- [x] Subdomain `api-dev.topclassclub.com` + Nginx vhost + wildcard SSL + CORS (incl. `.json`).
- [x] Clean WordPress installation (`db_topclass_dev`, prefix `tcc_`, `wp_dev_user`).
- [x] Base plugins copied and activated in `api-dev`.
- [x] Dedicated SSH deploy key + 5 GitHub Actions secrets configured.
- [x] `topclass-api` repo created (branch `dev`) with automated `deploy-dev.yml`.
- [x] S3 unified folder layout (`dev/{site}/{public|private}/` and `{site}/{public|private}/`).
- [x] `topclass-public-watermark.py` (Pillow images + simple MP4 MediaConvert + anti-loop + skip `-WxH` thumbnails + skip `*_preview.mp4`).
- [x] `delete-s3-original-file.py` updated for `public_watermark` + `dev/` preview routing.
- [x] `topclass-video-processor.py` guarded to private prefixes + multi-brand asset fallback.
- [x] Pillow Lambda layer attached and verified (photo + video).
- [x] `topclass-public-watermark.py` deployed with `-WxH` thumbnail skip, `alpha_composite` (no alpha cutout), `getbbox()` centering, proportional `1280×720`/`720×1280` fit, `15%` landscape / `20%` portrait watermark, high-res fallback (`watermark_1280.png`), and optional `CLOUDFRONT_DISTRIBUTION_ID` auto-invalidation.

### Backend (`topclass-api` → `api-dev.topclassclub.com`)
- [x] `tc-site-config` (`Site Config`) — config, branding/logo, ACF theme reader, hardening, `/site-config`.
- [x] `tc-aws-media-manager` (`AWS Media Manager`) — `card-thumb` 300×400, S3 router with pre-S3 modal resize (`1280×720`/`720×1280`), automatic `post_author` + `_wcpv_vendor` assignment for Admin/CLI uploads, `/video-preview`, `secure-streaming` placeholder.
- [x] `tc-providers-data` (`Providers Data`) — `/providers`, `/providers-media` (`public` + `private`), fast raw-meta gallery resolution (eliminated 85.5s ACF overhead / 504 timeout), `wp_kses()` description sanitizer, strict typing, English polish.
- [x] Clean ACF JSON export (`tc-providers-data/assets/acf-exports/provider-profile.json`, `provider_*` keys, admin+provider rule, Spanish UI labels).
- [x] Activate the 3 plugins in `api-dev` & import `provider-profile.json`.
- [x] Configure WP Offload Media (`AS3CF_SETTINGS`) in `api-dev` (`tcc-s3-cdn`, `delivery-provider => 'aws'`, serving `https://cdn.topclassclub.com/...`).
- [x] Initial CLI migration test (`3` providers) & live JSON verification of `/providers` and `/providers-media`.
- [x] Full CLI migration (`27` providers from `trans` → `api-dev`) with WCPV terms (`_wcpv_admin_id`, `_wcpv_active_vendor`, `_wcpv_vendor_approval`, `publish_products`), `user_login` slug cleanup, `post_author`, and `_wcpv_vendor` on attachments (visible in both Admin and provider Media Library).
- [ ] Review minor gallery vs. private-content video edge cases in `modelo-testing` when enabling private content tests.
- [x] Update WP Admin Products view tabs (`views_edit-product`): rename default `All` to `Contenido` showing content-only count (0 when no content exists), while `Published` shows combined content + active managed services count.
- [x] Streamlined WP Admin Product editor (`Contenidos & Servicios`) in `tc-aws-media-manager/includes/product-admin.php` (auto Virtual + Downloadable, 1 slot, Público/Privado selector synced with `is_private_content=1`).
- [x] Static JSON snapshot exporter (`tc-providers-data/includes/exporter.php`) + automatic failover in `topclass-client` (auto-disables cart/checkout/online purchase buttons while keeping catalog & WhatsApp live).
- [x] Build `comments` endpoint (`tc-comments`) — on-the-fly, paginated, SWR HTTP cache.

### Frontend (`topclass-client` → `dev.topclassclub.com`)
- [x] Bind `dev.topclassclub.com` in Vercel.
- [x] Multi-domain API resolver (`src/lib/api.ts` → `api-dev` / `api-trans` / `api-girls`).
- [x] Connect Home (`/`) to live `/wp-json/mp/v1/providers?view=card` with lightweight card payload & LCP/CLS polish.
- [x] Consume `site-config` (dynamic logo `brandText + iso + subBrandText`, theme tokens, typography, animations, analytics ID, SEO).
- [x] Connect Profile (`/modelo/[slug]`) to live `providers`, `providers-media`, and `comments`.
- [x] Fix bug and apply enhancement in `HomeTabs.tsx`, plus update `Dock.tsx`.
- [x] Fix minor mobile hero/header layering detail noted at start of sprint.

---

## Hito 2 — Payments, Protected Content & Production

- [x] `tc-commerce` — Mercado Pago checkout + webhook endpoint, customer auth/onboarding & symmetric V°B°/dispute flow.
- [x] `tc-messaging` — Reusable CPT message templates, hierarchical categories, dispatch logs & anti-duplicate guard.
- [x] `tc-billing` — Vendor fee billing, extras repeater, recurring installments, single-use deferral + fine, MP webhook & daily cron.
- [x] `tc-payouts` — Encrypted multi-country bank accounts, float/holding projection, single-V°B° release + dispute freeze, CSV payout batches.
- [x] `tc-campaigns` — Hidden pending vendor onboarding (`/activar-perfil`), paid opt-in (`/campana-optin`), X API v2 + Telegram channel scheduler, QR generator & 1-to-1 outreach queue.
- [x] Centralized & per-vendor SEO (`tc-site-config`, `tc-providers-data`, `src/lib/seo.ts`, dynamic `sitemap.ts` / `robots.ts`).
- [x] Admin Skin + Branded `wp-login.php` + Single-Point Login SSO (`AuthDrawer` → `/wp-login.php?action=mp_sso`, toggle to disable direct `wp-login.php`).
- [x] Interactive **`Backlog`** tab in `Plataforma → Configuración` with status filter (`TODO` / `DOING` / `DONE`), repeater rows & initial seed.
- [x] Home tabs minimum content threshold (`layout.homeTabsMinContent` + `stats.contentCount`), smart `RelatedProviders` with freemium **Prioridad Máxima** boost, and circular profile avatar linked to active Moods.
- [x] Marketing & advertising copy deck in [`docs/MARKETING_COPY.md`](MARKETING_COPY.md).
- [x] `tc-hub-sync` — Cross-site customer sync (sibling + BuddyPress root) and vendor BuddyPress group sync (cron + manual + Dry-Run mode).
- [ ] `tc-pricing` (`Dynamic Pricing`) — independent optional module (for `zervired`, disabled on TopClass).
- [x] Enable `secure-streaming.php` inside `tc-aws-media-manager` (CloudFront signed cookies, HLS manifests, captions, order access check).
- [ ] Centralize CloudFront `.pem` private key at `/etc/mp-keys/cloudfront-private.pem` (`root:www-data`, `chmod 640`).
- [ ] Centralize watermark size/position/opacity config into shared Lambda layer or `assets-converter/watermark-config.json`.
- [ ] Create `api-trans.topclassclub.com` and `api-girls.topclassclub.com` clean WP instances + `deploy-prod.yml` on branch `main`.
- [ ] Migrate full provider catalog & media from legacy `trans`/`girls` to new API instances; switch `trans`/`girls` DNS to Vercel.
- [ ] Migrate `topclassclub.com` DNS to Cloudflare when cutover is complete.
- [ ] Create dedicated non-root `deploy` SSH user on VPS.

---

## Hito 3 — Hub / Club, Subscriptions & White-Label Consolidation

- [ ] `tc-hub-sync` (`Hub Sync`) — bulk initial sync + user creation hooks to BuddyPress Club (scoped provider communities, dual-community customers).
- [ ] Cross-site SSO across `.topclassclub.com`.
- [ ] `tc-subscriptions` (`Subscriptions`) — custom low-cost Club membership module (replacing manual approval).
- [ ] Turn `tc-site-config` into master installer/bootstrapper (activates selected plugins + imports base config/fields).
- [ ] Replace ACF Pro fields with native WP user meta UI (using existing `provider_*` keys and `provider-profile.json` spec).
- [ ] Replace WooCommerce Product Vendors with native roles, capabilities, and taxonomy (Woo strictly as payment framework).
- [ ] Consolidate universal Zervicorp `api` + `client` repos (with Capacitor iOS/Android) ready to spin up new projects rapidly.
- [ ] Optional English translation file (`.po`/`.mo` or ACF i18n) for provider admin labels.

---

## Checklist de Prueba Global (QA Pre-Producción)

*Listado consolidado para validar en una sola pasada end-to-end todo lo desarrollado antes del lanzamiento / migración.*

### 0. Permisos y credenciales por canal (hacer justo antes de iniciar pruebas)
- [ ] **X (Twitter) API OAuth 2.0 PKCE:** definir `MP_X_CLIENT_ID` y `MP_X_CLIENT_SECRET` en `wp-config.php`, registrar Callback URI `https://api-dev.topclassclub.com/wp-admin/admin-post.php?action=mp_campaigns_x_oauth_callback`, pulsar **Conectar cuenta de X (OAuth 2.0)** en `Campañas` (scopes `tweet.read`, `tweet.write`, `users.read`, `media.write`, `offline.access`) y activar el flag de *contenido sensible* en la cuenta de X. *(Compatible también con apps antiguas OAuth 1.0a).*
- [ ] **Telegram (Canal propio / Outreach):** crear bot con `@BotFather`, agregarlo como admin del canal y configurar `MP_TG_CHANNEL_BOT_TOKEN` y `MP_TG_CHANNEL_ID` en `wp-config.php`.
- [ ] **Mercado Pago (Cobros Vendors):** validar `MP_BILLING_ACCESS_TOKEN` en `wp-config.php` y probar webhook `/wp-json/mp/v1/billing/mp-webhook`.
- [ ] **Rol Socio / Colaborador:** crear el rol y asignar las capacidades granulares (`mp_manage_messaging`, `mp_manage_billing`, `mp_manage_payouts`, `mp_manage_campaigns`, más `mp_view_platform_readonly` donde aplique).

### 1. Frontend & UX (`topclass-client`)
- [ ] Filtros en Desktop y Mobile + barra `ActiveFiltersBar`.
- [ ] Alineación de Header, Search, Tabs y grilla (`px-3` en mobile, sin padding lateral extra en desktop).
- [ ] Contenedor de **Moods** alineado y desplegando correctamente.
- [ ] Home: **Moods**, **Hero Banners**, categorías y carga liviana (`?view=card`).
- [ ] Perfil (`/modelo/[slug]`): galería pública (watermark en modal), contenido privado, comentarios alineados y **Related Providers (7 ítems)**.
- [ ] SEO automatizado: validar `SEO Global` en `Plataforma → Configuración`, override per-vendor en `Promo / Redes`, `canonical`, JSON-LD, `/sitemap.xml` dinámico (sin `pending`/ocultas) y `/robots.txt` (`noindex` en `dev.*`).
- [ ] Failover JSON estático: probar `Regenerar snapshots ahora`, `manifest.json` y que al activar `readMode` o simular caída se apaguen carrito/checkout/compra dejando catálogo y WhatsApp vivos.
- [ ] Umbral de `HomeTabs`, `RelatedProviders` inteligente (con checkbox **Prioridad Máxima** en `Campañas → Audiencia` y cobro opcional freemium) y click en avatar circular del perfil para abrir Moods.
- [ ] `tc-hub-sync`: validar pantalla `Plataforma → Sync Hub / BP` en modo **Dry-Run** (logs de registro/compra y sync manual de vendors); conectar URLs reales y `MP_HUB_SYNC_SECRET` cuando esté listo el sitio hermano y BuddyPress.

### 2. Checkout, Contenido Privado & V°B° (`tc-commerce` + `tc-aws-media-manager`)
- [ ] Compra de contenido privado vía Mercado Pago + creación automática de cuenta y cambio de clave.
- [ ] Desbloqueo y reproducción correcta de contenido privado post-pago.
- [ ] Compra de servicio presencial + flujo simétrico de V°B° / disputa con subida y descarga privada de evidencia.
- [ ] Login, registro y gestión de perfil de cliente desde el frontend.

### 3. Plataforma, SMTP, Salud & Alertas (`tc-site-config`)
- [ ] Menú **`Plataforma → Configuración`**: branding, colores, CSS/JS custom y Google Maps API Key.
- [ ] Configuración SMTP y envío real de **correo de prueba**.
- [ ] Health monitor y notificación de fallos de correo (`wp_mail_failed`).
- [ ] Alertas push al admin (Telegram / CallMeBot) y recordatorios de vencimientos de infraestructura.
- [ ] Ocultamiento de vendors (`hidden slugs`) — oculta del API público sin borrar el perfil.

### 4. Categorías, Moods & Banners (`tc-providers-data` + `tc-moods-banners`)
- [ ] Gestión de categorías de providers en WP Admin.
- [ ] Gestión de Moods y Hero Banners + columnas visibles en el listado de usuarios.
- [ ] Tabs de productos en WP Admin (`Contenido` vs `Publicados`).

### 5. Mensajería & Cobros Vendors (`tc-messaging` + `tc-billing`)
- [ ] Activación de **`Messaging & Templates`** y **`Vendor Billing`** en `api-dev`.
- [ ] CRUD de plantillas en **`Mensajes`**, categorías jerárquicas (`Pagos` / `Comunicaciones`), inserción de placeholders y vista **`Historial de envíos`**.
- [ ] **`Plataforma → Cobros Vendors`**: configuración global (fee CLP, días recordatorio, días aplazamiento, multa, plantillas, auto-email), 4 KPIs, filtros y tabla coloreada.
- [ ] Vista detalle por vendor: fecha primer pago, fee personalizado, **repeater** de costos adicionales, **cuotas recurrentes** (verificar traslado automático al siguiente ciclo), pago manual, envío Email y link WhatsApp prellenado con registro en log.
- [ ] Pestaña **`Pago`** en perfil de vendor: card desglosada, banner de aviso en WP Admin, botón **Pagar con Mercado Pago** (`MP_BILLING_ACCESS_TOKEN` en `wp-config.php`) + webhook `/wp-json/mp/v1/billing/mp-webhook`.
- [ ] Botón **Solicitar aplazamiento** (+N días): advertencia explícita, multa inmediata, máx. 1 vez por ciclo y retorno al día original el mes siguiente.
- [ ] Cron diario (`mp_billing_daily_check`): dispara recordatorio y aviso de cuenta vencida sin duplicar envíos.
- [ ] Permisos granulares (`mp_manage_messaging`, `mp_manage_billing`, `mp_manage_campaigns`) verificados para el futuro rol **Socio / Colaborador**.

### 6. Remesas & Liquidaciones Vendors (`tc-payouts`)
- [ ] Activación de **`Vendor Payouts`** en `api-dev` y verificación del menú **`Plataforma → Liquidaciones`**.
- [ ] Sincronización de ventas previas + ingreso automático al libro mayor (`mp_payout_ledger`) ante nuevas órdenes (`mp_commerce_order_paid`).
- [ ] Retención (*Float*) diferenciada contenido/servicio, proyección 7/15/30 días y transición automática a `eligible` vía cron diario.
- [ ] Escudo V°B°: servicios esperan confirmación o ventana de gracia; disputa congela el asiento automáticamente.
- [ ] Datos bancarios multi-país en pestaña **`Pago`** del perfil (cifrados AES-256, alerta admin/email y resguardo antifraude por cambio).
- [ ] Generación de lote con neteo opcional de deuda `tc-billing`, exportación CSV para pago masivo y marcado como transferido con aviso vía `tc-messaging`.
- [ ] Capacidad granular `mp_manage_payouts` verificada para el futuro rol **Socio / Colaborador**.

### 7. Campañas, Onboarding & Redes (`tc-campaigns`)
- [ ] Activación de **`Campaigns & Outreach`** en `api-dev` y verificación del menú **`Campañas`**.
- [ ] Flag **`Pendiente / Oculta`** oculta vendors en Home/Search/Perfil/Billing y **bloquea** su aparición en publicaciones públicas (solo permite envío directo 1 a 1).
- [ ] Selección masiva en tabla de Audiencia (pre-marcadas) para cambiar estado o asignar/quitar campañas.
- [ ] Pestaña **`Promo / Redes`** en perfil de vendor (galería promo, video MP4, `@X`, `@Telegram`, hashtags y descarga de QR automático).
- [ ] Plantillas en **`Mensajes`** con metabox **`Medios y Redes`** (solo texto / foto / galería 4 / video / QR / medios propios + placeholders sociales).
- [ ] Campaña programada en **X API v2** (y canal Telegram opcional): horarios dinámicos, rotación *Vendor* / *Genérico*, ciclos totales, alerta de fin de campaña y reportería.
- [ ] Campaña pagada con confirmación booleana (**Sí/No**) vía `/campana-optin` y carga automática al ciclo de `tc-billing`.
- [ ] Flujo landing **`/activar-perfil`** (aceptación explícita + cambio de clave + desocultamiento inmediato).
- [ ] CMS **`Campañas → Landing Campaña`** (textos únicos + repeaters de características, planes y tabla comparativa) + ambos modos en `/activar-perfil` y `/por-que-nosotros` (`?user=&password=&slug=` login precargado directo a perfil y `?token=` activación con cambio de clave → campos precargados → ingreso directo SSO).

---

## Backlog — Ideas por Madurar

*La gestión activa del backlog vive ahora en **`Plataforma → Configuración → Backlog`** (repeater editable con filtro `TODO` / `DOING` / `DONE`, tiempos/fechas estimadas y seed inicial incluyendo el concepto de Takeover Progresivo + Asistente Virtual IA al llegar a ≤3 resultados).*

- [x] Sistema de mensajería a los vendors (implementado en `tc-messaging` + `tc-campaigns`).
- [ ] Takeover progresivo de resultados + tabla comparativa + asistente virtual IA (≤3 resultados, con reglas configurables desde admin).
- [ ] API CRUD privada de **Backlog** (`/wp-json/mp/v1/backlog`) + estado **`REVIEW`** + notas de revisión + aviso por **WhatsApp** con la tarea o el conjunto de tareas listas para revisión en local.
