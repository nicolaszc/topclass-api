# Architecture — Zervicorp Modular Marketplace Platform

> Living document capturing the architectural decisions, conventions, and long-term design behind `topclass-api` and `topclass-client`.

---

## 1. Platform Overview

The platform is designed as a **white-label, modular marketplace & e-commerce engine** under the **Zervicorp** holding so the same codebase can power `topclassclub.com` (Trans & Girls), `zervired`, and future projects across Web, iOS, and Android.

- **Frontend (`topclass-client`):** Next.js App Router + Tailwind v4 + Capacitor (iOS/Android), deployed as a **single multi-domain Vercel project**.
- **Backend / API (`topclass-api`):** Modular headless **WordPress plugins** on a Hostinger VPS (Ubuntu + Nginx + PHP 8.3 FPM + MySQL). Zero dependency on any WordPress theme.
- **Media & CDN (AWS):** S3 (`tcc-s3-cdn`) + CloudFront (`cdn.topclassclub.com`) + Lambda + MediaConvert for public watermarking and protected HLS/CMAF streaming.

---

## 2. Repository & Plugin Tree

`deploy-dev.yml` only syncs plugin folders, so `docs/` stays versioned in Git without ever being deployed to the VPS.

```text
topclass-api/
├── .github/workflows/
│   ├── deploy-dev.yml               # push to dev -> api-dev.topclassclub.com
│   └── deploy-prod.yml              # (planned) PR merge to main -> api-trans + api-girls
├── docs/
│   ├── ARCHITECTURE.md              # This document
│   ├── ROADMAP.md                   # Milestones & backlog
│   └── MANUAL-CORTAPALOS.md         # Copy-paste VPS / WP / GitHub / AWS runbook
├── tc-site-config/                  # WP Name: "Site Config" (ACTIVE)
│   ├── site-config.php
│   └── includes/
│       ├── config.php               # Reads MP_* constants from wp-config.php
│       ├── helpers.php              # Phone normalize/format, ACF theme/branding readers, CORS, avatar
│       ├── wp-hardening.php         # Admin-only SVG, Maps key, app passwords, headless cleanup
│       ├── rest-api.php             # GET /site-config
│       └── dependencies.php         # Required plugins check (future master installer)
├── tc-aws-media-manager/            # WP Name: "AWS Media Manager" (ACTIVE)
│   ├── aws-media-manager.php
│   ├── includes/
│   │   ├── config.php
│   │   ├── image-sizes.php          # Registers card-thumb (300x400), drops extra WP sizes, max upload
│   │   ├── s3-upload-router.php     # Dynamic S3 prefix, CLI override, user-edit detection, video meta
│   │   ├── video-preview.php        # POST /video-preview callback + product metabox
│   │   └── secure-streaming.php     # (gated by MP_ENABLE_SECURE_STREAMING) CloudFront cookies & HLS
│   └── assets/
│       ├── js/s3-upload.js          # Flags Woo downloadable uploads as private
│       └── jobs_aws/                # Lambda scripts (public watermark, video processor, completion)
├── tc-providers-data/               # WP Name: "Providers Data" (ACTIVE)
│   ├── providers-data.php
│   ├── includes/
│   │   ├── config.php               # provider_* field map (+ vendor_* legacy fallback)
│   │   ├── helpers.php              # Safe ACF/user_meta reader, URL extractors, products splitter
│   │   ├── queries.php              # Deterministic provider & public/private media builders
│   │   ├── rest-api.php             # GET /providers, /providers-media (+ single item routes)
│   │   └── exporter.php             # Scaffold for flat JSON snapshot export (cron/S3)
│
│   # --- Planned Independent Modules ---
├── tc-comments/                     # (planned) WP Name: "Comments" (on-the-fly paginated + SWR cache)
├── tc-payments/                     # (planned) WP Name: "Payments" (Mercado Pago + webhook from woof.cl base)
├── tc-pricing/                      # (planned) WP Name: "Dynamic Pricing" (optional; e.g. Zervired)
├── tc-subscriptions/                # (planned) WP Name: "Subscriptions" (low-cost Club membership)
└── tc-hub-sync/                     # (planned) WP Name: "Hub Sync" (BuddyPress communities + cross-site SSO)
```

