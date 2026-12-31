# Manual Operativo — API WordPress Headless + VPS + AWS

Bloques listos para copiar y pegar (reutilizables para `api-dev`, `api-trans`, `api-girls` y futuros proyectos **Zervicorp**).

---

## Tarjeta de prueba — Mercado Pago (Sandbox)

- **Card:** `5416 7526 0258 2580`
- **Name:** `APRO`
- **CVV / CCV:** `123`
- **RUT (otro):** `123456789`

---

## 1. Diagnóstico rápido del VPS

```bash
echo "=== WEB SERVER ==="
systemctl is-active nginx apache2 2>/dev/null
ls -la /etc/nginx/sites-enabled/ /etc/apache2/sites-enabled/ 2>/dev/null

echo "=== /var/www ==="
ls -ld /var/www/*

echo "=== TOOLS ==="
php -v | head -n 1
which wp certbot mysql
ls -ld /var/www/trans.topclassclub.com /var/www/trans.topclassclub.com/html

echo "=== VHOST ACTUAL ==="
cat /etc/nginx/sites-available/trans.topclassclub.com* /etc/apache2/sites-available/trans.topclassclub.com* 2>/dev/null
```

### Verificar si el dominio llega al VPS local o a otro servidor (ej. Vercel)

```bash
SUB="api-dev.topclassclub.com"

echo "=== 1. INDEX.PHP ==="
ls -la "/var/www/$SUB/html/index.php"

echo "=== 2. SITES ENABLED ==="
ls -la /etc/nginx/sites-enabled/

echo "=== 3. PRUEBA DIRECTO AL NGINX LOCAL (sin DNS) ==="
curl -skI --resolve "$SUB:443:127.0.0.1" "https://$SUB/" | head -n 15

echo "=== 4. PRUEBA EXTERNA (con DNS) ==="
curl -sI "https://$SUB/" | head -n 15
```

> Si `#3` devuelve `302 Found → wp-admin/setup-config.php` pero `#4` devuelve `server: Vercel`, el VPS está bien y solo hay un registro DNS apuntando a Vercel.

---

## 2. Crear Virtual Host Nginx + Subdominio con Wildcard SSL

> Usá subdominios de **1 solo nivel** (`api-dev.topclassclub.com`, `api-trans.topclassclub.com`, `api-girls.topclassclub.com`). Los certificados wildcard (`*.topclassclub.com`) — tanto de Let's Encrypt como el SSL gratuito de Cloudflare — **no cubren 2 niveles** (como `dev.api.topclassclub.com`).

```bash
SUB="api-dev.topclassclub.com"

sudo mkdir -p "/var/www/$SUB/html"

sudo tee "/etc/nginx/sites-available/$SUB" > /dev/null <<EOF
server {
    server_name $SUB;
    root /var/www/$SUB/html/;

    index index.php index.html index.htm;

    client_max_body_size 128M;

    location / {
        try_files \$uri \$uri/ /index.php?\$args;
    }

    # --- BLOQUE CORS PARA ARCHIVOS DE VIDEO, MULTIMEDIA Y JSON ---
    location ~* \.(m3u8|ts|mp4|mpd|m4s|jpg|jpeg|png|webp|json)$ {
        add_header 'Access-Control-Allow-Origin' '*' always;
        add_header 'Access-Control-Allow-Methods' 'GET, OPTIONS' always;
        add_header 'Access-Control-Allow-Headers' 'Range, Content-Type, Authorization, X-Requested-With' always;
        add_header 'Access-Control-Expose-Headers' 'Content-Length, Content-Range' always;

        if (\$request_method = 'OPTIONS') {
            add_header 'Access-Control-Allow-Origin' '*';
            add_header 'Access-Control-Allow-Methods' 'GET, OPTIONS';
            add_header 'Access-Control-Allow-Headers' 'Range, Content-Type, Authorization, X-Requested-With';
            add_header 'Access-Control-Max-Age' 1728000;
            add_header 'Content-Type' 'text/plain charset=UTF-8';
            add_header 'Content-Length' 0;
            return 204;
        }

        try_files \$uri =404;
    }
    # -------------------------------------------------------------

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.ht {
        deny all;
    }

    listen 443 ssl; # managed by Certbot
    ssl_certificate /etc/letsencrypt/live/topclassclub.com-0001/fullchain.pem; # managed by Certbot
    ssl_certificate_key /etc/letsencrypt/live/topclassclub.com-0001/privkey.pem; # managed by Certbot
    include /etc/letsencrypt/options-ssl-nginx.conf; # managed by Certbot
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem; # managed by Certbot
}

server {
    listen 80;
    server_name $SUB;
    return 301 https://$SUB\$request_uri;
}
EOF

sudo ln -s "/etc/nginx/sites-available/$SUB" "/etc/nginx/sites-enabled/$SUB"
sudo nginx -t && sudo systemctl reload nginx
```

