<?php
/**
 * Free Social Replicator (FSR)
 * Motor de textos, generación segura de placas, locks atómicos y programación de envíos.
 *
 * @package FSR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ======================================================================
 * Textos, variables dinámicas y hashtags
 * ====================================================================== */

/**
 * Genera un resumen limpio del extracto o contenido de la entrada.
 *
 * @param WP_Post|object $post Entrada de WordPress.
 * @param int            $max  Longitud máxima aproximada.
 * @return string Resumen en texto plano.
 */
function fsr_summary( $post, $max = 220 ) {
	$t = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
	$t = strip_shortcodes( $t );
	$t = preg_replace( '/<\/(p|h[1-6]|div|li|blockquote)>/i', '$0 ', $t );
	$t = wp_strip_all_tags( $t );
	$t = html_entity_decode( $t, ENT_QUOTES, 'UTF-8' );
	$t = trim( preg_replace( '/\s+/u', ' ', $t ) );
	if ( mb_strlen( $t ) <= $max ) {
		return $t;
	}
	$cut = mb_substr( $t, 0, $max );
	$pos = max( (int) mb_strrpos( $cut, '. ' ), (int) mb_strrpos( $cut, '? ' ), (int) mb_strrpos( $cut, '! ' ) );
	if ( $pos > $max * 0.5 ) {
		return mb_substr( $cut, 0, $pos + 1 );
	}
	$pos = mb_strrpos( $cut, ' ' );
	if ( $pos ) {
		$cut = mb_substr( $cut, 0, $pos );
	}
	return rtrim( $cut, ' ,;:-' ) . '…';
}

/**
 * Parsea el mapa de hashtags por categoría ("Categoría => #Tag1 #Tag2").
 *
 * @param string $raw Texto multilínea desde los ajustes.
 * @return array Mapa [categoria_en_minusculas => hashtags].
 */
function fsr_parse_cat_hashtags( $raw ) {
	$map   = array();
	$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
	if ( ! is_array( $lines ) ) {
		return $map;
	}
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line || false === strpos( $line, '=>' ) ) {
			continue;
		}
		list( $cat_key, $tags_val ) = explode( '=>', $line, 2 );
		$cat_key                    = mb_strtolower( trim( $cat_key ), 'UTF-8' );
		$tags_val                   = trim( $tags_val );
		if ( '' !== $cat_key && '' !== $tags_val ) {
			$map[ $cat_key ] = $tags_val;
		}
	}
	return $map;
}

/**
 * Convierte las etiquetas (post_tag) de una entrada en una cadena de #Hashtags válidos.
 *
 * @param int $post_id ID de la entrada.
 * @param int $limit   Máximo de hashtags a incluir.
 * @return string Hashtags separados por espacio.
 */
