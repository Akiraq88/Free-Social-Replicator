<?php
/**
 * Free Social Replicator (FSR)
 * Cliente HTTP de Meta Graph API y funciones de publicación en Facebook e Instagram.
 *
 * @package FSR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Valida que un identificador de Página o cuenta de Instagram de Meta sea estrictamente numérico.
 *
 * @param mixed $id Identificador a validar.
 * @return bool True si cumple formato numérico seguro.
 */
function fsr_is_valid_meta_id( $id ) {
	return (bool) preg_match( '/^\d{5,30}$/', trim( (string) $id ) );
}

/**
 * Ejecuta una petición HTTPS autenticada contra Meta Graph API usando cabecera Bearer.
 *
 * @param string $method Método HTTP ('GET', 'POST' o 'DELETE').
 * @param string $path   Ruta relativa dentro de Graph API.
 * @param array  $params Parámetros de consulta o cuerpo.
 * @return array|WP_Error Respuesta decodificada o error.
 */
function fsr_graph( $method, $path, $params = array() ) {
	$o    = fsr_opts();
	$path = ltrim( trim( (string) $path ), '/' );
	if ( '' === $path || preg_match( '#\.\.|[\r\n\0]#', $path ) ) {
		return new WP_Error( 'fsr_badpath', 'Ruta de Meta Graph inválida.', array( 'fatal' => true ) );
	}
	$method = strtoupper( (string) $method );
	$ver    = preg_match( '/^v\d{1,3}\.\d$/', (string) $o['api_ver'] ) ? $o['api_ver'] : 'v25.0';
	$url    = 'https://graph.facebook.com/' . rawurlencode( $ver ) . '/' . $path;

	$headers = array(
		'Accept' => 'application/json',
	);
	if ( ! empty( $o['token'] ) ) {
		$headers['Authorization'] = 'Bearer ' . $o['token'];
	}

	$args = array(
		'method'    => $method,
		'timeout'   => ( 'POST' === $method ) ? 25 : 15,
		'sslverify' => true,
		'headers'   => $headers,
	);

	unset( $params['access_token'] );

	if ( 'GET' === $method ) {
		$res = wp_remote_get( add_query_arg( $params, $url ), $args );
	} elseif ( 'DELETE' === $method ) {
		$res = wp_remote_request( add_query_arg( $params, $url ), $args );
	} else {
		$args['body'] = $params;
		$res          = wp_remote_post( $url, $args );
	}

	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'fsr_http', $res->get_error_message(), array( 'fatal' => false ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$j    = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 200 && $code < 300 && is_array( $j ) && empty( $j['error'] ) ) {
		return $j;
	}
	$msg   = isset( $j['error']['message'] ) ? $j['error']['message'] : 'Respuesta HTTP ' . $code;
	$ecode = isset( $j['error']['code'] ) ? (int) $j['error']['code'] : 0;
	$fatal = in_array( $ecode, array( 190, 10, 100, 102 ), true ) || ( $ecode >= 200 && $ecode < 300 );
	return new WP_Error( 'fsr_api', $msg . ( $ecode ? ' (código ' . $ecode . ')' : '' ), array( 'fatal' => $fatal, 'code' => $ecode ) );
}

/**
 * Verifica y cachea el estado de salud del token contra Meta Graph API.
 *
 * @param bool $force Si es true, omite la caché de 12 horas.
 * @return array Estado con claves 'ok', 'message', 'checked_at'.
 */
