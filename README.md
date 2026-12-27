# Free Social Replicator (FSR)

**Español** | [English](README.en.md)

![License: GPL v2](https://img.shields.io/badge/License-GPLv2-blue.svg)
![WordPress Version](https://img.shields.io/badge/WordPress-5.8%2B-21759B.svg)
![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-777BB4.svg)
![Meta Graph API](https://img.shields.io/badge/Meta%20Graph%20API-v25.0-0081FB.svg)
[![CI](https://github.com/Akiraq88/Free-Social-Replicator/actions/workflows/ci.yml/badge.svg)](https://github.com/Akiraq88/Free-Social-Replicator/actions/workflows/ci.yml)

Plugin open-source para WordPress que replica automáticamente tus notas y entradas en **Facebook Pages** e **Instagram Professional** utilizando la API oficial **Meta Graph**, sin intermediarios (como Zapier, Make o Buffer), sin suscripciones y sin límites artificiales.

---

## 🚀 Características Principales

- **Conexión Directa con Meta**: Conecta directamente tu sitio WordPress con Facebook e Instagram mediante la API oficial de Meta Graph (`v25.0`).
- **Generación Automática de Imágenes**:
  - Dibuja en el servidor imágenes profesionales de 1080×1350 (vertical 4:5), 1080×1080 (cuadrada) y **1080×1920 (Stories 9:16)**.
  - Incluye la imagen destacada recortada inteligentemente, degradado configurable, logo del sitio con posición elegible, categoría temática con barra de acento y paleta personalizable desde Ajustes.
- **Customización Avanzada con Meta Graph API (costo \$0)**:
  - **Primer comentario automático en Facebook** con el enlace de la nota para mejorar el alcance orgánico en modo foto.
  - **Programación nativa de Meta** (`scheduled_publish_time` en Facebook cuando la espera es ≥ 10 min).
  - **Stories en Facebook e Instagram** y **Carruseles automáticos en Instagram** cuando la nota incluye galería o imágenes adjuntas.
  - **Borrado sincronizado en Facebook** si la entrada pasa a borrador o papelera.
- **Plantillas Dinámicas y Variables**:
  - Personalizables con etiquetas: `{titulo}`, `{resumen}`, `{enlace}`, `{categoria}`, `{hashtags}`, `{tags}`, `{autor}`, `{fecha}`, más mapeo de hashtags por categoría.
- **Control por Entrada (Metabox)**:
  - Omitir publicación, sobrescribir título de la placa, textos propios para Facebook/Instagram, elegir modo foto/enlace por nota, publicar/reintentar vía `POST` y vista previa Feed/Story.
- **Modo Prueba (Dry Run) y Registro de Auditoría (Log)**:
  - Simula la publicación sin emitir contenido real y guarda los últimos 60 eventos con detalle de respuestas de Meta.
- **Privacidad y Seguridad PHP**:
  - Token cifrado en base de datos (`libsodium` / AES-256-CBC + HMAC) o definido vía constante `FSR_META_TOKEN` en `wp-config.php`.
  - Autenticación exclusiva por cabecera `Bearer`, locks atómicos anti-duplicados, validación de rutas y MIME en GD y protección `.htaccess` (Apache 2.4/2.2).

---

## 📁 Estructura del Plugin

```text
free-social-replicator/
├── .github/workflows/ci.yml      # Integración continua (php -l, PHPCS y PHPUnit)
├── assets/
│   └── fonts/
│       ├── Poppins-Bold.ttf      # Tipografía incluida para títulos
│       ├── Poppins-Medium.ttf    # Tipografía incluida para etiquetas y pie
│       └── LICENSE.txt           # Licencias de tipografías abiertas
├── docs/
│   └── guia-meta-graph.md        # Guía visual de permisos y tokens de Meta
├── includes/
│   ├── admin.php                 # Panel de ajustes, Metabox y acciones AJAX seguras
│   ├── api.php                   # Cliente Meta Graph API (Bearer, Stories, Carruseles)
│   ├── image.php                 # Motor GD para la composición de la placa
│   └── publisher.php             # Variables de texto, locks atómicos y cron de publicación
├── tests/                        # Suite de pruebas unitarias (PHPUnit)
├── fsr.php                       # Archivo principal del plugin WordPress
├── uninstall.php                 # Limpieza completa al desinstalar
├── readme.txt                    # Metadatos estándar de WordPress
└── README.md                     # Documentación completa y guía de configuración
```

---

## 🛠️ Requisitos del Servidor

- **PHP**: 7.4 o superior (compatible con PHP 8.0, 8.1, 8.2 y 8.3).
- **Extensiones PHP**:
  - `GD` con soporte para **FreeType** (`imagettftext`). *En Hostinger u otros cPanel/hPanel suele venir activado por defecto.*
  - `cURL` y `OpenSSL`.
- **WordPress**: 5.8 o superior.
- **WP-Cron** funcionando (o cron de sistema en el panel de hosting).

---

## 🔑 Guía Paso a Paso: Configuración de Meta Graph API

Para conectar el plugin con Facebook e Instagram necesitas crear una App en Meta for Developers y obtener un Token de Acceso de Página.

### Paso 1: Requisitos previos en Meta
1. Tener una **Página de Facebook** (Fan Page) de la cual seas Administrador.
2. Tener una cuenta de **Instagram Profesional** (Empresa o Creador) vinculada a esa Página de Facebook (se vincula desde *Configuración de la Página > Cuentas vinculadas > Instagram*).

### Paso 2: Crear la App en Meta for Developers
1. Ingresa a [developers.facebook.com](https://developers.facebook.com/) con tu cuenta de Facebook.
2. Haz clic en **Mis Apps** > **Crear app**.
3. Selecciona el tipo de caso de uso: **Otro** > Siguiente > **Negocios (Business)**.
4. Asígnale un nombre a tu app (ejemplo: `Mi Sitio Web Replicator`) y confirma tu correo de contacto.

### Paso 3: Agregar permisos a la App
En el panel de la App, ve a **Permisos y características** (o Graph API Explorer) y asegúrate de que la App cuente con:
- `pages_show_list`
- `pages_read_engagement`
- `pages_manage_posts`
- `instagram_basic`
- `instagram_content_publish`

### Paso 4: Generar un Token de Página de Larga Duración
1. Ve a la herramienta **Graph API Explorer** ([developers.facebook.com/tools/explorer](https://developers.facebook.com/tools/explorer/)).
2. En el desplegable **App de Meta**, elige tu app recién creada.
3. En **Usuario o página**, selecciona tu **Página de Facebook** (al seleccionarla se solicitarán los permisos; concédelos todos).
4. Copia el **Token de acceso** que aparece.
5. Para que el token no expire cada 2 o 3 horas, conviértelo en un token de larga duración (60 días) o token permanente de sistema desde el **Administrador comercial (Meta Business Suite > Usuarios del sistema)**.

### Paso 5: Obtener los IDs
- **ID de la Página de Facebook**: Ingresa a tu página de Facebook, ve a la sección "Información" o mira el número en la barra de direcciones o en el Explorador de Graph API.
- **ID de Instagram**: Si ya colocaste el ID de la Página de Facebook y el Token en el plugin, ¡no necesitas buscar el ID de Instagram manualmente! Al presionar el botón **"Probar conexión con Meta"** dentro del plugin, detectará automáticamente la cuenta de Instagram vinculada.

---

## ⚙️ Configuración en WordPress

1. Instala y activa el plugin en tu WordPress.
2. Dirígete a **Ajustes > Social Replicator** (`options-general.php?page=fsr`).
3. Completa los campos:
   - **Modo prueba**: Déjalo marcado inicialmente para verificar la generación de imágenes sin publicar en redes reales.
   - **ID de la página de Facebook**: Pega el ID numérico de tu página.
   - **Token de acceso de la página**: Pega tu token de acceso de Meta (se cifra en la base de datos al guardar; para máxima seguridad, podés definir `define( 'FSR_META_TOKEN', 'tu_token' );` en `wp-config.php`).
   - **Versión de la API**: Por defecto `v25.0` (o la versión vigente en Meta).
   - **Esperar antes de publicar**: Minutos que el plugin espera antes de enviar la publicación (recomendado: 3 a 5 minutos, para permitir corregir erratas o imágenes tras pulsar publicar).
   - **Formato de imagen**: Elige entre *Vertical 4:5 (1080×1350)* (ideal para feed de Instagram y móvil) o *Cuadrada (1080×1080)*.
   - **Plantillas**: Configura los textos para Facebook e Instagram a tu gusto utilizando variables.
4. Haz clic en **Guardar ajustes**.
5. Presiona **Probar conexión con Meta** para verificar que los datos sean válidos.
6. Cuando estés conforme, desmarca la casilla **Modo prueba** y guarda los ajustes.

---

## 🎨 Personalización de Colores (Filtros para Desarrolladores)

La placa se dibuja en `includes/image.php` con GD y trae cinco colores de marca fijos. Para alinearla con tu identidad visual sin editar el plugin (así las actualizaciones no pisan tus cambios), usá los filtros de WordPress. Todos reciben y devuelven un array de **tres enteros RGB entre 0 y 255**, sin canal alfa:

| Filtro | Qué pinta | Por defecto (RGB) | Hex |
|---|---|---|---|
| `fsr_bg_color` | Fondo de la placa; se ve donde no llega la imagen destacada, o en todo el lienzo si la entrada no tiene imagen | `array( 21, 21, 25 )` | `#151519` |
| `fsr_cat_label_color` | Texto de la categoría, en mayúsculas, arriba del título | `array( 227, 177, 92 )` | `#E3B15C` |
| `fsr_accent_color` | Barra de acento de 96×10 px sobre la categoría y el título | `array( 255, 92, 147 )` | `#FF5C93` |
| `fsr_title_color` | Título de la nota (detrás lleva una sombra negra fija) | `array( 242, 242, 244 )` | `#F2F2F4` |
| `fsr_footer_color` | Pie de la placa con la dirección del sitio | `array( 180, 180, 190 )` | `#B4B4BE` |

Los cinco se aplican en cada generación: al publicar, al reintentar desde el metabox y en la vista previa del editor.

### Ejemplo: paleta propia

Pegá esto en el `functions.php` de tu tema o, mejor, en un plugin propio o `mu-plugin`, para que no se pierda al cambiar de tema:

```php
/**
 * Paleta personalizada para las placas de Free Social Replicator.
 * Los filtros esperan un array de 3 enteros RGB (0-255), sin alfa.
 */
add_filter( 'fsr_bg_color',        'mi_sitio_fsr_bg' );
add_filter( 'fsr_accent_color',    'mi_sitio_fsr_accent' );
add_filter( 'fsr_cat_label_color', 'mi_sitio_fsr_cat' );
add_filter( 'fsr_title_color',     'mi_sitio_fsr_title' );
add_filter( 'fsr_footer_color',    'mi_sitio_fsr_footer' );

function mi_sitio_fsr_bg( $rgb ) {
	return array( 12, 14, 20 );      // #0C0E14
}

function mi_sitio_fsr_accent( $rgb ) {
	return array( 0, 180, 160 );      // #00B4A0
}

function mi_sitio_fsr_cat( $rgb ) {
	return array( 255, 196, 0 );      // #FFC400
}

function mi_sitio_fsr_title( $rgb ) {
	return array( 255, 255, 255 );    // #FFFFFF
}

function mi_sitio_fsr_footer( $rgb ) {
	return array( 150, 160, 175 );    // #96A0AF
}
```

### Ejemplo: tomar el color de acento del tema

Si el tema guarda su color principal en un `theme_mod`, podés derivar el de la barra de acento en vez de fijarlo a mano:

```php
add_filter( 'fsr_accent_color', function ( $rgb ) {
	$hex = ltrim( (string) get_theme_mod( 'accent_color', '#FF5C93' ), '#' );
	if ( 6 !== strlen( $hex ) ) {
		return $rgb; // valor inesperado: dejamos el color por defecto
	}
	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
} );
```

### Notas

- Devolvé siempre `array( $r, $g, $b )`. Si el array no tiene tres posiciones, `imagecolorallocate()` falla y la placa no se genera.
- Los valores llegan tal cual, sin `sanitize_*`: castealos a `(int)` si vienen de un formulario o de un `get_option()`.
- El degradado oscuro sobre la foto, la sombra del título y las medidas de cada elemento son fijos: no tienen filtro.
- Estos filtros solo afectan el JPEG final; no tocan la pantalla de ajustes ni la vista previa HTML.

---

## ⏱️ Configuración Recomendada de Cron (Hostinger / cPanel)

WordPress ejecuta tareas programadas (como el retraso de publicación del plugin) mediante `WP-Cron`. Si tu sitio tiene poco tráfico durante ciertas horas, el cron puede demorarse hasta que alguien visite una página.

Para garantizar publicaciones exactas:
1. En tu archivo `wp-config.php`, agrega:
   ```php
   define( 'DISABLE_WP_CRON', true );
   ```
2. En tu panel de hosting (ej. **Hostinger hPanel > Avanzado > Tareas Cron**):
   - **Tipo**: PHP o Wget / Curl.
   - **Comando**:
     ```bash
     wget -q -O - https://tudominio.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1
     ```
   - **Frecuencia**: Cada 5 o 10 minutos (`*/5 * * * *`).

---

## ❓ Preguntas Frecuentes y Solución de Problemas

#### 1. ¿Por qué las notas no se publican de inmediato?
El plugin incorpora un retraso configurable (por defecto 3 minutos) para que, si publicas una nota y notas un error en el título o contenido, puedas corregirlo antes de que salga en las redes sociales. Puedes ajustar este tiempo a 1 minuto en los ajustes.

#### 2. Error: "Instagram no aceptó la imagen"
Instagram requiere que la imagen sea accesible públicamente por HTTP/HTTPS para procesarla en sus servidores de Meta. Verifica que tu sitio no esté en modo mantenimiento ni bloqueando bots de Facebook/Meta mediante reglas de Cloudflare o plugins de seguridad.

#### 3. Error HTTP 190 de Meta
Indica que el token de acceso expiró o fue revocado. Genera un nuevo token de página de larga duración y guárdalo en **Ajustes > Social Replicator**.

#### 4. ¿Cómo cambio el logo que aparece en la imagen?
El generador utiliza automáticamente el logotipo cargado en tu tema de WordPress (*Apariencia > Personalizar > Identidad del sitio > Logotipo*) o, en su defecto, el ícono del sitio (Favicon).

---

## 📄 Licencia

Este proyecto está bajo la licencia **GPLv2 o posterior**. Las fuentes Poppins incluidas están licenciadas bajo **SIL Open Font License 1.1**.