function fsr_post_tags_hashtags( $post_id, $limit = 8 ) {
	if ( ! function_exists( 'get_the_tags' ) ) {
		return '';
	}
	$tags = get_the_tags( $post_id );
	if ( ! is_array( $tags ) || empty( $tags ) ) {
		return '';
	}
	$out = array();
	foreach ( $tags as $tag ) {
		if ( ! isset( $tag->name ) ) {
			continue;
		}
		$clean = preg_replace( '/[^\p{L}\p{N}_]/u', '', (string) $tag->name );
		if ( '' !== $clean ) {
			$out[] = '#' . $clean;
		}
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return implode( ' ', $out );
}

/**
 * Resuelve los hashtags a usar según categoría o valor global por defecto.
 *
 * @param string $cat_name Nombre de la categoría principal.
 * @param array  $o        Opciones del plugin.
 * @return string Cadena de hashtags.
 */
function fsr_resolve_hashtags( $cat_name, $o ) {
	if ( '' !== trim( (string) $cat_name ) && ! empty( $o['cat_hashtags'] ) ) {
		$map = fsr_parse_cat_hashtags( $o['cat_hashtags'] );
		$key = mb_strtolower( trim( (string) $cat_name ), 'UTF-8' );
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
	}
	return isset( $o['hashtags'] ) ? (string) $o['hashtags'] : '';
}

/**
 * Construye el texto final de publicación reemplazando variables dinámicas.
 *
 * @param WP_Post|object $post Entrada de WordPress.
 * @param string         $tpl  Plantilla con variables.
 * @param array          $o    Opciones del plugin.
 * @return string Texto formateado (máximo 2200 caracteres).
 */
function fsr_caption( $post, $tpl, $o ) {
	$cats     = get_the_category( $post->ID );
	$cat      = $cats ? $cats[0]->name : '';
	$author   = ( function_exists( 'get_the_author_meta' ) && isset( $post->post_author ) )
		? (string) get_the_author_meta( 'display_name', $post->post_author )
		: '';
	$pub_date = function_exists( 'get_the_date' ) ? (string) get_the_date( '', $post ) : '';

	$map = array(
		'{titulo}'    => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
		'{resumen}'   => fsr_summary( $post ),
		'{enlace}'    => get_permalink( $post ),
		'{categoria}' => $cat,
		'{hashtags}'  => fsr_resolve_hashtags( $cat, $o ),
		'{tags}'      => fsr_post_tags_hashtags( $post->ID ),
		'{autor}'     => $author,
		'{fecha}'     => $pub_date,
	);
	$s   = strtr( (string) $tpl, $map );
	$s   = preg_replace( "/\n{3,}/", "\n\n", trim( str_replace( "\r", '', $s ) ) );
	return mb_substr( $s, 0, 2200 );
}

/* ======================================================================
 * Directorio seguro e imágenes
 * ====================================================================== */

/**
 * Garantiza la existencia de wp-content/uploads/fsr y sus archivos de protección.
 *
 * @return array Par [ruta_fisica, url_publica].
 */
function fsr_upload_dir() {
	$u   = wp_upload_dir();
	$dir = trailingslashit( $u['basedir'] ) . 'fsr';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/index.php' ) ) {
		@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		$htaccess  = "Options -Indexes\n";
		$htaccess .= "<FilesMatch \"\\.(php|phtml|php3|php4|php5|php7|php8|phps|phar|cgi|pl|py|sh)$\">\n";
		$htaccess .= "  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n";
		$htaccess .= "  <IfModule !mod_authz_core.c>\n    Deny from all\n  </IfModule>\n";
		$htaccess .= "</FilesMatch>\n";
		@file_put_contents( $dir . '/.htaccess', $htaccess );
	}
	return array( $dir, trailingslashit( $u['baseurl'] ) . 'fsr' );
}

/**
 * Valida que una ruta local pertenezca realmente al directorio de uploads de WordPress.
 *
 * @param string $path Ruta a validar.
 * @return string Ruta real validada o cadena vacía.
 */
function fsr_validate_upload_path( $path ) {
	if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
		return '';
	}
	$real_file = realpath( $path );
	$u         = wp_upload_dir();
	$real_base = isset( $u['basedir'] ) ? realpath( $u['basedir'] ) : false;
	if ( false === $real_file || false === $real_base ) {
		return '';
	}
	$base_prefix = rtrim( $real_base, '/\\' ) . DIRECTORY_SEPARATOR;
	if ( 0 !== strpos( $real_file, $base_prefix ) ) {
		return '';
	}
	return $real_file;
}

/**
 * Devuelve la ruta validada al logotipo o ícono del sitio.
 *
 * @return string Ruta al logotipo o cadena vacía.
 */
function fsr_logo_path() {
	foreach ( array( get_theme_mod( 'custom_logo' ), get_option( 'site_icon' ) ) as $id ) {
		if ( $id ) {
			$valid = fsr_validate_upload_path( (string) get_attached_file( (int) $id ) );
			if ( '' !== $valid ) {
				return $valid;
			}
		}
	}
	return '';
}

/**
 * Genera (o reutiliza si no cambiaron los parámetros) la imagen JPEG para Feed o Story.
 *
 * @param int    $post_id ID de la entrada.
 * @param string $variant Variante 'feed' (4:5 o 1:1) o 'story' (9:16).
 * @return array|WP_Error Array ('path', 'url') o WP_Error.
 */