---

## 3. Naming & Coding Conventions

- **Repo folders:** Keep brand-prefix during transition (`tc-*`, `topclass-api`, `topclass-client`). Target end-state: universal `api` and `client` repos.
- **WordPress `Plugin Name:` headers:** **No** `tc-` prefix and **no** brand names (e.g., `Site Config`, `AWS Media Manager`, `Providers Data`).
- **Author:** `Zervicorp`.
- **Internal identifiers:** Generic `mp_*` (functions/hooks/meta) and `MP_*` (`wp-config.php` constants). Never hardcode `topclass`, `trans`, `girls`, or `vendor` inside core plugin logic.
- **Canonical entity keys:** `provider_*` (e.g., `provider_image`, `provider_district`, `provider_gallery`). Legacy `vendor_*` keys are supported only as fallback in `legacy_field_map`.
- **Language:**
  - Code, file names, variables, comments, logs, and API error messages: **100% English**.
  - End-user UI labels (e.g., ACF labels for providers): **Spanish**, structured to support future i18n / English translation files.
- **Zero theme dependency:** All API/data/media logic lives in plugins. WordPress can run any default or empty theme.
- **Strict API typing:** Responses are normalized server-side (`phone` digits + `phoneFormatted`, `height` integer cm, nullable strings as `null` instead of `""`) so Next.js never re-parses raw WP/ACF quirks.

---

## 4. Data, Media & Caching Strategy

### Endpoint Strategy (Hybrid — Final Split Decided After Live Validation)

The final decision on which endpoints serve live REST responses vs. static JSON snapshots will be made once all endpoints are working end-to-end, weighing use case, performance, and immediacy (e.g. sales/payments and providers expecting newly uploaded photos/videos to appear immediately).

| Resource | Endpoint | Target Delivery | Notes |
| :--- | :--- | :--- | :--- |
| **Site Config** | `GET /wp-json/mp/v1/site-config` | HTTP cached (`300s`) / JSON snapshot | Drives dynamic logo (`brandText + iso + subBrandText`), theme tokens, CDN domain, analytics ID. |
| **Providers** | `GET /wp-json/mp/v1/providers` | Live or flat JSON (cron/webhook) | Needed globally (Home, predictive search, filters, sitemap). Deterministic order (`ID ASC`). |
| **Providers Media** | `GET /wp-json/mp/v1/providers-media` | Live or per-provider flat JSON (`/{id}.json`) | Split into `media.public` (gallery) and `media.private` (paid catalog metadata + public previews). |
| **Comments** | `GET /wp-json/mp/v1/comments` *(planned)* | On-the-fly per provider, paginated | Protected with short edge cache (`s-maxage=60, stale-while-revalidate=300`). |
| **Streaming** | `GET /wp-json/mp/v1/stream/{productId}/{type}` *(phase 2)* | Authenticated REST + CloudFront signed cookies | Owned by `tc-aws-media-manager`, never mixed into `providers-media`. |

### Emergency Failover & Per-Endpoint Source Switching

- **Hot JSON backups via cron:** Even for endpoints served live, generate periodic flat JSON snapshots in S3/CloudFront (or VPS) as an emergency backup.
- **Per-endpoint env vars in Vercel:** Configure each data source independently (e.g. live WP API URL vs. static S3 JSON snapshot URL) so traffic can be switched immediately during VPS downtime, maintenance, or traffic spikes.

### Public vs Private Media & Watermarking

