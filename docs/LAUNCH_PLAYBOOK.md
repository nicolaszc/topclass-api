# Playbook de Lanzamiento — Golpe Inicial (Costo $0 · Esfuerzo Mínimo)

*Estrategia operativa para remover el mercado desde el Día 1 apoyándose exclusivamente en las herramientas ya implementadas en la plataforma.*

---

## 1. Diagnóstico de Punto de Partida

La plataforma ya no es un directorio plano: es un **ecosistema vertical completo (Media + Fintech + Growth Automation)** con ventajas técnicas difíciles de copiar en este rubro:

- Streaming HLS firmado anti-descarga + marca de agua automática.
- Pagos online con Mercado Pago + protección simétrica V°B° + retención (*float*) y liquidaciones cifradas.
- Billing mensual flexible (extras, cuotas, aplazamiento con multa simbólica y marcha blanca `$0`).
- Failover automático con snapshots JSON estáticos que apaga compras si hay mantenimiento o caída.
- Login único SSO + Admin Skin brandeado + placeholders SSO de 72h para mensajes.
- Motor automático de campañas en X / Telegram + QR descargable + SEO automatizado.

### Los únicos 2 riesgos reales de arranque (no son de código)
1. **Sensación de "local recién abierto"** los primeros 15 días si faltan Moods, ofertas `Sale` o contenido comprable.
2. **Inercia de las vendors** si activan su perfil pero no suben contenido ni comparten su link por falta de un incentivo concreto.

---

## 2. Las 5 Jugadas Combinadas

### Jugada 1 — Invitación con "FOMO Inverso"
- **Canales:** Telegram 1 a 1 (`Campañas → Invitaciones`) + landing `/activar-perfil`.
- **Qué ofreces (con fecha límite real):**
  - Perfil borrador ya creado y **oculto hasta que ella apruebe**.
  - **Marcha blanca a `$0/mes`** (fee base en `$0` en `tc-billing`).
  - **30 días de Prioridad Máxima en recomendados** (gratis durante lanzamiento).
  - **Rotación automática diaria en la cuenta oficial de X**.
- **Mensaje base sugerido:**
  > *Hola {{nombre}}, armamos tu vitrina VIP en borrador en {{sitio}} (está oculta, nadie la ve hasta que tú aceptes). Si la activas antes del domingo te dejamos marcha blanca a $0, 30 días de Prioridad Máxima en recomendados y rotación diaria automática en nuestra cuenta de X. Revisa y activa aquí 👉 {{link_activacion}}*
- **Esfuerzo tuyo:** 1 clic en `Campañas → Audiencia → Activar Prioridad Máxima`.

### Jugada 2 — El "Pacto del Bio-Swap / QR" (Tráfico viral gratis)
- **Condición simbólica del período `$0`:** pedirles que compartan su link o su **QR descargable** (`Promo / Redes`) en su estado de WhatsApp, bio de X o canal de Telegram.
- **Impacto estimado:** 25–30 vendors × 800 a 3.000 seguidores = **20.000 a 90.000 impresiones ultra-segmentadas** en la primera semana a costo `$0`.
- **Efecto red:** el visitante que entra por una modelo rebota por **Moods** (en Home y avatar del perfil) y **`RelatedProviders`**, descubriendo al resto del catálogo.

### Jugada 3 — "Efecto Ego / RT Automático" en X
- **Configuración única en `tc-campaigns`:**
  - 1 campaña permanente con **3 horarios peak** (`13:00`, `20:00`, `23:30`).
  - Secuencia rotativa: **Vendor → Vendor → Genérico**.
  - Posts de vendor: carrusel de 2–4 fotos + `{{x_handle}}` + `{{link_vendor}}` (con UTM) + hashtags.
  - Posts genéricos: píldoras de [`MARKETING_COPY.md`](MARKETING_COPY.md) atacando los dolores de la competencia (contenido protegido, pagos V°B°, sin trucos de ranking).
- **Por qué se multiplica solo:** al etiquetar su `@x_handle` en una pieza visual impecable, la vendor hace **Repost / Like por ego y ventas**, amplificando el alcance todos los días sin trabajo manual.
- *Cuota gratuita X API:* 500 posts/mes (~16/día) — suficiente para 3–4 publicaciones diarias.