function fsr_make_image( $post_id, $variant = 'feed' ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return new WP_Error( 'fsr_nopost', 'La nota no existe.' );
	}
	$o            = fsr_opts();
	$variant      = ( 'story' === $variant ) ? 'story' : 'feed';
	$thumb_id     = get_post_thumbnail_id( $post_id );
	$photo        = $thumb_id ? fsr_validate_upload_path( (string) get_attached_file( $thumb_id ) ) : '';
	$cats         = get_the_category( $post_id );
	$custom_title = trim( (string) get_post_meta( $post_id, '_fsr_custom_title', true ) );
	$title        = ( '' !== $custom_title ) ? $custom_title : html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	$h            = ( 'story' === $variant ) ? 1920 : ( ( 'square' === $o['img_fmt'] ) ? 1080 : 1350 );

	$colors = array(
		'bg'     => fsr_hex_to_rgb( $o['color_bg'], array( 21, 21, 25 ) ),
		'cat'    => fsr_hex_to_rgb( $o['color_cat'], array( 227, 177, 92 ) ),
		'accent' => fsr_hex_to_rgb( $o['color_accent'], array( 255, 92, 147 ) ),
		'title'  => fsr_hex_to_rgb( $o['color_title'], array( 242, 242, 244 ) ),
		'footer' => fsr_hex_to_rgb( $o['color_footer'], array( 180, 180, 190 ) ),
	);

	$style_sig = wp_json_encode(
		array(
			$title,
			$thumb_id,
			$variant,
			$o['img_fmt'],
			$cats ? $cats[0]->name : '',
			$colors,
			$o['logo_pos'],
			$o['show_cat'],
			$o['show_footer'],
			$o['grad_opacity'],
			FSR_VERSION,
		)
	);
	list( $dir, $url ) = fsr_upload_dir();
	$hash              = substr( md5( (string) $style_sig ), 0, 10 );
	$name              = 'post-' . (int) $post_id . '-' . $variant . '-' . $hash . '.jpg';
	$out               = $dir . '/' . $name;

	if ( ! is_readable( $out ) ) {
		foreach ( (array) glob( $dir . '/post-' . (int) $post_id . '-' . $variant . '-*.jpg' ) as $old ) {
			@unlink( $old );
		}
		if ( 'feed' === $variant ) {
			foreach ( (array) glob( $dir . '/post-' . (int) $post_id . '-[0-9a-f]*.jpg' ) as $legacy_old ) {
				@unlink( $legacy_old );
			}
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		$r = fsr_render(
			array(
				'out'          => $out,
				'w'            => 1080,
				'h'            => $h,
				'photo'        => $photo,
				'logo'         => fsr_logo_path(),
				'title'        => $title,
				'category'     => $cats ? $cats[0]->name : '',
				'footer'       => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'font_title'   => FSR_DIR . 'assets/fonts/Poppins-Bold.ttf',
				'font_label'   => FSR_DIR . 'assets/fonts/Poppins-Medium.ttf',
				'colors'       => $colors,
				'logo_pos'     => $o['logo_pos'],
				'show_cat'     => ! empty( $o['show_cat'] ),
				'show_footer'  => ! empty( $o['show_footer'] ),
				'grad_opacity' => (int) $o['grad_opacity'],
			)
		);
		if ( true !== $r ) {
			return new WP_Error( 'fsr_img', $r );
		}
	}
	return array(
		'path' => $out,
		'url'  => $url . '/' . $name,
	);
}

/**
 * Devuelve la cantidad y peso total en bytes de placas JPEG almacenadas en uploads/fsr/.
 *
 * @return array Array ('count' => int, 'bytes' => int).
 */
function fsr_uploads_stats() {
	list( $dir ) = fsr_upload_dir();
	$count       = 0;
	$bytes       = 0;
	foreach ( (array) glob( $dir . '/post-*.jpg' ) as $f ) {
		if ( is_file( $f ) ) {
			++$count;
			$size = @filesize( $f );
			if ( false !== $size ) {
				$bytes += (int) $size;
			}
		}
	}
	return array(
		'count' => $count,
		'bytes' => $bytes,
	);
}

/**
 * Elimina placas JPEG más antiguas que $days días preservando index.php y .htaccess.
 *
 * @param int|null $days Días de retención (null usa el ajuste cleanup_days; 0 desactiva).
 * @return array Array ('deleted' => int, 'freed' => int).
 */
function fsr_cleanup_old_images( $days = null ) {
	if ( null === $days ) {
		$o    = fsr_opts();
		$days = isset( $o['cleanup_days'] ) ? (int) $o['cleanup_days'] : 30;
	}
	$days = (int) $days;
	if ( $days <= 0 ) {
		return array(
			'deleted' => 0,
			'freed'   => 0,
		);
	}
	list( $dir ) = fsr_upload_dir();
	$cutoff      = time() - ( $days * DAY_IN_SECONDS );
	$deleted     = 0;
	$freed       = 0;
	foreach ( (array) glob( $dir . '/post-*.jpg' ) as $f ) {
		if ( ! is_file( $f ) ) {
			continue;
		}
		$mtime = @filemtime( $f );
		if ( false !== $mtime && $mtime < $cutoff ) {
			$size = @filesize( $f );
			if ( @unlink( $f ) ) {
				++$deleted;
				$freed += ( false !== $size ) ? (int) $size : 0;
			}
		}
	}
	return array(
		'deleted' => $deleted,
		'freed'   => $freed,
	);
}