function fsr_check_token_health( $force = false ) {
	$o = fsr_opts();
	if ( empty( $o['token'] ) || ! fsr_is_valid_meta_id( $o['page_id'] ) ) {
		return array(
			'ok'         => false,
			'message'    => 'Falta configurar el token o el ID de página.',
			'checked_at' => time(),
			'expires_at' => 0,
			'days_left'  => null,
			'expiring'   => false,
		);
	}
	if ( ! $force ) {
		$cached = get_transient( 'fsr_token_health' );
		if ( is_array( $cached ) && isset( $cached['ok'] ) ) {
			return $cached;
		}
	}

	// Si el usuario definió App ID y App Secret en wp-config.php, consultamos expiración real vía /debug_token.
	if ( defined( 'FSR_META_APP_ID' ) && defined( 'FSR_META_APP_SECRET' ) && '' !== trim( (string) FSR_META_APP_ID ) && '' !== trim( (string) FSR_META_APP_SECRET ) ) {
		$app_token = trim( (string) FSR_META_APP_ID ) . '|' . trim( (string) FSR_META_APP_SECRET );
		$ver       = preg_match( '/^v\d{1,3}\.\d$/', (string) $o['api_ver'] ) ? $o['api_ver'] : 'v25.0';
		$dbg_url   = add_query_arg(
			array( 'input_token' => $o['token'] ),
			'https://graph.facebook.com/' . rawurlencode( $ver ) . '/debug_token'
		);
		$dbg_res   = wp_remote_get(
			$dbg_url,
			array(
				'timeout'   => 15,
				'sslverify' => true,
				'headers'   => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $app_token,
				),
			)
		);
		if ( ! is_wp_error( $dbg_res ) ) {
			$dbg_code = (int) wp_remote_retrieve_response_code( $dbg_res );
			$dbg_json = json_decode( wp_remote_retrieve_body( $dbg_res ), true );
			if ( $dbg_code >= 200 && $dbg_code < 300 && isset( $dbg_json['data'] ) && is_array( $dbg_json['data'] ) ) {
				$data       = $dbg_json['data'];
				$is_valid   = ! empty( $data['is_valid'] );
				$expires_at = isset( $data['expires_at'] ) ? (int) $data['expires_at'] : 0;
				$days_left  = ( $expires_at > 0 ) ? (int) floor( ( $expires_at - time() ) / DAY_IN_SECONDS ) : null;
				$expiring   = ( null !== $days_left && $days_left <= 7 );
				if ( ! $is_valid ) {
					$state = array(
						'ok'         => false,
						'message'    => 'El token de Meta no es válido o expiró. Generá uno nuevo.',
						'checked_at' => time(),
						'expires_at' => $expires_at,
						'days_left'  => $days_left,
						'expiring'   => true,
					);
					set_transient( 'fsr_token_health', $state, 2 * HOUR_IN_SECONDS );
					return $state;
				}
				$msg = ( 0 === $expires_at )
					? 'Token válido (sin vencimiento).'
					: 'Token válido. Expira en ' . max( 0, (int) $days_left ) . ' días.';
				if ( $expiring ) {
					$msg = 'El token de Meta vence en ' . max( 0, (int) $days_left ) . ' días. Renovalo antes de que corte las publicaciones.';
				}
				$state = array(
					'ok'         => true,
					'message'    => $msg,
					'checked_at' => time(),
					'expires_at' => $expires_at,
					'days_left'  => $days_left,
					'expiring'   => $expiring,
				);
				set_transient( 'fsr_token_health', $state, 12 * HOUR_IN_SECONDS );
				return $state;
			}
		}
	}

	$r = fsr_graph( 'GET', $o['page_id'], array( 'fields' => 'id,name' ) );
	if ( is_wp_error( $r ) ) {
		$state = array(
			'ok'         => false,
			'message'    => fsr_scrub( $r->get_error_message() ),
			'checked_at' => time(),
			'expires_at' => 0,
			'days_left'  => null,
			'expiring'   => false,
		);
		set_transient( 'fsr_token_health', $state, 2 * HOUR_IN_SECONDS );
		return $state;
	}
	$state = array(
		'ok'         => true,
		'message'    => 'Conectado a "' . ( isset( $r['name'] ) ? $r['name'] : $o['page_id'] ) . '".',
		'checked_at' => time(),
		'expires_at' => 0,
		'days_left'  => null,
		'expiring'   => false,
	);
	set_transient( 'fsr_token_health', $state, 12 * HOUR_IN_SECONDS );
	return $state;
}

/**
 * Consulta y cachea (1 hora) métricas básicas de interacción de un post ya publicado en FB/IG.
 *
 * @param int $post_id ID de la entrada en WordPress.
 * @return array Métricas con claves opcionales 'fb' y 'ig'.
 */
