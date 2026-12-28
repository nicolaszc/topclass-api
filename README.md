# Marketplace Modular WordPress Plugins

Plugins modulares sin dependencia del theme, pensados para instalarse en cualquier instalación WordPress headless (dev, prod o nuevos proyectos).

## Plugins

| Carpeta | Nombre en WordPress | Responsabilidad |
| :--- | :--- | :--- |
| `tc-site-config` | **Site Config** | Configuración base por instancia (slug, prefijo S3, namespace REST, CORS, chequeo de plugins requeridos, endpoint base `/site-config`). |
| `tc-aws-media-manager` | **AWS Media Manager** | Tamaño `card-thumb` (`300x400`), ruteo dinámico de subidas a S3, metadata de video, callback `/video-preview`, scripts AWS Lambda y (pausado por flag) streaming seguro CloudFront/HLS. |
| `tc-providers-data` | **Providers Data** | Endpoints REST `/providers` y `/providers-media` (separado en `public` y `private`), campos agnósticos `provider_*` (con fallback a `vendor_*` y `user_meta` nativo) y base de exportación a JSON plano. |

## Constantes recomendadas en `wp-config.php`

```php
define('MP_SITE_BRAND_NAME', 'TopClass');           // texto principal del logo dinámico
define('MP_SITE_SLUG', 'trans');                    // 'trans', 'girls', etc.
define('MP_SITE_LABEL', 'Trans');                   // submarca/etiqueta del logo dinámico
define('MP_S3_ENV_PREFIX', 'dev/');                 // 'dev/' en dev, '' en prod
define('MP_API_NAMESPACE', 'mp/v1');                // namespace REST genérico
define('MP_CLOUDFRONT_DOMAIN', 'https://cdn.topclassclub.com');
define('MP_ENABLE_SECURE_STREAMING', false);        // activar en fase de contenido pago
define('MP_MAX_UPLOAD_MB', 256);                    // límite máximo de subida en WP
// define('MP_SITE_ANALYTICS_ID', 'G-XXXXXXXXXX');  // opcional: GA4 por instancia
// define('MP_GOOGLE_MAPS_API_KEY', '...');         // opcional: API key para campo ACF Google Map
// define('MP_PREVIEW_API_TOKEN', '...');           // opcional: token compartido con Lambda
```

## Endpoints REST

Con `MP_API_NAMESPACE = 'mp/v1'`:

- `GET /wp-json/mp/v1/site-config` (`site`, `branding` para logo dinámico, `theme` desde ACF Options, `contact`)
- `GET /wp-json/mp/v1/providers` (incluye `phone` normalizado + `phoneFormatted` y `profile` tipado)
- `GET /wp-json/mp/v1/providers/{id_o_slug}`
- `GET /wp-json/mp/v1/providers-media`
- `GET /wp-json/mp/v1/providers-media/{id_o_slug}`
- `POST /wp-json/mp/v1/video-preview` (protegido por token)

## Deploy

Push a la rama `dev` ejecuta `.github/workflows/deploy-dev.yml`, haciendo `rsync` de los tres plugins hacia `/var/www/api-dev.topclassclub.com/html/wp-content/plugins/`.