add_action( 'init', 'fsr_schedule_weekly_cleanup' );
/**
 * Programa la limpieza semanal automática de placas antiguas si la retención está activa.
 *
 * @return void
 */
function fsr_schedule_weekly_cleanup() {
	$o = fsr_opts();
	if ( (int) $o['cleanup_days'] > 0 ) {
		if ( ! wp_next_scheduled( 'fsr_weekly_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'fsr_weekly_cleanup' );
		}
	} else {
		wp_clear_scheduled_hook( 'fsr_weekly_cleanup' );
	}
}

add_action( 'fsr_weekly_cleanup', 'fsr_run_weekly_cleanup' );
/**
 * Ejecuta la tarea programada de limpieza semanal y registra el resultado si borró archivos.
 *
 * @return void
 */
function fsr_run_weekly_cleanup() {
	$res = fsr_cleanup_old_images();
	if ( $res['deleted'] > 0 ) {
		$kb = round( $res['freed'] / 1024, 1 );
		fsr_log( 0, 'img', 'ok', 'Limpieza automática: ' . $res['deleted'] . ' placas antiguas eliminadas (' . $kb . ' KB liberados).' );
	}
}

/**
 * Recopila URLs de imágenes adicionales de la entrada para carruseles de Instagram.
 *
 * @param int $post_id ID de la entrada.
 * @param int $limit   Máximo de imágenes adicionales.
 * @return array Lista de URLs públicas.
 */
function fsr_gallery_image_urls( $post_id, $limit = 9 ) {
	$urls     = array();
	$thumb_id = (int) get_post_thumbnail_id( $post_id );

	if ( function_exists( 'get_post_galleries_images' ) ) {
		$galleries = get_post_galleries_images( $post_id );
		if ( is_array( $galleries ) ) {
			foreach ( $galleries as $gallery ) {
				foreach ( (array) $gallery as $img_url ) {
					if ( is_string( $img_url ) && '' !== $img_url ) {
						$urls[] = $img_url;
					}
				}
			}
		}
	}

	if ( function_exists( 'get_attached_media' ) ) {
		$media = get_attached_media( 'image', $post_id );
		foreach ( (array) $media as $att ) {
			if ( (int) $att->ID === $thumb_id ) {
				continue;
			}
			$att_url = wp_get_attachment_url( $att->ID );
			if ( $att_url ) {
				$urls[] = $att_url;
			}
		}
	}

	return array_slice( array_values( array_unique( $urls ) ), 0, $limit );
}

/* ======================================================================
 * Lock atómico y hooks de publicación
 * ====================================================================== */

/**
 * Adquiere un lock atómico en wp_options para evitar envíos duplicados concurrentes.
 *
 * @param int $post_id ID de la entrada.
 * @return bool True si se obtuvo el lock; false si hay otro proceso activo.
 */
function fsr_acquire_lock( $post_id ) {
	$key = 'fsr_lock_' . (int) $post_id;
	$now = time();
	if ( add_option( $key, $now, '', false ) ) {
		return true;
	}
	$existing = (int) get_option( $key, 0 );
	if ( $existing > 0 && ( $now - $existing ) > 3 * MINUTE_IN_SECONDS ) {
		delete_option( $key );
		return (bool) add_option( $key, $now, '', false );
	}
	return false;
}

/**
 * Libera el lock de publicación de una entrada.
 *
 * @param int $post_id ID de la entrada.
 * @return void
 */
function fsr_release_lock( $post_id ) {
	delete_option( 'fsr_lock_' . (int) $post_id );
}

add_action( 'transition_post_status', 'fsr_on_transition', 10, 3 );
/**
 * Programa la replicación al publicar una nota o sincroniza el borrado en Facebook si corresponde.
 *
 * @param string  $new  Nuevo estado.
 * @param string  $old  Estado anterior.
 * @param WP_Post $post Entrada afectada.
 * @return void
 */
function fsr_on_transition( $new, $old, $post ) {
	if ( ! in_array( $post->post_type, fsr_allowed_post_types(), true ) || wp_is_post_revision( $post->ID ) || defined( 'WP_IMPORTING' ) ) {
		return;
	}
	$o = fsr_opts();

	// Borrado sincronizado en Facebook cuando la nota pasa de publicada a papelera/borrador.
	if ( 'publish' === $old && in_array( $new, array( 'trash', 'draft' ), true ) && ! empty( $o['sync_delete'] ) ) {
		$fb_id = get_post_meta( $post->ID, '_fsr_fb', true );
		if ( $fb_id && 'ok' !== $fb_id && empty( $o['dry_run'] ) && ! empty( $o['token'] ) ) {
			$del = fsr_graph( 'DELETE', $fb_id );
			if ( is_wp_error( $del ) ) {
				fsr_log( $post->ID, 'fb', 'warn', 'No se pudo borrar en Facebook tras mover la nota: ' . $del->get_error_message() );
			} else {
				delete_post_meta( $post->ID, '_fsr_fb' );
				fsr_log( $post->ID, 'fb', 'ok', 'Publicación eliminada en Facebook al despublicar la nota.' );
			}
		}
		return;
	}

	if ( 'publish' !== $new || 'publish' === $old ) {
		return;
	}
	if ( get_post_meta( $post->ID, '_fsr_skip', true ) ) {
		return;
	}

	$raw_date  = ( ! empty( $post->post_date_gmt ) && '0000-00-00 00:00:00' !== $post->post_date_gmt ) ? $post->post_date_gmt : $post->post_date;
	$post_time = strtotime( $raw_date . ' UTC' );
	if ( false === $post_time ) {
		$post_time = time();
	}
	$age = time() - $post_time;
	if ( $age > (int) $o['max_age'] * HOUR_IN_SECONDS ) {
		return;
	}

	$delay_mins = max( 1, (int) $o['delay'] );
	$use_fb_api = ( ! empty( $o['fb_native_sched'] ) && ! empty( $o['fb_on'] ) && $delay_mins >= 10 );
	$cron_delay = $use_fb_api ? MINUTE_IN_SECONDS : ( $delay_mins * MINUTE_IN_SECONDS );
	if ( $use_fb_api ) {
		update_post_meta( $post->ID, '_fsr_fb_sched_ts', time() + $delay_mins * MINUTE_IN_SECONDS );
	}

	if ( ! wp_next_scheduled( 'fsr_run', array( $post->ID, 1 ) ) ) {
		wp_schedule_single_event( time() + $cron_delay, 'fsr_run', array( $post->ID, 1 ) );
	}
}

add_action( 'fsr_run', 'fsr_run', 10, 2 );
/**
 * Ejecuta la generación de imágenes y publicación en las redes activas para una entrada.
 *
 * @param int  $post_id ID de la entrada.
 * @param int  $attempt Número de intento (1..3).
 * @param bool $manual  Si true, ignora programación diferida de Facebook y publica ahora.
 * @return void
 */
function fsr_run( $post_id, $attempt = 1, $manual = false ) {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, fsr_allowed_post_types(), true ) ) {
		return;
	}
	if ( get_post_meta( $post_id, '_fsr_skip', true ) ) {
		return;
	}
	if ( ! fsr_acquire_lock( $post_id ) ) {
		return;
	}

	$o          = fsr_opts();
	$custom_fbm = get_post_meta( $post_id, '_fsr_fb_mode', true );
	$eff_fbm    = in_array( $custom_fbm, array( 'photo', 'link' ), true ) ? $custom_fbm : $o['fb_mode'];

	$needs_feed_img  = ( ! empty( $o['ig_on'] ) || ( ! empty( $o['fb_on'] ) && 'photo' === $eff_fbm ) );
	$needs_story_img = ( ! empty( $o['fb_story_on'] ) || ! empty( $o['ig_story_on'] ) );

	$img       = null;
	$story_img = null;

	if ( $needs_feed_img ) {
		$img = fsr_make_image( $post_id, 'feed' );
		if ( is_wp_error( $img ) ) {
			fsr_log( $post_id, 'img', 'error', $img->get_error_message() );
			update_post_meta( $post_id, '_fsr_status', 'Error al generar la imagen' );
			fsr_release_lock( $post_id );
			if ( $attempt < 3 ) {
				wp_schedule_single_event( time() + 300 * $attempt, 'fsr_run', array( $post_id, $attempt + 1 ) );
			}
			return;
		}
	}

	if ( $needs_story_img ) {
		$story_img = fsr_make_image( $post_id, 'story' );
		if ( is_wp_error( $story_img ) ) {
			fsr_log( $post_id, 'img', 'warn', 'No se pudo generar la placa Story: ' . $story_img->get_error_message() );
			$story_img = null;
		}
	}

	$fb_sched_ts = $manual ? 0 : (int) get_post_meta( $post_id, '_fsr_fb_sched_ts', true );
	$carousel    = ! empty( $o['ig_carousel'] ) ? fsr_gallery_image_urls( $post_id ) : array();

	$targets = array(
		'fb'       => array(
			'label'   => 'Facebook',
			'enabled' => ! empty( $o['fb_on'] ),
			'id_ok'   => fsr_is_valid_meta_id( $o['page_id'] ),
		),
		'ig'       => array(
			'label'   => 'Instagram',
			'enabled' => ! empty( $o['ig_on'] ),
			'id_ok'   => fsr_is_valid_meta_id( $o['ig_id'] ),
		),
		'fb_story' => array(
			'label'   => 'FB Story',
			'enabled' => ! empty( $o['fb_story_on'] ),
			'id_ok'   => fsr_is_valid_meta_id( $o['page_id'] ),
		),
		'ig_story' => array(
			'label'   => 'IG Story',
			'enabled' => ! empty( $o['ig_story_on'] ),
			'id_ok'   => fsr_is_valid_meta_id( $o['ig_id'] ),
		),
	);

	$retry   = false;
	$summary = array();

	foreach ( $targets as $net => $cfg ) {
		if ( ! $cfg['enabled'] ) {
			continue;
		}
		$label = $cfg['label'];
		if ( get_post_meta( $post_id, '_fsr_' . $net, true ) ) {
			$summary[] = $label . ': publicado';
			continue;
		}
		if ( ! empty( $o['dry_run'] ) ) {
			$ref_img  = in_array( $net, array( 'fb_story', 'ig_story' ), true ) ? $story_img : $img;
			$img_info = ( $ref_img && isset( $ref_img['url'] ) ) ? ' Imagen: ' . $ref_img['url'] : '';
			fsr_log( $post_id, $net, 'dry', 'Modo prueba: se habría publicado en ' . $label . '.' . $img_info );
			$summary[] = $label . ': prueba (no se publicó)';
			continue;
		}
		if ( empty( $o['token'] ) || ! $cfg['id_ok'] ) {
			fsr_log( $post_id, $net, 'error', 'Faltan el token o un ID válido para ' . $label . ' en los ajustes.' );
			$summary[] = $label . ': faltan datos';
			continue;
		}

		if ( 'fb' === $net ) {
			$r = fsr_post_fb( $post, $img, $o, $fb_sched_ts );
		} elseif ( 'ig' === $net ) {
			$r = fsr_post_ig( $post, $img, $o, $carousel );
		} elseif ( 'fb_story' === $net ) {
			$r = fsr_post_fb_story( $post, $story_img, $o );
		} else {
			$r = fsr_post_ig_story( $post, $story_img, $o );
		}

		if ( is_wp_error( $r ) ) {
			$d = $r->get_error_data();
			fsr_log( $post_id, $net, 'error', $r->get_error_message() . ( empty( $d['fatal'] ) ? '' : ' (no se reintenta)' ) );
			$summary[] = $label . ': error';
			if ( empty( $d['fatal'] ) ) {
				$retry = true;
			}
		} else {
			update_post_meta( $post_id, '_fsr_' . $net, $r );
			if ( 'fb' === $net ) {
				delete_post_meta( $post_id, '_fsr_fb_sched_ts' );
			}
			fsr_log( $post_id, $net, 'ok', 'Publicado en ' . $label . ' (' . $r . ').' );
			$summary[] = $label . ': publicado';
		}
	}

	update_post_meta( $post_id, '_fsr_status', implode( ' · ', $summary ) . ' — ' . wp_date( 'd/m H:i' ) );
	fsr_release_lock( $post_id );

	if ( $retry && $attempt < 3 ) {
		wp_schedule_single_event( time() + 300 * $attempt, 'fsr_run', array( $post_id, $attempt + 1 ) );
	}
}