function fsr_fetch_insights( $post_id ) {
	$o = fsr_opts();
	if ( empty( $o['token'] ) || ! empty( $o['dry_run'] ) ) {
		return array();
	}
	$fb_id = (string) get_post_meta( $post_id, '_fsr_fb', true );
	$ig_id = (string) get_post_meta( $post_id, '_fsr_ig', true );
	if ( ( '' === $fb_id || 'ok' === $fb_id ) && '' === $ig_id ) {
		return array();
	}
	$cache_key = 'fsr_insights_' . (int) $post_id;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$out = array();
	if ( '' !== $fb_id && 'ok' !== $fb_id && preg_match( '/^[0-9_]+$/', $fb_id ) ) {
		$fb = fsr_graph( 'GET', $fb_id, array( 'fields' => 'reactions.summary(total_count).limit(0),comments.summary(total_count).limit(0)' ) );
		if ( is_array( $fb ) ) {
			$out['fb'] = array(
				'reactions' => isset( $fb['reactions']['summary']['total_count'] ) ? (int) $fb['reactions']['summary']['total_count'] : 0,
				'comments'  => isset( $fb['comments']['summary']['total_count'] ) ? (int) $fb['comments']['summary']['total_count'] : 0,
			);
		}
	}
	if ( '' !== $ig_id && fsr_is_valid_meta_id( $ig_id ) ) {
		$ig = fsr_graph( 'GET', $ig_id, array( 'fields' => 'like_count,comments_count' ) );
		if ( is_array( $ig ) ) {
			$out['ig'] = array(
				'likes'    => isset( $ig['like_count'] ) ? (int) $ig['like_count'] : 0,
				'comments' => isset( $ig['comments_count'] ) ? (int) $ig['comments_count'] : 0,
			);
		}
	}
	set_transient( $cache_key, $out, HOUR_IN_SECONDS );
	return $out;
}

/**
 * Espera brevemente a que un contenedor de medios de Instagram pase a estado FINISHED.
 *
 * @param string $container_id ID del contenedor en Instagram Graph.
 * @param int    $max_checks   Cantidad máxima de consultas (acotado para Hostinger/LiteSpeed).
 * @return true|WP_Error True si está listo, WP_Error si sigue procesando o falló.
 */
function fsr_wait_ig_container( $container_id, $max_checks = 4 ) {
	$container_id = trim( (string) $container_id );
	if ( ! fsr_is_valid_meta_id( $container_id ) ) {
		return new WP_Error( 'fsr_ig_cid', 'ID de contenedor de Instagram inválido.', array( 'fatal' => true ) );
	}
	for ( $i = 0; $i < $max_checks; $i++ ) {
		$s = fsr_graph( 'GET', $container_id, array( 'fields' => 'status_code' ) );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$status = isset( $s['status_code'] ) ? $s['status_code'] : '';
		if ( 'FINISHED' === $status ) {
			return true;
		}
		if ( 'ERROR' === $status || 'EXPIRED' === $status ) {
			return new WP_Error( 'fsr_ig_rejected', 'Instagram no aceptó el medio (estado ' . $status . ').', array( 'fatal' => false, 'clear_container' => true ) );
		}
		if ( $i < $max_checks - 1 ) {
			sleep( 2 );
		}
	}
	return new WP_Error( 'fsr_ig_pending', 'Instagram continúa procesando el medio. Se reintentará en breve.', array( 'fatal' => false ) );
}

/**
 * Publica la nota en Facebook (foto con placa o enlace) con soporte para primer comentario y programación nativa.
 *
 * @param WP_Post    $post        Entrada de WordPress.
 * @param array|null $img         Datos de imagen generada ('path', 'url') o null.
 * @param array      $o           Opciones del plugin.
 * @param int        $schedule_ts Timestamp futuro (>= 10 min) para programación nativa, o 0 para publicar ya.
 * @return string|WP_Error ID del post en Facebook o error.
 */