### Renombrar un subdominio / vhost existente (ej. `dev` → `api-dev`)

```bash
sudo mv /var/www/dev.topclassclub.com /var/www/api-dev.topclassclub.com

sudo rm -f /etc/nginx/sites-enabled/dev.topclassclub.com
sudo mv /etc/nginx/sites-available/dev.topclassclub.com /etc/nginx/sites-available/api-dev.topclassclub.com
sudo sed -i 's/dev\.topclassclub\.com/api-dev.topclassclub.com/g' /etc/nginx/sites-available/api-dev.topclassclub.com

sudo ln -s /etc/nginx/sites-available/api-dev.topclassclub.com /etc/nginx/sites-enabled/api-dev.topclassclub.com
sudo nginx -t && sudo systemctl reload nginx

curl -skI --resolve api-dev.topclassclub.com:443:127.0.0.1 https://api-dev.topclassclub.com/ | head -n 10
```

---

## 3. Crear DB MySQL + Descargar WordPress limpio + Permisos

```bash
DB_NAME="db_topclass_dev"
DB_USER="wp_dev_user"
DB_PASS="PON_AQUI_UNA_CLAVE_SEGURA"
SUB="api-dev.topclassclub.com"

sudo mysql -e "
CREATE DATABASE \`$DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
"

cd /tmp
curl -O https://wordpress.org/latest.tar.gz
tar -xzf latest.tar.gz
sudo cp -a /tmp/wordpress/. "/var/www/$SUB/html/"
rm -rf /tmp/wordpress /tmp/latest.tar.gz

OWNER=$(stat -c '%U:%G' /var/www/trans.topclassclub.com/html)
sudo chown -R "$OWNER" "/var/www/$SUB/html"
sudo find "/var/www/$SUB/html" -type d -exec chmod 755 {} \;
sudo find "/var/www/$SUB/html" -type f -exec chmod 644 {} \;
```

---

## 4. Renombrar DB, usuario DB, admin de WP (`tcc_users`) y Display Name

```bash
(
set -e

OLD_DB="wp_topclass_dev"
NEW_DB="db_topclass_dev"

OLD_DB_USER="wp_dev_user"
NEW_DB_USER="wp_dev_user"

NEW_WP_USER="wp_dev_user"
PREFIX="tcc_"

WP_CONFIG="/var/www/api-dev.topclassclub.com/html/wp-config.php"

sudo mysqldump "$OLD_DB" > /tmp/migrate_dev.sql
sudo mysql -e "CREATE DATABASE \`$NEW_DB\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql "$NEW_DB" < /tmp/migrate_dev.sql
rm -f /tmp/migrate_dev.sql

if [ "$NEW_DB_USER" != "$OLD_DB_USER" ]; then
  sudo mysql -e "RENAME USER '$OLD_DB_USER'@'localhost' TO '$NEW_DB_USER'@'localhost';"
fi
sudo mysql -e "
GRANT ALL PRIVILEGES ON \`$NEW_DB\`.* TO '$NEW_DB_USER'@'localhost';
FLUSH PRIVILEGES;
"

sudo sed -i "s/'$OLD_DB'/'$NEW_DB'/g" "$WP_CONFIG"
sudo sed -i "s/'$OLD_DB_USER'/'$NEW_DB_USER'/g" "$WP_CONFIG"
sudo mysql -e "UPDATE \`$NEW_DB\`.${PREFIX}users SET user_login = '$NEW_WP_USER', user_nicename = '$NEW_WP_USER' WHERE ID = 1;"
sudo mysql -e "DROP DATABASE \`$OLD_DB\`;"

sudo mysql -e "SHOW DATABASES LIKE '%topclass%'; SELECT ID, user_login, user_email FROM \`$NEW_DB\`.${PREFIX}users;"
curl -sI https://api-dev.topclassclub.com/ | head -n 5
)
```

### Cambiar `display_name` y `nickname` del admin (ID = 1)

```bash
NEW_DISPLAY="TopClass" && sudo mysql -e "
UPDATE db_topclass_dev.tcc_users SET display_name = '$NEW_DISPLAY' WHERE ID = 1;
UPDATE db_topclass_dev.tcc_usermeta SET meta_value = '$NEW_DISPLAY' WHERE user_id = 1 AND meta_key = 'nickname';
SELECT ID, user_login, display_name FROM db_topclass_dev.tcc_users WHERE ID = 1;
"
```

---

## 5. Checklist post-instalación en `wp-admin`

