# Guía: configurar Meta Graph para Free Social Replicator

Esta guía explica, paso a paso, cómo crear tu App en **Meta for Developers**, obtener el **ID de la página**, el **token de acceso de página de larga duración**, y conectar el plugin. Se hace una sola vez; después el plugin publica solo.

## Lo que necesitás antes

- Una **página de Facebook** de la que seas administrador.
- Una **cuenta de Instagram profesional vinculada a esa página** (solo si querés publicar en Instagram). Se activa desde la app de Instagram (Cuenta → Cambiar a cuenta profesional/empresa) y desde la página de Facebook: Configuración → Cuentas vinculadas → Instagram.

## Paso 1 — Crear la App en Meta for Developers

1. Entrá a <https://developers.facebook.com/apps/> con tu cuenta de Facebook que es admin de la página.
2. **Crear app**: tipo **Negocio** (Business). Poné el nombre que quieras (por ejemplo, "Replicador de notas") y tu email de contacto.
3. Dentro de la app, en **Productos** (Panel de control → *Añadir producto*), agregá **Facebook Login** (es lo que habilita el generador de tokens del paso siguiente). Para publicar en Instagram se usa la **Instagram Graph API** (aparece cuando la cuenta profesional está vinculada a la página).

> No hace falta configurar la revisión de la app si solo la usás con tus propias cuentas (modo *desarrollo*). Es normal que la app solo esté disponible para vos.

## Paso 2 — Permisos

No hay nada que configurar en la app: los permisos se eligen al generar el token (Paso 4). La lista correcta es:

- `pages_show_list`
- `pages_read_engagement`
- `pages_manage_posts`
- `instagram_basic`
- `instagram_content_publish`

## Paso 3 — ID de la página

1. Andá a tu **página de Facebook** → **Información** → al final de la ficha aparece **ID de la página** (Page ID), un número.
2. Anotalo: es el primer dato que se carga en los ajustes del plugin.

*(Alternativa: en el **Graph API Explorer**, pedir `/me/accounts` con `pages_show_list` devuelve el `id` de todas tus páginas a la vez.)*

## Paso 4 — Token de acceso de página (larga duración)

El plugin necesita un **token de la página** derivado de un token de usuario de larga duración. Pasos con la herramienta **Graph API Explorer** (<https://developers.facebook.com/tools/explorer>):

1. En el Graph API Explorer, a la derecha, elegí tu **App**.
2. En **Permisos** marcá los 5 permisos del Paso 2 y tocá **Generate Access Token**.
3. Aceptá los permisos con tu cuenta admin de la página y copiá el token de usuario que aparece (dura ~1-2 h, alcanza para lo que sigue).
4. Convertilo a larga duración en <https://developers.facebook.com/tools/accesstoken/> (botón **Exchange short-lived for long-lived token**) o con la llamada `oauth/access_token` documenteda. Con el token largo, volvé al Explorer.
5. Con el token de larga duración pegado en el campo *Access Token*, pedí `me/accounts`: devuelve una lista con tus páginas; cada entrada tiene `id` y `access_token`. **El `access_token` de tu página es el token que va al plugin** — es el token de página de larga duración que no expira por fecha mientras la app siga autorizada.

> ¿Por qué el token de la página y no el de usuario? El token de usuario de larga duración expira (~60 días) y hay que renovarlo; el token de página derivado de él no expira por fecha. Meta lo recomienda para publicar desde servidor.

## Paso 5 — Cargar todo en el plugin

En **Ajustes → Free Social Replicator**:

| Campo | Valor |
|---|---|
| ID de la página de Facebook | El `id` del Paso 3 |
| Token de acceso de la página | El token de página del Paso 4 |
| ID de Instagram (opcional) | Dejalo vacío; **Probar conexión** lo detecta y lo guarda solo |

Orden recomendado:

1. Cargá y **guardá** los ajustes con el **modo prueba activado**.
2. Tocá **Probar conexión con Meta**: debe decir `Facebook conectado: página "…"`, detectar `Instagram vinculado: @usuario (ID …)` y guardar el ID de Instagram solo.
3. Probá **Ver la imagen de la última nota**.
4. Publicá una nota de prueba, esperá los minutos de retardo y mirá el **registro de actividad**. En modo prueba aparece "Modo prueba: se habría publicado…".
5. Si todo está bien, **desactivá el modo prueba** y guardá. Desde ahí cada nota nueva se replica sola.

---

## Renovar el token (si algún día falla con código 190)

Si el registro muestra `código 190`, el token se invalidó (cambio de contraseña, revocación de la app o Logout). Repetí el Paso 4 y reemplazá el token en los ajustes del plugin.

## Errores comunes

- **"Esa página no tiene una cuenta de Instagram profesional vinculada"** → cambiá la cuenta de Instagram a profesional/empresa y vincúlala desde la página de Facebook.
- **"Este servidor no tiene GD con FreeType"** → limitación del hosting: pedí a soporte la extensión GD con FreeType. Sin GD el plugin no puede dibujar el título.
- **Los envíos no salen solos** → los envíos son eventos del cron de WordPress (se ejecutan cuando alguien visita el sitio). Con poco tráfico, programá `wp-cron.php` cada 5–10 min desde el panel del hosting o con un cron externo.
- **Una nota no sale y no hay error** → revisá que no esté marcada "No publicar esta nota en redes" y que su fecha no sea anterior al límite "Ignorar notas más viejas de X horas".

## Resumen de dónde queda todo

| Dato | Dónde |
|---|---|
| App ID y App Secret | No se cargan en el plugin (solo se usan en Meta); el plugin no necesita el secret |
| ID de página, ID de Instagram, token de página | Ajustes del plugin (el token se guarda y nunca se muestra ni se escribe en el log) |
| Tipografía propia `fsr-title.ttf` (opcional) | `wp-content/uploads/fsr/fsr-title.ttf` |
| Imágenes generadas | `wp-content/uploads/fsr/post-<id>-<hash>.jpg` |