function fsr_post_fb( $post, $img, $o, $schedule_ts = 0 ) {
	if ( ! fsr_is_valid_meta_id( $o['page_id'] ) ) {
		return new WP_Error( 'fsr_badid', 'El ID de página de Facebook es inválido.', array( 'fatal' => true ) );
	}
	$custom_mode = get_post_meta( $post->ID, '_fsr_fb_mode', true );
	$fb_mode     = in_array( $custom_mode, array( 'photo', 'link' ), true ) ? $custom_mode : $o['fb_mode'];

	$custom_txt = trim( (string) get_post_meta( $post->ID, '_fsr_custom_fb', true ) );
	$caption    = ( '' !== $custom_txt ) ? mb_substr( $custom_txt, 0, 2200 ) : fsr_caption( $post, $o['tpl_fb'], $o );

	$params      = array( 'message' => $caption );
	$is_sched    = ( $schedule_ts >= time() + 600 );
	$target_path = '';

	if ( 'link' === $fb_mode ) {
		$params['link'] = get_permalink( $post );
		$target_path    = $o['page_id'] . '/feed';
	} else {
		if ( ! $img || ! isset( $img['url'] ) ) {
			return new WP_Error( 'fsr_noimg', 'No hay imagen disponible para publicar en Facebook.' );
		}
		$params['url'] = $img['url'];
		$target_path   = $o['page_id'] . '/photos';
	}

	if ( $is_sched ) {
		$params['published']              = 'false';
		$params['scheduled_publish_time'] = (int) $schedule_ts;
	} elseif ( 'photo' === $fb_mode ) {
		$params['published'] = 'true';
	}

	$r = fsr_graph( 'POST', $target_path, $params );
	if ( is_wp_error( $r ) ) {
		return $r;
	}

	$fb_id = isset( $r['post_id'] ) ? $r['post_id'] : ( isset( $r['id'] ) ? $r['id'] : 'ok' );

	// Primer comentario automático con el enlace cuando se publica inmediatamente en modo foto.
	if ( 'photo' === $fb_mode && ! $is_sched && ! empty( $o['fb_first_comment'] ) && 'ok' !== $fb_id ) {
		$comment_tpl = ! empty( $o['fb_comment_tpl'] ) ? $o['fb_comment_tpl'] : 'Leé la nota completa 👉 {enlace}';
		$comment_msg = fsr_caption( $post, $comment_tpl, $o );
		if ( '' !== trim( $comment_msg ) ) {
			$cr = fsr_graph( 'POST', $fb_id . '/comments', array( 'message' => $comment_msg ) );
			if ( is_wp_error( $cr ) ) {
				fsr_log( $post->ID, 'fb', 'warn', 'Publicado en FB, pero falló el primer comentario: ' . $cr->get_error_message() );
			}
		}
	}

	return $fb_id;
}

/**
 * Publica una Historia (Story) de foto en la Página de Facebook.
 *
 * @param WP_Post $post      Entrada de WordPress.
 * @param array   $story_img Imagen vertical 1080x1920 ('path', 'url').
 * @param array   $o         Opciones del plugin.
 * @return string|WP_Error ID de la historia o error.
 */
function fsr_post_fb_story( $post, $story_img, $o ) {
	if ( ! fsr_is_valid_meta_id( $o['page_id'] ) ) {
		return new WP_Error( 'fsr_badid', 'El ID de página de Facebook es inválido.', array( 'fatal' => true ) );
	}
	if ( ! $story_img || ! isset( $story_img['url'] ) ) {
		return new WP_Error( 'fsr_noimg', 'No hay imagen vertical disponible para Facebook Story.' );
	}
	$up = fsr_graph(
		'POST',
		$o['page_id'] . '/photos',
		array(
			'url'       => $story_img['url'],
			'published' => 'false',
		)
	);
	if ( is_wp_error( $up ) ) {
		return $up;
	}
	$photo_id = isset( $up['id'] ) ? $up['id'] : '';
	if ( '' === $photo_id ) {
		return new WP_Error( 'fsr_fb_story', 'Meta no devolvió photo_id para la Story de Facebook.' );
	}
	$st = fsr_graph( 'POST', $o['page_id'] . '/photo_stories', array( 'photo_id' => $photo_id ) );
	if ( is_wp_error( $st ) ) {
		return $st;
	}
	return isset( $st['post_id'] ) ? $st['post_id'] : ( isset( $st['id'] ) ? $st['id'] : $photo_id );
}

/**
 * Publica en Instagram (imagen única o carrusel cuando hay varias imágenes).
 *
 * @param WP_Post $post          Entrada de WordPress.
 * @param array   $img           Imagen principal generada ('path', 'url').
 * @param array   $o             Opciones del plugin.
 * @param array   $carousel_urls URLs adicionales de la galería/adjuntos para carrusel.
 * @return string|WP_Error ID de publicación en Instagram o error.
 */