1. **Settings → Reading:** activar *"Discourage search engines from indexing this site"* (en `dev`).
2. **Settings → Permalinks:** elegir **Post name** (`/%postname%/`) — obligatorio para `/wp-json/`.
3. **Plugins:** activar **Site Config**, **AWS Media Manager**, **Providers Data** *(antes de importar ACF para que ya exista `card-thumb`)*.
4. **ACF → Tools → Import:** subir `tc-providers-data/assets/acf-exports/provider-profile.json`.
5. **WP Offload Media:** configurar bucket `tcc-s3-cdn` y CloudFront `cdn.topclassclub.com`.

---

## 6. Copiar plugins base entre instalaciones en el mismo VPS

```bash
(
set -e

SRC="/var/www/trans.topclassclub.com/html/wp-content/plugins"
DST="/var/www/api-dev.topclassclub.com/html/wp-content/plugins"

PLUGINS=(
  "amazon-s3-and-cloudfront"
  "amazon-s3-and-cloudfront-tweaks"
  "advanced-custom-fields-pro"
  "classic-editor"
  "contact-form-7"
  "quickwebp"
  "woocommerce"
  "woocommerce-mercadopago"
  "woocommerce-product-vendors"
  "wp-mail-smtp"
)

for p in "${PLUGINS[@]}"; do
  if [ -d "$SRC/$p" ]; then
    sudo rm -rf "$DST/$p"
    sudo cp -a "$SRC/$p" "$DST/$p"
    echo "Copied: $p"
  else
    echo "Missing in trans: $p"
  fi
done

sudo rm -rf "$DST/akismet" "$DST/hello.php"

OWNER=$(stat -c '%U:%G' "$(dirname "$(dirname "$DST")")")
sudo chown -R "$OWNER" "$DST"

ls -la "$DST"
)
```

> **No actualizar** `advanced-custom-fields-pro` ni `woocommerce-product-vendors` (licencias).

---

## 7. Constantes `MP_*` en `wp-config.php`

Editar con `sudo nano /var/www/<SUBDOMINIO>/html/wp-config.php` entre `/* Add any custom values... */` y `/* That's all, stop editing! */`:

```php
define('MP_SITE_BRAND_NAME', 'TopClass');
define('MP_SITE_SLUG', 'trans');
define('MP_SITE_LABEL', 'Trans');
define('MP_S3_ENV_PREFIX', 'dev/');
define('MP_API_NAMESPACE', 'mp/v1');
define('MP_CLOUDFRONT_DOMAIN', 'https://cdn.topclassclub.com');
define('MP_ENABLE_SECURE_STREAMING', false);
define('MP_MAX_UPLOAD_MB', 256);
// define('MP_SITE_ANALYTICS_ID', 'G-GDY39XBR13');
// define('MP_GOOGLE_MAPS_API_KEY', 'YOUR_KEY');
// define('MP_PREVIEW_API_TOKEN', 'YOUR_TOKEN');
```

| Constante | `api-trans.topclassclub.com` | `api-girls.topclassclub.com` |
| :--- | :--- | :--- |
| `MP_SITE_SLUG` | `'trans'` | `'girls'` |
| `MP_SITE_LABEL` | `'Trans'` | `'Girls'` |
| `MP_S3_ENV_PREFIX` | `''` | `''` |
| `MP_SITE_ANALYTICS_ID` | `'G-GDY39XBR13'` | `'G-1TW33ZWPRD'` |

### `AS3CF_SETTINGS` (WP Offload Media en `wp-config.php`)

*(Reemplazar por tus llaves IAM S3 — **NO** usar la llave `.pem` de CloudFront de `private_keys/`).*

```php
define('AS3CF_SETTINGS', serialize(array(
    'provider'               => 'aws',
    'access-key-id'          => 'TU_AWS_ACCESS_KEY_ID',
    'secret-access-key'      => 'TU_AWS_SECRET_ACCESS_KEY',
    'bucket'                 => 'tcc-s3-cdn',
    'region'                 => 'us-east-2',
    'copy-to-s3'             => true,
    'serve-from-s3'          => true,
    'delivery-provider'      => 'aws', // Confirmado contra tantan_wordpress_s3 en trans para servir https://cdn.topclassclub.com
    'enable-delivery-domain' => true,
    'delivery-domain'        => 'cdn.topclassclub.com',
    'enable-object-prefix'   => true,
    'use-yearmonth-folders'  => true,
    'object-versioning'      => false, // {slug}-{N}.webp ya garantiza URLs únicas y carpetas YYYY/MM/ planas
    'force-https'            => true,
    'remove-local-file'      => true,
)));
```