### Jugada 4 — "Gancho de Caja Rápida" (Contenido impulso `$3.990`–`$5.990`)
- **Acción:** a las primeras 10 vendors activas, invítalas usando **`{{link_panel}}`** (acceso SSO 72h en 1 clic) a subir **1 solo video o pack corto** a precio impulso.
- **Triple beneficio:**
  1. Superas rápido el umbral de `HomeTabs` (`5` contenidos) y el sitio se ve vivo.
  2. Se producen las primeras ventas reales → se crean cuentas automáticas de **customers reales** en tu base.
  3. Cuando le transfieras su primera liquidación (`tc-payouts`) por un video vendido mientras dormía, **se convierte en tu mejor embajadora boca a boca** frente a otras modelos.

### Jugada 5 — Estatus "Fundadora" (Exclusividad > Descuento)
- En vez de regalar valor sin narrativa, posiciona a las primeras 20–25 activas como **Fundadoras** (usando `rank` / ícono destacado o una categoría `fundadora` desde `Plataforma → Configuración`).
- La percepción de estatus y diferenciación pesa mucho más que un descuento y genera urgencia en quienes llegan después.

---

## 3. Plan Operativo Día 0 – Día 14

| Momento | Acción concreta | Plugin / Pantalla |
| --- | --- | --- |
| **Día 0** | Cargar constantes en `wp-config.php`, activar cron VPS cada 5 min y verificar `wp-login.php` brandeado / SSO. | VPS + `Plataforma → Configuración` |
| **Día 0** | Revisar textos de la landing en CMS y confirmar marcha blanca `$0`. | `Campañas → Landing Campaña` + `Cobros Vendors` |
| **Día 1–2** | Enviar invitaciones 1 a 1 por Telegram a las sembradas (`FOMO Inverso`). | `Campañas → Invitaciones (1 a 1)` |
| **Día 2–3** | Activar **Prioridad Máxima** (30 días gratis) y categoría/rank **Fundadora** a las primeras activas. | `Campañas → Audiencia` + Perfil |
| **Día 3** | Encender la campaña rotativa de 3 slots diarios en X (y canal Telegram si aplica). | `Campañas → Campañas` |
| **Día 4–7** | Empujar subida del 1° contenido impulso (`$3.990`–`$5.990`) usando `{{link_panel}}` y recordar el **Pacto QR / Bio-Swap**. | `Mensajes` + `Invitaciones` |
| **Día 8–14** | Celebrar primera liquidación real (`tc-payouts`) con mensaje de éxito e iniciar invitación a nuevas modelos mostrando prueba social. | `Plataforma → Liquidaciones` |

---

## 4. Referencia Rápida — Credenciales `wp-config.php` y Cron VPS

```php
// Frontend URL
define('MP_FRONTEND_URL', 'https://dev.topclassclub.com');

// X (Twitter) API OAuth 2.0 PKCE (recomendado para apps creadas desde dic 2026)
// Callback URI en X Developer Portal:
// https://api-dev.topclassclub.com/wp-admin/admin-post.php?action=mp_campaigns_x_oauth_callback
define('MP_X_CLIENT_ID', 'TU_CLIENT_ID');
define('MP_X_CLIENT_SECRET', 'TU_CLIENT_SECRET');
// (Opcional) Si tu app es antigua y aún usa OAuth 1.0a, se mantienen MP_X_API_KEY / MP_X_API_SECRET / MP_X_ACCESS_TOKEN / MP_X_ACCESS_SECRET.

// Telegram Canal Propio (Campañas)
define('MP_TG_CHANNEL_BOT_TOKEN', 'TU_BOT_TOKEN');
define('MP_TG_CHANNEL_ID', '@tu_canal');

// Alertas Push Admin (opcional, puede usar el mismo bot)
define('MP_ALERT_TELEGRAM_BOT_TOKEN', 'TU_BOT_TOKEN');
define('MP_ALERT_TELEGRAM_CHAT_ID', 'TU_CHAT_ID');

// Mercado Pago Billing Vendors (validar webhook /wp-json/mp/v1/billing/mp-webhook)
// define('MP_BILLING_ACCESS_TOKEN', 'APP_USR-...');

// Payouts & Hub Sync
define('MP_PAYOUTS_ENCRYPTION_KEY', 'CLAVE_LARGA_ALEATORIA_32_CHARS');
define('MP_HUB_SYNC_SECRET', 'OTRA_CLAVE_LARGA_ALEATORIA_32_CHARS');
```

**Cron del VPS (`crontab -e`)** para que X/Telegram/cobros corran a la hora exacta aunque nadie visite el admin:
```bash
*/5 * * * * curl -s https://api-dev.topclassclub.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

*(En producción, apuntar al dominio `api-*.topclassclub.com` correspondiente).*