function fsr_post_ig( $post, $img, $o, $carousel_urls = array() ) {
	if ( ! fsr_is_valid_meta_id( $o['ig_id'] ) ) {
		return new WP_Error( 'fsr_badid', 'El ID de Instagram es inválido.', array( 'fatal' => true ) );
	}
	if ( ! $img || ! isset( $img['url'] ) ) {
		return new WP_Error( 'fsr_noimg', 'Instagram requiere una imagen para publicar.' );
	}

	$pid        = $post->ID;
	$custom_txt = trim( (string) get_post_meta( $pid, '_fsr_custom_ig', true ) );
	$caption    = ( '' !== $custom_txt ) ? mb_substr( $custom_txt, 0, 2200 ) : fsr_caption( $post, $o['tpl_ig'], $o );
	$cid        = get_post_meta( $pid, '_fsr_ig_container', true );

	if ( ! $cid ) {
		$all_urls = array_values( array_unique( array_filter( array_merge( array( $img['url'] ), (array) $carousel_urls ) ) ) );
		if ( ! empty( $o['ig_carousel'] ) && count( $all_urls ) >= 2 ) {
			$all_urls  = array_slice( $all_urls, 0, 10 );
			$child_ids = array();
			foreach ( $all_urls as $item_url ) {
				$cr = fsr_graph(
					'POST',
					$o['ig_id'] . '/media',
					array(
						'image_url'        => $item_url,
						'is_carousel_item' => 'true',
					)
				);
				if ( is_wp_error( $cr ) ) {
					return $cr;
				}
				$child_ids[] = $cr['id'];
			}
			$parent = fsr_graph(
				'POST',
				$o['ig_id'] . '/media',
				array(
					'media_type' => 'CAROUSEL',
					'children'   => implode( ',', $child_ids ),
					'caption'    => $caption,
				)
			);
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
			$cid = $parent['id'];
		} else {
			$r = fsr_graph(
				'POST',
				$o['ig_id'] . '/media',
				array(
					'image_url' => $img['url'],
					'caption'   => $caption,
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$cid = $r['id'];
		}
		update_post_meta( $pid, '_fsr_ig_container', $cid );
	}

	$ready = fsr_wait_ig_container( $cid, 4 );
	if ( is_wp_error( $ready ) ) {
		$err_data = $ready->get_error_data();
		if ( is_array( $err_data ) && ! empty( $err_data['clear_container'] ) ) {
			delete_post_meta( $pid, '_fsr_ig_container' );
		}
		return $ready;
	}

	$r = fsr_graph( 'POST', $o['ig_id'] . '/media_publish', array( 'creation_id' => $cid ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	delete_post_meta( $pid, '_fsr_ig_container' );
	return $r['id'];
}

/**
 * Publica una Historia (Story) en Instagram Professional.
 *
 * @param WP_Post $post      Entrada de WordPress.
 * @param array   $story_img Imagen vertical 1080x1920 ('path', 'url').
 * @param array   $o         Opciones del plugin.
 * @return string|WP_Error ID de la Story o error.
 */
function fsr_post_ig_story( $post, $story_img, $o ) {
	if ( ! fsr_is_valid_meta_id( $o['ig_id'] ) ) {
		return new WP_Error( 'fsr_badid', 'El ID de Instagram es inválido.', array( 'fatal' => true ) );
	}
	if ( ! $story_img || ! isset( $story_img['url'] ) ) {
		return new WP_Error( 'fsr_noimg', 'No hay imagen vertical disponible para Instagram Story.' );
	}
	$pid = $post->ID;
	$cid = get_post_meta( $pid, '_fsr_ig_story_container', true );
	if ( ! $cid ) {
		$r = fsr_graph(
			'POST',
			$o['ig_id'] . '/media',
			array(
				'image_url'  => $story_img['url'],
				'media_type' => 'STORIES',
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$cid = $r['id'];
		update_post_meta( $pid, '_fsr_ig_story_container', $cid );
	}

	$ready = fsr_wait_ig_container( $cid, 4 );
	if ( is_wp_error( $ready ) ) {
		$err_data = $ready->get_error_data();
		if ( is_array( $err_data ) && ! empty( $err_data['clear_container'] ) ) {
			delete_post_meta( $pid, '_fsr_ig_story_container' );
		}
		return $ready;
	}

	$pub = fsr_graph( 'POST', $o['ig_id'] . '/media_publish', array( 'creation_id' => $cid ) );
	if ( is_wp_error( $pub ) ) {
		return $pub;
	}
	delete_post_meta( $pid, '_fsr_ig_story_container' );
	return $pub['id'];
}