> **Importante:** **NO** definir `'object-prefix'` dentro de `AS3CF_SETTINGS` porque `AWS Media Manager` (`s3-upload-router.php`) lo inyecta dinámicamente como `{env}{site}/{public|private}/{slug}/`.
> **Nombres SEO y WebP:** `AWS Media Manager` renombra cada subida a `{slug}-{N}.webp` (tanto navegador como CLI `media_handle_sideload`) y genera `card-thumb` (`300×400`) en `.webp`, así `object-versioning => false` mantiene `YYYY/MM/` limpio y plano sin subcarpetas timestamp.

### Inspeccionar `tantan_wordpress_s3` en `trans` (sin exponer llaves en Git)

```bash
sudo mysql -e "SELECT option_value FROM topclasstrans.tct_options WHERE option_name='tantan_wordpress_s3'\G"
```

---

## 8. Llave SSH dedicada + GitHub Actions + Primer Push

### En tu Mac

```bash
VPS_IP="IP_DE_TU_VPS"
VPS_PORT="22"

ssh-keygen -t ed25519 -C "github-actions-topclass-api" -f ~/.ssh/github_topclass_api -N ""

echo "=== 1) VPS (~/.ssh/authorized_keys) ==="
cat ~/.ssh/github_topclass_api.pub

echo "=== 2) GITHUB SECRET: VPS_KNOWN_HOSTS ==="
ssh-keyscan -p "$VPS_PORT" "$VPS_IP"

echo "=== 3) GITHUB SECRET: VPS_SSH_KEY ==="
cat ~/.ssh/github_topclass_api
```

### En el VPS (como `root`)

```bash
mkdir -p ~/.ssh && chmod 700 ~/.ssh
echo "PEGA_AQUI_LA_LINEA_ssh-ed25519_DEL_PUNTO_1" >> ~/.ssh/authorized_keys
chmod 600 ~/.ssh/authorized_keys
```

### Los 5 Secrets en GitHub (*Settings → Secrets and variables → Actions*)

| Secret | Valor |
| :--- | :--- |
| `VPS_HOST` | **IP pública del VPS** (*no* el hostname) |
| `VPS_USER` | `root` (o usuario `deploy` cuando se cree) |
| `VPS_PORT` | `22` (o tu puerto SSH) |
| `VPS_KNOWN_HOSTS` | Salida de `ssh-keyscan` |
| `VPS_SSH_KEY` | Contenido completo de `~/.ssh/github_topclass_api` |

### Vincular remoto y primer push (en tu Mac)

```bash
cd "/Users/nicolaszakrzewicz/Local Sites/topclass-api"
git remote add origin https://github.com/TU_USUARIO/topclass-api.git
git push -u origin dev
```

---

## 9. AWS Lambda — Watermark Público + MediaConvert + Pillow

- **Env vars obligatorias en `topclass-public-watermark`:** `MEDIACONVERT_ENDPOINT`, `MEDIACONVERT_ROLE_ARN`.
- **Env var opcional (recomendada):** `CLOUDFRONT_DISTRIBUTION_ID` (ID de la distribución de `cdn.topclassclub.com`) + inline policy IAM `cloudfront:CreateInvalidation` sobre `arn:aws:cloudfront::937911240887:distribution/<ID>`, para purgar automáticamente cada imagen sellada y evitar que CloudFront cachee copias viejas sin watermark.
- **Timeout / Memoria:** `60 s` / `512 MB`.
- **IAM:** mismo rol que `topclass-video-processor` (o inline policy `iam:PassRole` para `MediaConvert_Default_Role`).
- **Triggers S3 (`s3:ObjectCreated:*`, sin `/` inicial):**
  - `topclass-public-watermark`: `dev/trans/public/`, `dev/girls/public/` (prod: `trans/public/`, `girls/public/`).
  - `topclass-video-processor`: `dev/trans/private/`, `dev/girls/private/` (prod: `trans/private/`, `girls/private/`).
- **Pillow Layer (`us-east-2`, solo en `topclass-public-watermark`):**
  - Python 3.12: `https://api.klayers.cloud/api/v2/p3.12/layers/latest/us-east-2/json`
  - Python 3.11: `https://api.klayers.cloud/api/v2/p3.11/layers/latest/us-east-2/json`
  - O ZIP propio local:

```bash
rm -rf /tmp/pillow-layer && mkdir -p /tmp/pillow-layer/python && \
pip3 install --platform manylinux2014_x86_64 --target=/tmp/pillow-layer/python --implementation cp --python-version 3.12 --only-binary=:all: Pillow && \
(cd /tmp/pillow-layer && zip -r ~/Desktop/pillow-layer.zip python)
```

---

## 10. URLs de verificación (`200 OK`)

