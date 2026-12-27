=== Free Social Replicator ===
Contributors: freesocialreplicator
Tags: social media, auto post, facebook, instagram, meta graph api, social auto poster
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publica automáticamente cada nueva entrada en Facebook e Instagram con una imagen con título destacado, resumen y enlace, usando la API oficial de Meta Graph sin intermediarios.

== Description ==

**Free Social Replicator (FSR)** es un plugin liviano, robusto y 100% independiente para WordPress que replica tus publicaciones automáticamente en tus páginas de Facebook y cuentas profesionales de Instagram al instante de ser publicadas.

### Características principales:
* **Conexión Directa**: Utiliza la API oficial de Meta Graph sin pasar por servicios de terceros como Zapier, Buffer o Make, evitando costos mensuales y límites artificiales.
* **Generación Automática de Imágenes**: Genera en el servidor imágenes optimizadas (1080×1350 vertical, 1080×1080 cuadrada o 1080×1920 para Stories) con la imagen destacada de fondo, degradados configurables, el logo del sitio, la categoría y el título estilizado.
* **Personalización Visual sin Código**: Selectores de color, posición del logo, visibilidad de categoría/pie y opacidad desde los ajustes (con soporte para filtros PHP).
* **Customización Avanzada con Meta API**: Primer comentario automático con enlace en Facebook, programación nativa de Meta, Stories para Facebook e Instagram, carruseles de Instagram desde galerías, borrado sincronizado en Facebook y sobrescritura por entrada en el Metabox.
* **Plantillas y Hashtags Inteligentes**: Etiquetas `{titulo}`, `{resumen}`, `{enlace}`, `{categoria}`, `{hashtags}`, `{tags}`, `{autor}`, `{fecha}` y mapeo de hashtags por categoría.
* **Seguridad Reforzada**: Token cifrado en base de datos (`libsodium`/AES-256) o vía constante `FSR_META_TOKEN`, autenticación exclusiva por cabecera `Bearer`, locks atómicos y protección de directorio en `uploads/fsr/`.

== Installation ==

1. Sube la carpeta `free-social-replicator` al directorio `/wp-content/plugins/` o sube el archivo ZIP desde **Plugins > Añadir nuevo > Subir plugin**.
2. Activa el plugin a través del menú **Plugins** en WordPress.
3. Ve a **Ajustes > Social Replicator** para configurar el token de acceso de Meta y los IDs de página e Instagram.
4. Realiza una prueba con el botón **Probar conexión con Meta**.

== Frequently Asked Questions ==

= ¿Qué requisitos necesita el servidor? =
PHP 7.4 o superior con la extensión GD y soporte FreeType activados (solo requerido si se publican imágenes).

= ¿Cómo obtengo el token de Meta Graph API? =
Crea una App en developers.facebook.com de tipo Empresa ("Business"), añade los productos Facebook Pages e Instagram Graph API, y obtén un token de acceso de página con permisos `pages_manage_posts`, `pages_read_engagement`, `instagram_basic`, `instagram_content_publish`.

== Changelog ==

= 1.2.0 =
* CI y gobernanza: agregado `.github/dependabot.yml`, workflow automático `.github/workflows/release.yml` con checksum SHA-256, matriz PHP `8.4` y paso `composer audit`.
* Producción (Hostinger): limpieza automática semanal y manual de placas antiguas en `uploads/fsr/` según retención configurable (`cleanup_days`).
* Seguridad de token: soporte opcional para `FSR_META_APP_ID` y `FSR_META_APP_SECRET` con alerta de vencimiento real vía `/debug_token` 7 días antes de expirar.
* Nuevas funciones: soporte para Custom Post Types (CPTs), vista previa en vivo de la paleta en Ajustes, métricas básicas (Insights) cacheadas en el Metabox y documentación en inglés (`README.en.md`).
* Pruebas: nuevos tests unitarios para `fsr_post_fb()`, `fsr_post_ig()`, carruseles, Stories, limpieza de disco y CPTs.

= 1.1.0 =
* Seguridad: cifrado del Access Token en reposo (libsodium / AES-256-CBC + HMAC) y soporte para constante `FSR_META_TOKEN` en `wp-config.php`.
* Seguridad: envío de token exclusivo por cabecera `Bearer` (sin duplicarlo en body POST), bloqueo atómico contra envíos duplicados, validación de rutas en `uploads`, `.htaccess` Apache 2.4 y validación estricta de filtros RGB.
* Seguridad: acciones destructivas y de publicación del Metabox y Ajustes migradas a peticiones `POST` con nonces.
* Customización Meta API: primer comentario automático en Facebook, programación nativa de Meta, Stories 9:16 en Facebook e Instagram, carrusel automático en Instagram y borrado sincronizado en Facebook.
* Customización visual y de textos: overrides por entrada en Metabox, selectores de color y diseño en Ajustes, variables `{tags}`, `{autor}`, `{fecha}` y mapa de hashtags por categoría.
* Arquitectura: modularización en `includes/api.php`, `includes/publisher.php`, `includes/admin.php` y limpieza Multisite en `uninstall.php`.

= 1.0.2 =
* Tipografías Poppins incluidas directamente en el paquete junto a filtros de color para las placas y suite de tests + CI.

= 1.0.1 =
* Optimización de rendimiento: generación condicional de imagen únicamente cuando una red activa la requiere.
* Eliminación de scraper remoto de Google Fonts; uso exclusivo de tipografías locales Poppins.
* Limpieza completa de postmeta en uninstall.php al eliminar el plugin.
* Manejo robusto de fechas GMT no inicializadas en entradas programadas.

= 1.0.0 =
* Versión inicial oficial de Free Social Replicator.
