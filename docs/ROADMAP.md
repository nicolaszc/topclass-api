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
- [ ] Re-upload updated `topclass-public-watermark.py` (with `-WxH` thumbnail skip) to AWS Lambda.

### Backend (`topclass-api` → `api-dev.topclassclub.com`)
- [x] `tc-site-config` (`Site Config`) — config, branding/logo, ACF theme reader, hardening, `/site-config`.
- [x] `tc-aws-media-manager` (`AWS Media Manager`) — `card-thumb` 300×400, S3 router, `/video-preview`, `secure-streaming` placeholder.
- [x] `tc-providers-data` (`Providers Data`) — `/providers`, `/providers-media` (`public` + `private`), strict typing, English polish.
- [x] Clean ACF JSON export (`tc-providers-data/assets/acf-exports/provider-profile.json`, `provider_*` keys, admin+provider rule, Spanish UI labels).
- [x] Activate the 3 plugins in `api-dev` & import `provider-profile.json`.
- [x] Configure WP Offload Media (`AS3CF_SETTINGS`) in `api-dev` (`tcc-s3-cdn` + `cdn.topclassclub.com`).
- [x] Initial CLI migration test (`3` providers from `trans` → `api-dev`) & live JSON verification of `/providers` and `/providers-media`.
- [ ] Fix `AS3CF_SETTINGS` `delivery-provider` key (compare against `trans`'s `tantan_wordpress_s3`) so media URLs return `https://cdn.topclassclub.com/...` instead of `https://tcc-s3-cdn.s3.us-east-2.amazonaws.com/...`.
- [ ] Upgrade CLI migration script (`wcpv_product_vendors` term + `vendor_data` + `_wcpv_active_vendor`, and `user_login` slug cleanup for renamed users like `angeles-cid` → `modelo-testing`) and migrate all 27 providers from `trans`.
- [ ] *(After live endpoints are validated)* Analyze live REST vs. static JSON per endpoint (freshness for uploads/sales vs. performance), wire `exporter.php` + cron JSON snapshots as emergency failover backups, and add per-endpoint source env vars in Vercel.
- [ ] Build `comments` endpoint (decide: standalone `tc-comments` plugin vs module) — on-the-fly, paginated, SWR HTTP cache.

### Frontend (`topclass-client` → `dev.topclassclub.com`)
- [ ] Bind `dev.topclassclub.com` in Vercel.
- [ ] Multi-domain API resolver (`headers().get('host')` → `api-dev` / `api-trans` / `api-girls`).
- [ ] Consume `site-config` (dynamic logo `brandText + iso + subBrandText`, theme tokens, analytics ID).
- [ ] Connect Home and Profile (`/modelo/[slug]`) to live `providers`, `providers-media`, and `comments`.
- [ ] Fix minor mobile hero/header layering detail noted at start of sprint.

---

## Hito 2 — Payments, Protected Content & Production

- [ ] `tc-payments` (`Payments`) — Mercado Pago integration + webhook endpoint (adapted from `woof.cl`).
- [ ] `tc-pricing` (`Dynamic Pricing`) — independent optional module (for `zervired`, disabled on TopClass).
- [ ] Enable `secure-streaming.php` inside `tc-aws-media-manager` (CloudFront signed cookies, HLS manifests, captions, order access check).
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