- `https://api-dev.topclassclub.com/wp-json/mp/v1/site-config`
- `https://api-dev.topclassclub.com/wp-json/mp/v1/providers`
- `https://api-dev.topclassclub.com/wp-json/mp/v1/providers-media`

### Chequeo DB de `trans` (previo a migración CLI)

```bash
grep -E "DB_NAME|table_prefix" /var/www/trans.topclassclub.com/html/wp-config.php
sudo mysql -e "SELECT option_name FROM db_topclass_dev.tcc_options WHERE option_name IN ('tantan_wordpress_s3','as3cf_settings');"
```

---

## 11. Script CLI definitivo de migración de providers (`trans` → `api-dev`)

Se pega completo en el SSH del VPS: crea `/tmp/migrate_providers.php`, lo corre con `sudo -u www-data php` (evitando timeouts web) y permite elegir cuántos providers migrar en el argumento final (`3` para prueba, `50` para todos los 27). Incluye:

- Slug limpio derivado de `user_login` (escrito también en `user_nicename`) y correo `{slug.con.puntos}@topclassclub.com`.
- Vínculo completo con **WooCommerce Product Vendors**: término en `wcpv_product_vendors`, `vendor_data`, `_wcpv_admin_id`, `_wcpv_active_vendor`, `_wcpv_vendor_approval = 'yes'` y capacidad `publish_products`.
- Medios asignados a la modelo (`post_author = $dest_id` y meta `_wcpv_vendor = $vendor_term_id`) mediante `mp_media_set_upload_context($slug, 'public', $dest_id, $vendor_term_id)` + `['post_author' => $dest_id]` en `media_handle_sideload`, para que tanto la modelo como el admin los vean en su librería de Medios.
- Galería completa (sin recorte de 6 ítems).

> **Seguridad:** reemplaza `'TU_PASSWORD_DEV'` antes de ejecutar en el VPS; no guardes contraseñas reales en el repo.