- **Image sizes:** `tc-aws-media-manager` registers only **`card-thumb` (`300×400`, cropped)** and strips all other WP intermediate sizes (`medium`, `large`, `1536x1536`, etc.).
- **Watermark rule:**
  - `card-thumb` (`*-300x400.{jpg,jpeg,png,webp}`) → **NO watermark** (clean cards & gallery grid).
  - Original full-size image / public video → **Watermarked** (shown inside modal/lightbox).
  - Paid video previews (`*_preview.mp4`) → **Skipped** by public watermark Lambda.
- **S3 Folder Structure (`tcc-s3-cdn`):**
  - **Dev:** `dev/{site}/{public|private}/{slug}/{YYYY}/{MM}/{timestamp}/{file}`
  - **Prod:** `{site}/{public|private}/{slug}/{YYYY}/{MM}/{timestamp}/{file}`
  - **Temp:** `_wm_tmp/` (auto-cleaned by completion Lambda)
  - **Assets:** `assets-converter/{site}/watermark_{480|720|1280}.png`
- **Dynamic subdomain naming:** Always **1st-level subdomains** (`api-dev`, `api-trans`, `api-girls`) so wildcard SSL (`*.topclassclub.com`) works on both Let's Encrypt and Cloudflare Free.

---

## 5. Multi-Domain & Branch / Deploy Topology

- **Single frontend repo (`topclass-client`) on Vercel:**
  - Resolves API base URL dynamically from the request `host` header:
    - `dev.topclassclub.com` → `https://api-dev.topclassclub.com`
    - `trans.topclassclub.com` → `https://api-trans.topclassclub.com`
    - `girls.topclassclub.com` → `https://api-girls.topclassclub.com`
  - Fetches `site-config` to apply brand logo, colors, typography, and analytics automatically.
- **Single backend repo (`topclass-api`) on GitHub Actions:**
  - **Branch `dev`** → auto-deploys via `rsync` to `/var/www/api-dev.topclassclub.com/html/wp-content/plugins/`.
  - **PR + Merge to `main`** *(once prod instances exist)* → propagates the exact same code to both `api-trans.topclassclub.com` and `api-girls.topclassclub.com`.
- **Single WordPress instance per brand + 1 dev instance** (all sharing one VPS and one GitHub deploy SSH key).
- **Planned secret centralization:** Move CloudFront `.pem` private key to `/etc/mp-keys/cloudfront-private.pem` (`root:www-data`, `chmod 640`) outside `/var/www/` and reference from `wp-config.php`.

---

## 6. Cross-Site Hub Auth & User Sync (BuddyPress Club)

The root domain hosts the **BuddyPress Club** (forums, live streams, community features) with dedicated communities per brand store.

- **Providers:**
  - Created inside their brand store (`trans` or `girls`).
  - Replicated via hook (`tc-hub-sync`) to the Club and assigned **only to their own store's community** with scoped privileges.
  - No access to the sibling brand store or sibling community.
- **Customers:**
  - Created automatically during signup / purchase.
  - Replicated to the sibling store and the Club with access to **both communities**.
  - Club membership status supports pending/manual approval now, and automated paid status later via `tc-subscriptions` (target low-cost membership: ~\$5–\$10 USD/mo; launch free if needed).
- **Single Sign-On (SSO):** Shared cookie/token architecture across `.topclassclub.com` so logging in to a store authenticates the user in the Club.

---

## 7. Medium-Term Plugin Independence Strategy

Goal: keep **WooCommerce strictly as the payment/order framework** and gradually eliminate paid third-party plugin dependencies:

1. **ACF Pro → Native meta boxes / REST registration:** All profile fields already use clean `provider_*` user meta keys (`provider-profile.json` serves as the exact field spec), and `mp_providers_get_field()` already falls back directly to native `get_user_meta()`.
2. **WooCommerce Product Vendors → Native roles, capabilities & taxonomy:** `provider_role` and `provider_taxonomy` are already abstracted via constants (`MP_PROVIDER_ROLE`, `MP_PROVIDER_TAXONOMY`).
3. **`Site Config` as Master Installer:** Future evolution lets `Site Config` act as the single plugin activated on a fresh WP install, activating selected suite modules and bootstrapping default config/fields.