```bash
cat <<'EOF' > /tmp/migrate_providers.php
<?php
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$limit        = isset($argv[1]) && is_numeric($argv[1]) ? max(1, (int) $argv[1]) : 3;
$default_pass = 'TU_PASSWORD_DEV';

$_SERVER['HTTP_HOST']   = 'api-dev.topclassclub.com';
$_SERVER['SERVER_NAME'] = 'api-dev.topclassclub.com';
$_SERVER['HTTPS']       = 'on';

require_once '/var/www/api-dev.topclassclub.com/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

wp_set_current_user(1);

$trans_cfg = file_get_contents('/var/www/trans.topclassclub.com/html/wp-config.php');
$extract = function ($const) use ($trans_cfg) {
    if (preg_match("/define\s*\(\s*['\"]" . preg_quote($const, '/') . "['\"]\s*,\s*['\"]([^'\"]*)['\"]\s*\)/", $trans_cfg, $m)) {
        return $m[1];
    }
    return '';
};

$src_db = new mysqli($extract('DB_HOST') ?: 'localhost', $extract('DB_USER'), $extract('DB_PASSWORD'), 'topclasstrans');
if ($src_db->connect_error) {
    fwrite(STDERR, "Error conectando a topclasstrans: {$src_db->connect_error}\n");
    exit(1);
}
$src_db->set_charset('utf8mb4');

$sql = "
    SELECT u.ID, u.user_login, u.user_nicename, u.user_email, u.display_name
    FROM tct_users u
    INNER JOIN tct_usermeta cap ON cap.user_id = u.ID AND cap.meta_key = 'tct_capabilities' AND cap.meta_value LIKE '%wc_product_vendors_admin_vendor%'
    INNER JOIN tct_usermeta img ON img.user_id = u.ID AND img.meta_key = 'vendor_image' AND img.meta_value != ''
    INNER JOIN tct_usermeta prc ON prc.user_id = u.ID AND prc.meta_key = 'vendor_price' AND prc.meta_value != ''
    INNER JOIN tct_usermeta dst ON dst.user_id = u.ID AND dst.meta_key = 'vendor_districts' AND dst.meta_value != ''
    INNER JOIN tct_usermeta gal ON gal.user_id = u.ID AND gal.meta_key = 'vendor_gallery' AND CAST(gal.meta_value AS UNSIGNED) > 0
    ORDER BY u.ID ASC
    LIMIT {$limit}
";
$res = $src_db->query($sql);
if (!$res || $res->num_rows === 0) {
    exit("No se encontraron proveedores completos en topclasstrans.\n");
}

function load_src_usermeta($db, $user_id) {
    $out = [];
    $q = $db->query("SELECT meta_key, meta_value FROM tct_usermeta WHERE user_id = " . (int) $user_id);
    while ($row = $q->fetch_assoc()) {
        $out[$row['meta_key']] = $row['meta_value'];
    }
    return $out;
}

function import_attachment_from_trans($db, $att_id, $slug, $owner_user_id = 0, $vendor_term_id = 0) {
    $att_id         = (int) $att_id;
    $owner_user_id  = (int) $owner_user_id;
    $vendor_term_id = (int) $vendor_term_id;
    if ($att_id <= 0) return 0;

    $rel = '';
    $q = $db->query("SELECT meta_value FROM tct_postmeta WHERE post_id = {$att_id} AND meta_key = '_wp_attached_file' LIMIT 1");
    if ($q && ($r = $q->fetch_assoc())) {
        $rel = ltrim((string) $r['meta_value'], '/');
    }

    $local_path = $rel !== '' ? '/var/www/trans.topclassclub.com/html/wp-content/uploads/' . $rel : '';
    $tmp_file   = '';
    $filename   = $rel !== '' ? basename($rel) : '';

    if ($local_path !== '' && file_exists($local_path)) {
        $tmp_file = wp_tempnam($filename);
        if (!copy($local_path, $tmp_file)) {
            @unlink($tmp_file);
            return 0;
        }
    } else {
        $url = '';
        $as3 = @$db->query("SELECT path FROM tct_as3cf_items WHERE source_id = {$att_id} LIMIT 1");
        if ($as3 && ($r = $as3->fetch_assoc()) && !empty($r['path'])) {
            $url = 'https://cdn.topclassclub.com/' . ltrim($r['path'], '/');
        }
        if ($url === '') {
            $gp = $db->query("SELECT guid FROM tct_posts WHERE ID = {$att_id} LIMIT 1");
            if ($gp && ($r = $gp->fetch_assoc())) {
                $url = (string) $r['guid'];
            }
        }
        if ($url === '') return 0;
        $filename   = basename(parse_url($url, PHP_URL_PATH) ?: ('media_' . $att_id . '.jpg'));
        $downloaded = download_url($url, 30);
        if (is_wp_error($downloaded)) {
            echo "   [WARN] No se pudo descargar {$url}: {$downloaded->get_error_message()}\n";
            return 0;
        }
        $tmp_file = $downloaded;
    }

    if (function_exists('mp_media_set_upload_context')) {
        mp_media_set_upload_context($slug, 'public', $owner_user_id, $vendor_term_id);
    }

    $post_data = $owner_user_id > 0 ? ['post_author' => $owner_user_id] : [];
    $new_id    = media_handle_sideload(['name' => $filename, 'tmp_name' => $tmp_file], 0, null, $post_data);

    if (function_exists('mp_media_clear_upload_context')) {
        mp_media_clear_upload_context();
    }

    if (is_wp_error($new_id)) {
        @unlink($tmp_file);
        echo "   [WARN] Error importando {$filename}: {$new_id->get_error_message()}\n";
        return 0;
    }

    if ($vendor_term_id > 0) {
        update_post_meta((int) $new_id, '_wcpv_vendor', $vendor_term_id);
    }

    return (int) $new_id;
}

$scalar_map = [
    'vendor_age'           => 'field_67ee236cb37b9',
    'vendor_country'       => 'field_67ee2394b37bc',
    'vendor_price'         => 'field_67e8a60db8bd4',
    'vendor_phone'         => 'field_67e8a5e9b8bd3',
    'vendor_schedule'      => 'field_67f469a77df67',
    'vendor_schedule_from' => 'field_67f469de7df68',
    'vendor_schedule_to'   => 'field_67f469e57df69',
    'vendor_availability'  => 'field_68190d193e71c',
    'vendor_description'   => 'field_67e8a69a42bd2',
    'vendor_height'        => 'field_67ee2377b37ba',
    'vendor_measures'      => 'field_67ee2381b37bb',
    'vendor_hair'          => 'field_67ee23c1b37bd',
    'vendor_breast'        => 'field_67ee2424b37be',
    'vendor_back'          => 'field_67ee2480b37bf',
    'vendor_dotation'      => 'field_689ceea181ec5',
    'vendor_residence'     => 'field_68904b3def761',
    'vendor_state'         => 'field_67e8a99d77680',
    'vendor_districts'     => 'field_67e9f8dcd78b7',
    'vendor_shows_map'     => 'field_688b9cde98c30',
    'vendor_google_map'    => 'field_67e8a6b142bd3',
    'vendor_twitter'       => 'field_688e9c58564a6',
    'vendor_instagram'     => 'field_688e9c7a564a7',
    'vendor_facebook'      => 'field_688e9c84564a8',
    'vendor_youtube'       => 'field_688e9c93564a9',
];

while ($u = $res->fetch_assoc()) {
    $src_id       = (int) $u['ID'];
    $meta         = load_src_usermeta($src_db, $src_id);
    $slug         = sanitize_title($u['user_login']);
    $email        = str_replace('-', '.', $slug) . '@topclassclub.com';
    $fname        = $meta['first_name'] ?? '';
    $lname        = $meta['last_name'] ?? '';
    $display_name = trim($fname . ' ' . $lname) ?: ($u['display_name'] ?: $u['user_login']);

    echo "\n=== Migrando: {$display_name} (slug={$slug}, email={$email}) ===\n";

    $existing = get_user_by('login', $u['user_login']);
    if ($existing) {
        $dest_id = (int) $existing->ID;
        wp_update_user([
            'ID'            => $dest_id,
            'user_nicename' => $slug,
            'user_email'    => $email,
            'display_name'  => $display_name,
        ]);
        echo " -> Usuario ya existente (ID {$dest_id})\n";
    } else {
        $dest_id = wp_insert_user([
            'user_login'    => $u['user_login'],
            'user_nicename' => $slug,
            'user_email'    => $email,
            'display_name'  => $display_name,
            'first_name'    => $fname,
            'last_name'     => $lname,
            'user_pass'     => $default_pass,
            'role'          => 'wc_product_vendors_admin_vendor',
        ]);
        if (is_wp_error($dest_id)) {
            echo " [ERROR] No se pudo crear usuario: {$dest_id->get_error_message()}\n";
            continue;
        }
        echo " -> Usuario creado (ID {$dest_id})\n";
    }

    // Permisos y vínculo completo con WooCommerce Product Vendors
    $wp_user = new WP_User($dest_id);
    $wp_user->add_cap('publish_products');
    update_user_meta($dest_id, '_wcpv_vendor_approval', 'yes');

    $vendor_term_id = 0;
    if (taxonomy_exists('wcpv_product_vendors')) {
        $term = get_term_by('slug', $slug, 'wcpv_product_vendors');
        if ($term && !is_wp_error($term)) {
            $vendor_term_id = (int) $term->term_id;
        } else {
            $inserted       = wp_insert_term($display_name, 'wcpv_product_vendors', ['slug' => $slug]);
            $vendor_term_id = !is_wp_error($inserted) ? (int) $inserted['term_id'] : 0;
        }

        if ($vendor_term_id > 0) {
            update_term_meta($vendor_term_id, 'vendor_data', [
                'description'          => '',
                'notes'                => '',
                'logo'                 => '',
                'profile'              => '',
                'email'                => $email,
                'admins'               => [$dest_id],
                'commission_type'      => 'percentage',
                'commission'           => '',
                'pass_shipping'        => 'yes',
                'taxes'                => 'pass-tax',
                'paypal'               => '',
                'timezone'             => 'America/Santiago',
                'enable_bookings'      => 'no',
                'per_product_shipping' => 'no',
                'instant_payout'       => 'no',
            ]);
            delete_term_meta($vendor_term_id, '_wcpv_admin_id');
            add_term_meta($vendor_term_id, '_wcpv_admin_id', $dest_id);
            update_user_meta($dest_id, '_wcpv_active_vendor', $vendor_term_id);
            echo " -> Vendor Woo vinculado (term_id={$vendor_term_id})\n";
        }
    }

    $user_key = 'user_' . $dest_id;

    foreach ($scalar_map as $old_key => $acf_field_key) {
        if (!isset($meta[$old_key]) || $meta[$old_key] === '') continue;
        update_field($acf_field_key, maybe_unserialize($meta[$old_key]), $user_key);
    }

    if (get_user_meta($dest_id, 'provider_image', true)) {
        echo " -> Media ya importada previamente, omitiendo subida.\n";
        continue;
    }

    $new_avatar = import_attachment_from_trans($src_db, $meta['vendor_image'] ?? 0, $slug, $dest_id, $vendor_term_id);
    if ($new_avatar) {
        update_field('field_688bac6914e0e', $new_avatar, $user_key);
        echo " -> [AVATAR] ID {$new_avatar} (author={$dest_id}, vendor={$vendor_term_id}) => " . wp_get_attachment_image_url($new_avatar, 'card-thumb') . "\n";
    }

    $gal_count = max(0, (int) ($meta['vendor_gallery'] ?? 0));
    $rows      = [];
    for ($i = 0; $i < $gal_count; $i++) {
        $type    = strtolower(trim((string) ($meta["vendor_gallery_{$i}_type"] ?? 'image')));
        $img_src = $meta["vendor_gallery_{$i}_image"] ?? 0;
        $vid_src = $meta["vendor_gallery_{$i}_video"] ?? '';

        $new_img = $img_src ? import_attachment_from_trans($src_db, $img_src, $slug, $dest_id, $vendor_term_id) : 0;
        $new_vid = '';
        if ($type === 'video' && is_numeric($vid_src) && (int) $vid_src > 0) {
            $new_vid = import_attachment_from_trans($src_db, (int) $vid_src, $slug, $dest_id, $vendor_term_id);
        } elseif ($type === 'video' && is_string($vid_src)) {
            $new_vid = $vid_src;
        }

        if ($new_img || $new_vid) {
            $rows[] = [
                'field_688e469ef3057' => $type === 'video' ? 'video' : 'image',
                'field_688e469ef3058' => $new_img ?: '',
                'field_688e469ef3059' => $new_vid ?: '',
            ];
            echo " -> [GALERÍA #{$i}] ({$type}) img={$new_img} (author={$dest_id}, vendor={$vendor_term_id})\n";
        }
    }

    if (!empty($rows)) {
        update_field('field_688e469df3056', $rows, $user_key);
    }
}

echo "\n=== MIGRACIÓN COMPLETADA ===\n";
EOF

# Prueba con 3 providers:
sudo -u www-data php /tmp/migrate_providers.php 3

# Migración completa (los 27 providers; salta los que ya tienen provider_image):
sudo -u www-data php /tmp/migrate_providers.php 50
```

---

## 12. Limpieza total (Flush / Reset de `api-dev`, S3 y CloudFront)

Borra de forma limpia todos los attachments (disparando el borrado en S3 vía WP Offload Media), todos los usuarios no-admin (`ID != 1`), todos los términos de `wcpv_product_vendors`, el contador secuencial `mp_media_counters` y el caché de WordPress. **Nunca borra al admin (`ID = 1`).**

```bash
cat <<'EOF' > /tmp/clean_dev_providers.php
<?php
if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$_SERVER['HTTP_HOST']   = 'api-dev.topclassclub.com';
$_SERVER['SERVER_NAME'] = 'api-dev.topclassclub.com';
$_SERVER['HTTPS']       = 'on';

require_once '/var/www/api-dev.topclassclub.com/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$attachments = get_posts([
    'post_type'      => 'attachment',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);
$del_att = 0;
foreach ($attachments as $att_id) {
    if (wp_delete_attachment((int) $att_id, true)) {
        $del_att++;
    }
}

$users = get_users([
    'exclude' => [1],
    'fields'  => 'ids',
]);
$del_usr = 0;
foreach ($users as $uid) {
    if (wp_delete_user((int) $uid)) {
        $del_usr++;
    }
}

$del_terms = 0;
if (taxonomy_exists('wcpv_product_vendors')) {
    $terms = get_terms([
        'taxonomy'   => 'wcpv_product_vendors',
        'hide_empty' => false,
        'fields'     => 'ids',
    ]);
    if (!is_wp_error($terms)) {
        foreach ($terms as $tid) {
            $res = wp_delete_term((int) $tid, 'wcpv_product_vendors');
            if ($res && !is_wp_error($res)) {
                $del_terms++;
            }
        }
    }
}

delete_option('mp_media_counters');
wp_cache_flush();

echo "FLUSH OK => attachments={$del_att}, users={$del_usr}, vendor_terms={$del_terms}, mp_media_counters=reset\n";
EOF

sudo -u www-data php /tmp/clean_dev_providers.php && rm -f /tmp/clean_dev_providers.php
```

### Checklist post-flush (S3 + CloudFront + caché local)
1. **S3 (`tcc-s3-cdn`):** confirma que `dev/trans/public/` esté vacío (si quedó alguna carpeta residual de pruebas manuales, bórrala desde la consola de S3).
2. **CloudFront (`cdn.topclassclub.com`):** si vas a volver a subir con los mismos nombres (`modelo-testing-1.webp`, etc.) y no tienes `CLOUDFRONT_DISTRIBUTION_ID` activo en la Lambda, crea una invalidación `/dev/*` en **CloudFront → Distributions → Invalidations** *(esperar a `Completed`, ~15s)*.
3. **Verificación real sin caché del navegador (en macOS):**
   ```bash
   # Headers reales en S3/CloudFront (dimensiones, watermarked, Cache hit/miss):
   curl -sI "https://cdn.topclassclub.com/dev/trans/public/SLUG/YYYY/MM/ARCHIVO.webp" | grep -iE "last-modified|x-amz-meta|x-cache|age|content-length"

   # Descargar y revisar dimensiones reales + abrir sin caché de Chrome:
   curl -s "https://cdn.topclassclub.com/dev/trans/public/SLUG/YYYY/MM/ARCHIVO.webp" -o /tmp/test.webp && sips -g pixelWidth -g pixelHeight /tmp/test.webp && open /tmp/test.webp
   ```
