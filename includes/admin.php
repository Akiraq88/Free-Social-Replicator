<?php
/**
 * Free Social Replicator (FSR)
 * Interfaz de administración, Metabox por entrada, acciones seguras y página de ajustes.
 *
 * @package FSR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ======================================================================
 * Redirecciones y acciones administrativas seguras
 * ====================================================================== */

/**
 * Redirige de vuelta a la página previa o al panel de ajustes del plugin.
 *
 * @param string $default URL de respaldo.
 * @return void
 */
function fsr_back( $default = '' ) {
	$to = wp_get_referer();
	wp_safe_redirect( $to ? $to : ( $default ? $default : admin_url( 'options-general.php?page=fsr' ) ) );
	exit;
}

add_action( 'wp_ajax_fsr_now', 'fsr_ajax_now' );
/**
 * Publica o reintenta una entrada vía AJAX POST con nonce y verificación de permisos.
 *
 * @return void
 */
function fsr_ajax_now() {
	check_ajax_referer( 'fsr_metabox_actions', 'nonce' );
	$pid = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
	if ( ! $pid || ! in_array( get_post_type( $pid ), fsr_allowed_post_types(), true ) || ! current_user_can( 'edit_post', $pid ) ) {
		wp_send_json_error( array( 'message' => 'No autorizado.' ), 403 );
	}
	fsr_release_lock( $pid );
	fsr_run( $pid, 1, true );
	$status = (string) get_post_meta( $pid, '_fsr_status', true );
	wp_send_json_success( array( 'status' => $status ) );
}

add_action( 'wp_ajax_fsr_reset', 'fsr_ajax_reset' );
/**
 * Borra los metadatos de publicación de una entrada vía AJAX POST.
 *
 * @return void
 */
function fsr_ajax_reset() {
	check_ajax_referer( 'fsr_metabox_actions', 'nonce' );
	$pid = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
	if ( ! $pid || ! in_array( get_post_type( $pid ), fsr_allowed_post_types(), true ) || ! current_user_can( 'edit_post', $pid ) ) {
		wp_send_json_error( array( 'message' => 'No autorizado.' ), 403 );
	}
	$keys = array( '_fsr_fb', '_fsr_ig', '_fsr_fb_story', '_fsr_ig_story', '_fsr_ig_container', '_fsr_ig_story_container', '_fsr_fb_sched_ts', '_fsr_status' );
	foreach ( $keys as $k ) {
		delete_post_meta( $pid, $k );
	}
	wp_send_json_success( array( 'message' => 'Registro borrado. Ya se puede volver a publicar.' ) );
}

add_action( 'admin_post_fsr_preview', 'fsr_admin_preview' );
/**
 * Sirve la vista previa de la placa generada (solo lectura, con verificación de ruta segura).
 *
 * @return void
 */
function fsr_admin_preview() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$pid = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
	if ( ! $pid || ! in_array( get_post_type( $pid ), fsr_allowed_post_types(), true ) || ! current_user_can( 'edit_post', $pid ) ) {
		wp_die( esc_html__( 'No autorizado.', 'free-social-replicator' ) );
	}
	check_admin_referer( 'fsr_preview_' . $pid );
	$variant = ( isset( $_GET['variant'] ) && 'story' === sanitize_key( wp_unslash( $_GET['variant'] ) ) ) ? 'story' : 'feed';
	$img = fsr_make_image( $pid, $variant );
	if ( is_wp_error( $img ) ) {
		wp_die( esc_html( $img->get_error_message() ) );
	}
	$valid_path = fsr_validate_upload_path( $img['path'] );
	if ( '' === $valid_path ) {
		wp_die( esc_html__( 'Ruta de imagen inválida.', 'free-social-replicator' ) );
	}
	nocache_headers();
	header( 'Content-Type: image/jpeg' );
	header( 'X-Content-Type-Options: nosniff' );
	$fsize = @filesize( $valid_path );
	if ( false !== $fsize ) {
		header( 'Content-Length: ' . (int) $fsize );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	readfile( $valid_path );
	exit;
}

add_action( 'admin_post_fsr_save', 'fsr_admin_save' );
/**
 * Valida, sanitiza y guarda los ajustes del plugin cifrando el token en reposo.
 *
 * @return void
 */
function fsr_admin_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No autorizado.', 'free-social-replicator' ) );
	}
	check_admin_referer( 'fsr_save' );

	$raw_opt = get_option( 'fsr_opts', array() );
	$old_dec = fsr_opts();
	$p       = wp_unslash( $_POST );
	$new     = is_array( $raw_opt ) ? wp_parse_args( $raw_opt, fsr_defaults() ) : fsr_defaults();

	$new['dry_run']          = empty( $p['dry_run'] ) ? '0' : '1';
	$new['fb_on']            = empty( $p['fb_on'] ) ? '0' : '1';
	$new['ig_on']            = empty( $p['ig_on'] ) ? '0' : '1';
	$new['fb_first_comment'] = empty( $p['fb_first_comment'] ) ? '0' : '1';
	$new['fb_native_sched']  = empty( $p['fb_native_sched'] ) ? '0' : '1';
	$new['fb_story_on']      = empty( $p['fb_story_on'] ) ? '0' : '1';
	$new['ig_story_on']      = empty( $p['ig_story_on'] ) ? '0' : '1';
	$new['ig_carousel']      = empty( $p['ig_carousel'] ) ? '0' : '1';
	$new['sync_delete']      = empty( $p['sync_delete'] ) ? '0' : '1';
	$new['show_cat']         = empty( $p['show_cat'] ) ? '0' : '1';
	$new['show_footer']      = empty( $p['show_footer'] ) ? '0' : '1';

	$new['page_id'] = preg_replace( '/[^0-9]/', '', isset( $p['page_id'] ) ? (string) $p['page_id'] : '' );
	$new['ig_id']   = preg_replace( '/[^0-9]/', '', isset( $p['ig_id'] ) ? (string) $p['ig_id'] : '' );

	if ( isset( $p['token'] ) ) {
		$sanitized_token = preg_replace( '/\s+/', '', sanitize_text_field( (string) $p['token'] ) );
		if ( '' !== $sanitized_token ) {
			$new['token'] = fsr_encrypt_token( $sanitized_token );
		} elseif ( '' !== $old_dec['token'] && ! defined( 'FSR_META_TOKEN' ) ) {
			// Re-cifra automáticamente tokens legados en texto plano al guardar ajustes.
			$new['token'] = fsr_encrypt_token( $old_dec['token'] );
		}
	}
	if ( ! empty( $p['clear_token'] ) ) {
		$new['token'] = '';
	}

	$api_ver_input  = isset( $p['api_ver'] ) ? sanitize_text_field( (string) $p['api_ver'] ) : '';
	$new['api_ver'] = preg_match( '/^v\d{1,3}\.\d$/', $api_ver_input ) ? $api_ver_input : $old_dec['api_ver'];
	$new['delay']   = max( 1, min( 120, (int) ( isset( $p['delay'] ) ? $p['delay'] : 3 ) ) );
	$new['max_age'] = max( 1, min( 168, (int) ( isset( $p['max_age'] ) ? $p['max_age'] : 24 ) ) );
	$new['fb_mode'] = ( isset( $p['fb_mode'] ) && 'link' === $p['fb_mode'] ) ? 'link' : 'photo';
	$new['img_fmt'] = ( isset( $p['img_fmt'] ) && 'square' === $p['img_fmt'] ) ? 'square' : 'portrait';

	$new['tpl_fb']         = sanitize_textarea_field( isset( $p['tpl_fb'] ) ? (string) $p['tpl_fb'] : $old_dec['tpl_fb'] );
	$new['tpl_ig']         = sanitize_textarea_field( isset( $p['tpl_ig'] ) ? (string) $p['tpl_ig'] : $old_dec['tpl_ig'] );
	$new['fb_comment_tpl'] = sanitize_text_field( isset( $p['fb_comment_tpl'] ) ? (string) $p['fb_comment_tpl'] : $old_dec['fb_comment_tpl'] );
	$new['hashtags']       = sanitize_text_field( isset( $p['hashtags'] ) ? (string) $p['hashtags'] : $old_dec['hashtags'] );
	$new['cat_hashtags']   = sanitize_textarea_field( isset( $p['cat_hashtags'] ) ? (string) $p['cat_hashtags'] : $old_dec['cat_hashtags'] );

	$color_keys = array( 'color_bg', 'color_cat', 'color_accent', 'color_title', 'color_footer' );
	$defaults   = fsr_defaults();
	foreach ( $color_keys as $ck ) {
		$hex        = isset( $p[ $ck ] ) ? sanitize_hex_color( (string) $p[ $ck ] ) : '';
		$new[ $ck ] = $hex ? $hex : $defaults[ $ck ];
	}
	$allowed_logo_pos    = array( 'top-left', 'top-center', 'top-right', 'none' );
	$logo_pos_in         = isset( $p['logo_pos'] ) ? sanitize_key( (string) $p['logo_pos'] ) : 'top-left';
	$new['logo_pos']     = in_array( $logo_pos_in, $allowed_logo_pos, true ) ? $logo_pos_in : 'top-left';
	$new['grad_opacity'] = max( 30, min( 100, (int) ( isset( $p['grad_opacity'] ) ? $p['grad_opacity'] : 97 ) ) );
	$new['cleanup_days'] = max( 0, min( 365, (int) ( isset( $p['cleanup_days'] ) ? $p['cleanup_days'] : 30 ) ) );

	$pt_in      = ( isset( $p['post_types'] ) && is_array( $p['post_types'] ) ) ? $p['post_types'] : array( 'post' );
	$valid_pts  = get_post_types( array( 'public' => true ), 'names' );
	$clean_pts  = array();
	foreach ( $pt_in as $pt_raw ) {
		$pt_slug = sanitize_key( (string) $pt_raw );
		if ( 'attachment' !== $pt_slug && in_array( $pt_slug, $valid_pts, true ) ) {
			$clean_pts[] = $pt_slug;
		}
	}
	$new['post_types'] = empty( $clean_pts ) ? array( 'post' ) : array_values( array_unique( $clean_pts ) );

	update_option( 'fsr_opts', $new, false );
	delete_transient( 'fsr_token_health' );
	if ( function_exists( 'fsr_schedule_weekly_cleanup' ) ) {
		fsr_schedule_weekly_cleanup();
	}
	fsr_notice( 'success', 'Ajustes guardados.' );
	fsr_back();
}

add_action( 'admin_post_fsr_cleanup', 'fsr_admin_cleanup' );
/**
 * Ejecuta manualmente la limpieza de placas antiguas en uploads/fsr/ vía POST.
 *
 * @return void
 */
function fsr_admin_cleanup() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No autorizado.', 'free-social-replicator' ) );
	}
	check_admin_referer( 'fsr_cleanup' );
	$o    = fsr_opts();
	$days = (int) $o['cleanup_days'] > 0 ? (int) $o['cleanup_days'] : 30;
	$res  = fsr_cleanup_old_images( $days );
	$kb   = round( $res['freed'] / 1024, 1 );
	fsr_notice( 'success', 'Limpieza completada: ' . $res['deleted'] . ' placas eliminadas (' . $kb . ' KB liberados) con antigüedad > ' . $days . ' días.' );
	fsr_back();
}

add_action( 'admin_post_fsr_test', 'fsr_admin_test' );
/**
 * Prueba la conexión con Meta Graph API vía POST y autodetecta la cuenta de Instagram vinculada.
 *
 * @return void
 */
function fsr_admin_test() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No autorizado.', 'free-social-replicator' ) );
	}
	check_admin_referer( 'fsr_test' );
	$o = fsr_opts();
	if ( empty( $o['token'] ) || ! fsr_is_valid_meta_id( $o['page_id'] ) ) {
		fsr_notice( 'error', 'Cargá primero un ID de página válido y el token, y guardá los ajustes.' );
		fsr_back();
	}
	$r = fsr_graph( 'GET', $o['page_id'], array( 'fields' => 'name,instagram_business_account{id,username}' ) );
	if ( is_wp_error( $r ) ) {
		fsr_notice( 'error', 'No se pudo conectar: ' . fsr_scrub( $r->get_error_message() ) );
		fsr_back();
	}
	delete_transient( 'fsr_token_health' );
	$msg = 'Facebook conectado: página "' . ( isset( $r['name'] ) ? $r['name'] : '?' ) . '".';
	if ( ! empty( $r['instagram_business_account']['id'] ) ) {
		$ig   = $r['instagram_business_account'];
		$msg .= ' Instagram vinculado: @' . ( isset( $ig['username'] ) ? $ig['username'] : '?' ) . ' (ID ' . $ig['id'] . ').';
		if ( $o['ig_id'] !== $ig['id'] ) {
			$raw_opt = get_option( 'fsr_opts', array() );
			if ( is_array( $raw_opt ) ) {
				$raw_opt['ig_id'] = preg_replace( '/[^0-9]/', '', (string) $ig['id'] );
				update_option( 'fsr_opts', $raw_opt, false );
				$msg .= ' El ID de Instagram se guardó solo.';
			}
		}
	} else {
		$msg .= ' Esa página no tiene una cuenta de Instagram profesional vinculada.';
	}
	fsr_notice( 'success', $msg );
	fsr_back();
}

/* ======================================================================
 * Cuadro en la edición de la nota (Metabox) y columna del listado
 * ====================================================================== */

add_action( 'add_meta_boxes', 'fsr_add_metabox' );
/**
 * Registra el metabox de Free Social Replicator en el editor de entradas.
 *
 * @return void
 */
function fsr_add_metabox() {
	foreach ( fsr_allowed_post_types() as $pt ) {
		add_meta_box( 'fsr_metabox', 'Free Social Replicator', 'fsr_metabox', $pt, 'side', 'default' );
	}
}

/**
 * Renderiza el metabox de control por entrada.
 *
 * @param WP_Post $post Entrada actual.
 * @return void
 */
function fsr_metabox( $post ) {
	wp_nonce_field( 'fsr_meta', 'fsr_meta_nonce' );
	$skip         = get_post_meta( $post->ID, '_fsr_skip', true );
	$status       = get_post_meta( $post->ID, '_fsr_status', true );
	$fb_mode_meta = get_post_meta( $post->ID, '_fsr_fb_mode', true );
	$custom_title = get_post_meta( $post->ID, '_fsr_custom_title', true );
	$custom_fb    = get_post_meta( $post->ID, '_fsr_custom_fb', true );
	$custom_ig    = get_post_meta( $post->ID, '_fsr_custom_ig', true );
	$o            = fsr_opts();
	?>
	<p><label><input type="checkbox" name="fsr_skip" value="1" <?php checked( $skip, '1' ); ?>> No publicar esta nota en redes</label></p>
	<?php if ( ! empty( $o['dry_run'] ) ) : ?>
		<p style="color:#b45309"><strong>Modo prueba activo:</strong> no se publica nada de verdad.</p>
	<?php endif; ?>
	<?php if ( $status ) : ?>
		<p><strong>Estado:</strong> <?php echo esc_html( $status ); ?></p>
	<?php endif; ?>

	<details style="margin:8px 0">
		<summary style="cursor:pointer;font-weight:600">Personalizar esta nota</summary>
		<p style="margin-top:8px">
			<label for="fsr_fb_mode"><strong>Modo Facebook:</strong></label><br>
			<select id="fsr_fb_mode" name="fsr_fb_mode" style="width:100%">
				<option value="" <?php selected( $fb_mode_meta, '' ); ?>>Usar ajuste global</option>
				<option value="photo" <?php selected( $fb_mode_meta, 'photo' ); ?>>Imagen con placa + texto</option>
				<option value="link" <?php selected( $fb_mode_meta, 'link' ); ?>>Solo enlace (tarjeta OG)</option>
			</select>
		</p>
		<p>
			<label for="fsr_custom_title"><strong>Título corto en la placa:</strong></label><br>
			<input type="text" id="fsr_custom_title" name="fsr_custom_title" value="<?php echo esc_attr( $custom_title ); ?>" placeholder="Opcional (usa el título de la nota)" style="width:100%">
		</p>
		<p>
			<label for="fsr_custom_fb"><strong>Texto propio para Facebook:</strong></label><br>
			<textarea id="fsr_custom_fb" name="fsr_custom_fb" rows="3" placeholder="Opcional (usa plantilla global)" style="width:100%"><?php echo esc_textarea( $custom_fb ); ?></textarea>
		</p>
		<p>
			<label for="fsr_custom_ig"><strong>Texto propio para Instagram:</strong></label><br>
			<textarea id="fsr_custom_ig" name="fsr_custom_ig" rows="3" placeholder="Opcional (usa plantilla global)" style="width:100%"><?php echo esc_textarea( $custom_ig ); ?></textarea>
		</p>
	</details>

	<?php if ( 'publish' === $post->post_status ) : ?>
		<?php
		$insights = function_exists( 'fsr_fetch_insights' ) ? fsr_fetch_insights( $post->ID ) : array();
		if ( ! empty( $insights ) ) :
			?>
			<p style="font-size:12px;color:#374151;background:#f3f4f6;padding:6px 8px;border-radius:4px">
				<strong>Métricas:</strong>
				<?php if ( isset( $insights['fb'] ) ) : ?>
					<br>FB: <?php echo (int) $insights['fb']['reactions']; ?> reacciones · <?php echo (int) $insights['fb']['comments']; ?> comentarios
				<?php endif; ?>
				<?php if ( isset( $insights['ig'] ) ) : ?>
					<br>IG: <?php echo (int) $insights['ig']['likes']; ?> likes · <?php echo (int) $insights['ig']['comments']; ?> comentarios
				<?php endif; ?>
			</p>
		<?php endif; ?>
		<?php
		$ajax_nonce = wp_create_nonce( 'fsr_metabox_actions' );
		$prev_feed  = wp_nonce_url( admin_url( 'admin-post.php?action=fsr_preview&post=' . $post->ID . '&variant=feed' ), 'fsr_preview_' . $post->ID );
		$prev_story = wp_nonce_url( admin_url( 'admin-post.php?action=fsr_preview&post=' . $post->ID . '&variant=story' ), 'fsr_preview_' . $post->ID );
		?>
		<p>
			<button type="button" class="button" id="fsr-btn-now" data-post="<?php echo (int) $post->ID; ?>" data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>">Publicar ahora / reintentar</button>
		</p>
		<p>
			<a href="<?php echo esc_url( $prev_feed ); ?>" target="_blank" rel="noopener">Ver placa Feed</a>
			&nbsp;|&nbsp;
			<a href="<?php echo esc_url( $prev_story ); ?>" target="_blank" rel="noopener">Ver placa Story (9:16)</a>
		</p>
		<p>
			<button type="button" class="button-link-delete" id="fsr-btn-reset" data-post="<?php echo (int) $post->ID; ?>" data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>">Olvidar publicaciones previas</button>
		</p>
		<script>
		(function(){
			function postAction(btn, actionName, confirmMsg) {
				if (!btn) return;
				btn.addEventListener('click', function() {
					if (confirmMsg && !window.confirm(confirmMsg)) return;
					btn.disabled = true;
					var body = new URLSearchParams();
					body.append('action', actionName);
					body.append('post_id', btn.getAttribute('data-post'));
					body.append('nonce', btn.getAttribute('data-nonce'));
					fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
						.then(function(r){ return r.json(); })
						.then(function(res){
							if (res && res.success) {
								window.location.reload();
							} else {
								alert((res && res.data && res.data.message) ? res.data.message : 'Error al ejecutar la acción.');
								btn.disabled = false;
							}
						})
						.catch(function(){
							alert('Error de red al comunicarse con WordPress.');
							btn.disabled = false;
						});
				});
			}
			postAction(document.getElementById('fsr-btn-now'), 'fsr_now', null);
			postAction(document.getElementById('fsr-btn-reset'), 'fsr_reset', 'Se borra el registro de esta nota para poder volver a publicarla. Si ya está publicada, se duplicaría. ¿Seguir?');
		})();
		</script>
	<?php else : ?>
		<p class="description">Al publicar la nota, se enviará a las redes unos minutos después (según los ajustes).</p>
	<?php endif; ?>
	<?php
}

add_action( 'save_post', 'fsr_save_metabox', 10, 1 );
/**
 * Guarda las opciones personalizadas de la entrada desde el metabox.
 *
 * @param int $post_id ID de la entrada.
 * @return void
 */
function fsr_save_metabox( $post_id ) {
	if ( ! in_array( get_post_type( $post_id ), fsr_allowed_post_types(), true ) ) {
		return;
	}
	if ( ! isset( $_POST['fsr_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fsr_meta_nonce'] ) ), 'fsr_meta' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$p = wp_unslash( $_POST );
	if ( empty( $p['fsr_skip'] ) ) {
		delete_post_meta( $post_id, '_fsr_skip' );
	} else {
		update_post_meta( $post_id, '_fsr_skip', '1' );
	}

	$fb_mode = isset( $p['fsr_fb_mode'] ) ? sanitize_key( (string) $p['fsr_fb_mode'] ) : '';
	if ( in_array( $fb_mode, array( 'photo', 'link' ), true ) ) {
		update_post_meta( $post_id, '_fsr_fb_mode', $fb_mode );
	} else {
		delete_post_meta( $post_id, '_fsr_fb_mode' );
	}

	$custom_title = isset( $p['fsr_custom_title'] ) ? sanitize_text_field( (string) $p['fsr_custom_title'] ) : '';
	if ( '' !== $custom_title ) {
		update_post_meta( $post_id, '_fsr_custom_title', $custom_title );
	} else {
		delete_post_meta( $post_id, '_fsr_custom_title' );
	}

	$custom_fb = isset( $p['fsr_custom_fb'] ) ? sanitize_textarea_field( (string) $p['fsr_custom_fb'] ) : '';
	if ( '' !== $custom_fb ) {
		update_post_meta( $post_id, '_fsr_custom_fb', $custom_fb );
	} else {
		delete_post_meta( $post_id, '_fsr_custom_fb' );
	}

	$custom_ig = isset( $p['fsr_custom_ig'] ) ? sanitize_textarea_field( (string) $p['fsr_custom_ig'] ) : '';
	if ( '' !== $custom_ig ) {
		update_post_meta( $post_id, '_fsr_custom_ig', $custom_ig );
	} else {
		delete_post_meta( $post_id, '_fsr_custom_ig' );
	}
}

add_action(
	'admin_init',
	function () {
		foreach ( fsr_allowed_post_types() as $pt ) {
			add_filter(
				'manage_' . $pt . '_posts_columns',
				function ( $cols ) {
					$cols['fsr_social'] = 'Redes (FSR)';
					return $cols;
				}
			);
			add_action(
				'manage_' . $pt . '_posts_custom_column',
				function ( $col, $post_id ) {
					if ( 'fsr_social' !== $col ) {
						return;
					}
					$fb  = get_post_meta( $post_id, '_fsr_fb', true );
					$ig  = get_post_meta( $post_id, '_fsr_ig', true );
					$fbs = get_post_meta( $post_id, '_fsr_fb_story', true );
					$igs = get_post_meta( $post_id, '_fsr_ig_story', true );
					if ( get_post_meta( $post_id, '_fsr_skip', true ) ) {
						echo esc_html__( 'Omitida', 'free-social-replicator' );
					} elseif ( $fb || $ig || $fbs || $igs ) {
						$parts = array();
						if ( $fb ) {
							$parts[] = 'FB ✓';
						}
						if ( $ig ) {
							$parts[] = 'IG ✓';
						}
						if ( $fbs || $igs ) {
							$parts[] = 'Story ✓';
						}
						echo esc_html( implode( ' ', $parts ) );
					} else {
						echo '—';
					}
				},
				10,
				2
			);
		}
	}
);

/* ======================================================================
 * Página de ajustes
 * ====================================================================== */

add_action( 'admin_menu', 'fsr_register_admin_menu' );
/**
 * Registra la página de ajustes en Opciones > Social Replicator.
 *
 * @return void
 */
function fsr_register_admin_menu() {
	add_options_page( 'Free Social Replicator', 'Social Replicator', 'manage_options', 'fsr', 'fsr_settings_page' );
}

/**
 * Renderiza la página de configuración, estado del token, personalización visual y log.
 *
 * @return void
 */
function fsr_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$o       = fsr_opts();
	$log     = get_option( 'fsr_log', array() );
	$gd      = function_exists( 'imagettftext' );
	$last    = get_posts(
		array(
			'numberposts' => 1,
			'post_status' => 'publish',
			'post_type'   => 'post',
		)
	);
	$pending = 0;
	foreach ( (array) _get_cron_array() as $ts => $hooks ) {
		unset( $ts );
		if ( isset( $hooks['fsr_run'] ) ) {
			$pending += count( $hooks['fsr_run'] );
		}
	}
	$token_const  = ( defined( 'FSR_META_TOKEN' ) && '' !== trim( (string) FSR_META_TOKEN ) );
	$token_health = ( ! empty( $o['token'] ) && ! empty( $o['page_id'] ) ) ? fsr_check_token_health( false ) : null;
	$upload_stats = function_exists( 'fsr_uploads_stats' ) ? fsr_uploads_stats() : array( 'count' => 0, 'bytes' => 0 );
	$public_pts   = get_post_types( array( 'public' => true ), 'objects' );
	$enabled_pts  = fsr_allowed_post_types();
	?>
	<div class="wrap">
		<h1>Free Social Replicator <small style="font-weight:normal;font-size:14px">v<?php echo esc_html( FSR_VERSION ); ?></small></h1>
		<?php if ( ! $gd ) : ?>
			<div class="notice notice-error"><p>Este servidor no tiene GD con FreeType, necesario para dibujar el título sobre la imagen. Solicitá a tu proveedor de hosting que lo active.</p></div>
		<?php endif; ?>
		<?php if ( ! empty( $o['dry_run'] ) ) : ?>
			<div class="notice notice-warning"><p><strong>Modo prueba activo.</strong> Las notas nuevas generan la imagen y quedan registradas abajo, pero no se publica nada en Facebook ni Instagram. Desactivalo cuando estés listo.</p></div>
		<?php endif; ?>
		<?php if ( is_array( $token_health ) && empty( $token_health['ok'] ) ) : ?>
			<div class="notice notice-error"><p><strong>Alerta de token Meta:</strong> <?php echo esc_html( $token_health['message'] ); ?></p></div>
		<?php elseif ( is_array( $token_health ) && ! empty( $token_health['expiring'] ) ) : ?>
			<div class="notice notice-warning"><p><strong>Token próximo a vencer:</strong> <?php echo esc_html( $token_health['message'] ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="fsr_save">
			<?php wp_nonce_field( 'fsr_save' ); ?>

			<h2>1. Conexión con Meta Graph API</h2>
			<table class="form-table" role="presentation">
				<tr><th>Modo prueba</th><td><label><input type="checkbox" name="dry_run" value="1" <?php checked( $o['dry_run'], '1' ); ?>> No publicar de verdad (solo generar la imagen y registrar)</label></td></tr>
				<tr><th>Redes activas</th><td>
					<label><input type="checkbox" name="fb_on" value="1" <?php checked( $o['fb_on'], '1' ); ?>> Facebook (Feed)</label> &nbsp;
					<label><input type="checkbox" name="ig_on" value="1" <?php checked( $o['ig_on'], '1' ); ?>> Instagram (Feed)</label><br>
					<label><input type="checkbox" name="fb_story_on" value="1" <?php checked( $o['fb_story_on'], '1' ); ?>> Facebook Stories (9:16)</label> &nbsp;
					<label><input type="checkbox" name="ig_story_on" value="1" <?php checked( $o['ig_story_on'], '1' ); ?>> Instagram Stories (9:16)</label>
				</td></tr>
				<tr><th><label for="page_id">ID de la página de Facebook</label></th><td><input id="page_id" name="page_id" type="text" class="regular-text" value="<?php echo esc_attr( $o['page_id'] ); ?>"></td></tr>
				<tr><th><label for="ig_id">ID de Instagram (profesional)</label></th><td><input id="ig_id" name="ig_id" type="text" class="regular-text" value="<?php echo esc_attr( $o['ig_id'] ); ?>"><p class="description">Si lo dejás vacío, "Probar conexión con Meta" lo detecta desde la página vinculada.</p></td></tr>
				<tr><th><label for="token">Token de acceso de la página</label></th><td>
					<?php if ( $token_const ) : ?>
						<p><strong>Definido vía constante <code>FSR_META_TOKEN</code> en <code>wp-config.php</code></strong> (máxima seguridad; no se guarda en la base de datos).</p>
					<?php else : ?>
						<input id="token" name="token" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $o['token'] ? '(guardado cifrado; escribí uno nuevo para reemplazarlo)' : 'Pegá el token aquí' ); ?>">
						<?php if ( $o['token'] ) : ?><label style="margin-left:8px"><input type="checkbox" name="clear_token" value="1"> Borrar el token guardado</label><?php endif; ?>
						<p class="description">
							Se guarda cifrado en la base de datos (<?php echo esc_html( fsr_token_is_encrypted() ? 'cifrado activo' : 'se cifrará al guardar' ); ?>). Opcionalmente podés definir <code>define( 'FSR_META_TOKEN', '...' );</code> en <code>wp-config.php</code>.
						</p>
					<?php endif; ?>
				</td></tr>
				<tr><th><label for="api_ver">Versión de la API</label></th><td><input id="api_ver" name="api_ver" type="text" class="small-text" value="<?php echo esc_attr( $o['api_ver'] ); ?>"> <span class="description">Ejemplo: v25.0</span></td></tr>
			</table>

			<h2>2. Comportamiento y Automatización</h2>
			<table class="form-table" role="presentation">
				<tr><th>Tipos de contenido (CPTs)</th><td>
					<?php foreach ( $public_pts as $pt_slug => $pt_obj ) : ?>
						<?php
						if ( 'attachment' === $pt_slug ) {
							continue;
						}
						?>
						<label style="margin-right:12px">
							<input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $pt_slug ); ?>" <?php checked( in_array( $pt_slug, $enabled_pts, true ) ); ?>>
							<?php echo esc_html( $pt_obj->labels->name ); ?> (<code><?php echo esc_html( $pt_slug ); ?></code>)
						</label>
					<?php endforeach; ?>
				</td></tr>
				<tr><th><label for="cleanup_days">Retención de placas en disco</label></th><td><input id="cleanup_days" name="cleanup_days" type="number" min="0" max="365" class="small-text" value="<?php echo esc_attr( $o['cleanup_days'] ); ?>"> días <span class="description">(limpieza semanal automática en <code>uploads/fsr/</code>; poné 0 para desactivar)</span></td></tr>
				<tr><th><label for="delay">Esperar antes de publicar</label></th><td><input id="delay" name="delay" type="number" min="1" max="120" class="small-text" value="<?php echo esc_attr( $o['delay'] ); ?>"> minutos <span class="description">(permite corregir la nota recién publicada)</span></td></tr>
				<tr><th><label for="max_age">Ignorar notas más viejas de</label></th><td><input id="max_age" name="max_age" type="number" min="1" max="168" class="small-text" value="<?php echo esc_attr( $o['max_age'] ); ?>"> horas</td></tr>
				<tr><th>Facebook publica</th><td>
					<label><input type="radio" name="fb_mode" value="photo" <?php checked( $o['fb_mode'], 'photo' ); ?>> La imagen con placa + texto</label><br>
					<label><input type="radio" name="fb_mode" value="link" <?php checked( $o['fb_mode'], 'link' ); ?>> Solo el enlace (tarjeta OpenGraph)</label>
				</td></tr>
				<tr><th>Opciones avanzadas de Meta</th><td>
					<label><input type="checkbox" name="fb_first_comment" value="1" <?php checked( $o['fb_first_comment'], '1' ); ?>> En Facebook (modo foto), publicar el enlace en el <strong>primer comentario</strong></label><br>
					<label><input type="checkbox" name="fb_native_sched" value="1" <?php checked( $o['fb_native_sched'], '1' ); ?>> Usar programación nativa de Meta en Facebook cuando la espera sea ≥ 10 min</label><br>
					<label><input type="checkbox" name="ig_carousel" value="1" <?php checked( $o['ig_carousel'], '1' ); ?>> En Instagram, crear <strong>Carrusel</strong> automático si la nota tiene galería/imágenes adjuntas</label><br>
					<label><input type="checkbox" name="sync_delete" value="1" <?php checked( $o['sync_delete'], '1' ); ?>> Eliminar el post de Facebook si la nota vuelve a borrador o papelera</label>
				</td></tr>
				<tr><th><label for="fb_comment_tpl">Texto del primer comentario (FB)</label></th><td><input id="fb_comment_tpl" name="fb_comment_tpl" type="text" class="large-text" value="<?php echo esc_attr( $o['fb_comment_tpl'] ); ?>"></td></tr>
			</table>

			<h2>3. Textos, Variables y Hashtags</h2>
			<table class="form-table" role="presentation">
				<tr><th><label for="tpl_fb">Texto de Facebook</label></th><td><textarea id="tpl_fb" name="tpl_fb" rows="5" class="large-text"><?php echo esc_textarea( $o['tpl_fb'] ); ?></textarea>
					<p class="description">Variables disponibles: <code>{titulo}</code> <code>{resumen}</code> <code>{enlace}</code> <code>{categoria}</code> <code>{hashtags}</code> <code>{tags}</code> <code>{autor}</code> <code>{fecha}</code>.</p></td></tr>
				<tr><th><label for="tpl_ig">Texto de Instagram</label></th><td><textarea id="tpl_ig" name="tpl_ig" rows="6" class="large-text"><?php echo esc_textarea( $o['tpl_ig'] ); ?></textarea></td></tr>
				<tr><th><label for="hashtags">Hashtags por defecto</label></th><td><input id="hashtags" name="hashtags" type="text" class="large-text" value="<?php echo esc_attr( $o['hashtags'] ); ?>"></td></tr>
				<tr><th><label for="cat_hashtags">Hashtags por categoría</label></th><td><textarea id="cat_hashtags" name="cat_hashtags" rows="4" class="large-text" placeholder="Economía => #Economía #Finanzas&#10;Deportes => #Deportes #Fútbol"><?php echo esc_textarea( $o['cat_hashtags'] ); ?></textarea>
					<p class="description">Una línea por categoría con formato <code>Categoría =&gt; #Hashtag1 #Hashtag2</code>. Reemplaza a <code>{hashtags}</code> cuando coincide.</p></td></tr>
			</table>

			<h2>4. Diseño Visual de la Placa</h2>
			<table class="form-table" role="presentation">
				<tr><th>Formato de Feed</th><td>
					<label><input type="radio" name="img_fmt" value="portrait" <?php checked( $o['img_fmt'], 'portrait' ); ?>> Vertical 4:5 (1080×1350)</label> &nbsp;
					<label><input type="radio" name="img_fmt" value="square" <?php checked( $o['img_fmt'], 'square' ); ?>> Cuadrada (1080×1080)</label>
				</td></tr>
				<tr><th>Paleta de colores</th><td>
					<label>Fondo <input type="color" name="color_bg" value="<?php echo esc_attr( $o['color_bg'] ); ?>"></label> &nbsp;
					<label>Categoría <input type="color" name="color_cat" value="<?php echo esc_attr( $o['color_cat'] ); ?>"></label> &nbsp;
					<label>Acento <input type="color" name="color_accent" value="<?php echo esc_attr( $o['color_accent'] ); ?>"></label> &nbsp;
					<label>Título <input type="color" name="color_title" value="<?php echo esc_attr( $o['color_title'] ); ?>"></label> &nbsp;
					<label>Pie <input type="color" name="color_footer" value="<?php echo esc_attr( $o['color_footer'] ); ?>"></label>
					<p class="description">Los filtros PHP (<code>fsr_*_color</code>) siguen teniendo prioridad si un tema los define.</p>
				</td></tr>
				<tr><th><label for="logo_pos">Posición del logo</label></th><td>
					<select id="logo_pos" name="logo_pos">
						<option value="top-left" <?php selected( $o['logo_pos'], 'top-left' ); ?>>Arriba a la izquierda</option>
						<option value="top-center" <?php selected( $o['logo_pos'], 'top-center' ); ?>>Arriba al centro</option>
						<option value="top-right" <?php selected( $o['logo_pos'], 'top-right' ); ?>>Arriba a la derecha</option>
						<option value="none" <?php selected( $o['logo_pos'], 'none' ); ?>>Ocultar logo</option>
					</select>
				</td></tr>
				<tr><th>Elementos visibles</th><td>
					<label><input type="checkbox" name="show_cat" value="1" <?php checked( $o['show_cat'], '1' ); ?>> Mostrar etiqueta de categoría</label> &nbsp;
					<label><input type="checkbox" name="show_footer" value="1" <?php checked( $o['show_footer'], '1' ); ?>> Mostrar dominio del sitio al pie</label>
				</td></tr>
				<tr><th><label for="grad_opacity">Intensidad del degradado</label></th><td><input id="grad_opacity" name="grad_opacity" type="number" min="30" max="100" class="small-text" value="<?php echo esc_attr( $o['grad_opacity'] ); ?>"> %</td></tr>
				<tr><th>Vista previa rápida</th><td>
					<div id="fsr-live-preview" style="position:relative;width:270px;height:338px;border-radius:8px;overflow:hidden;box-shadow:0 4px 16px rgba(0,0,0,.22);background:<?php echo esc_attr( $o['color_bg'] ); ?>;font-family:Poppins,system-ui,sans-serif">
						<div id="fsr-lp-grad" style="position:absolute;inset:0;background:linear-gradient(to bottom,rgba(11,11,13,.45) 0%,rgba(11,11,13,0) 35%,rgba(11,11,13,<?php echo esc_attr( round( (int) $o['grad_opacity'] / 100, 2 ) ); ?>) 100%)"></div>
						<div id="fsr-lp-logo" style="position:absolute;top:14px;left:18px;width:48px;height:28px;border-radius:4px;background:rgba(255,255,255,.88);color:#111;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center">LOGO</div>
						<div style="position:absolute;left:18px;right:18px;bottom:18px">
							<div id="fsr-lp-bar" style="width:28px;height:4px;margin-bottom:6px;background:<?php echo esc_attr( $o['color_accent'] ); ?>"></div>
							<div id="fsr-lp-cat" style="font-size:10px;font-weight:600;letter-spacing:.06em;margin-bottom:4px;color:<?php echo esc_attr( $o['color_cat'] ); ?>">ACTUALIDAD</div>
							<div id="fsr-lp-title" style="font-size:16px;font-weight:700;line-height:1.25;margin-bottom:10px;color:<?php echo esc_attr( $o['color_title'] ); ?>">Título de ejemplo de la nota publicada</div>
							<div id="fsr-lp-footer" style="font-size:10px;color:<?php echo esc_attr( $o['color_footer'] ); ?>"><?php echo esc_html( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></div>
						</div>
					</div>
					<script>
					(function(){
						function q(n){ return document.querySelector('[name="' + n + '"]'); }
						var card = document.getElementById('fsr-live-preview');
						function sync(){
							if (!card) return;
							var checkedFmt = document.querySelector('[name="img_fmt"]:checked');
							card.style.height = (checkedFmt && checkedFmt.value === 'square') ? '270px' : '338px';
							card.style.background = q('color_bg').value;
							document.getElementById('fsr-lp-cat').style.color = q('color_cat').value;
							document.getElementById('fsr-lp-cat').style.display = q('show_cat').checked ? 'block' : 'none';
							document.getElementById('fsr-lp-bar').style.background = q('color_accent').value;
							document.getElementById('fsr-lp-title').style.color = q('color_title').value;
							document.getElementById('fsr-lp-footer').style.color = q('color_footer').value;
							document.getElementById('fsr-lp-footer').style.display = q('show_footer').checked ? 'block' : 'none';
							var op = Math.max(30, Math.min(100, parseInt(q('grad_opacity').value || '97', 10))) / 100;
							document.getElementById('fsr-lp-grad').style.background = 'linear-gradient(to bottom,rgba(11,11,13,.45) 0%,rgba(11,11,13,0) 35%,rgba(11,11,13,' + op + ') 100%)';
							var logo = document.getElementById('fsr-lp-logo');
							var pos = q('logo_pos').value;
							logo.style.display = (pos === 'none') ? 'none' : 'flex';
							logo.style.left = (pos === 'top-right') ? 'auto' : (pos === 'top-center' ? 'calc(50% - 24px)' : '18px');
							logo.style.right = (pos === 'top-right') ? '18px' : 'auto';
						}
						document.querySelectorAll('[name^="color_"],[name="logo_pos"],[name="show_cat"],[name="show_footer"],[name="grad_opacity"],[name="img_fmt"]').forEach(function(el){
							el.addEventListener('input', sync);
							el.addEventListener('change', sync);
						});
						sync();
					})();
					</script>
				</td></tr>
			</table>
			<?php submit_button( 'Guardar ajustes' ); ?>
		</form>

		<h2>Herramientas</h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<input type="hidden" name="action" value="fsr_test">
			<?php wp_nonce_field( 'fsr_test' ); ?>
			<button type="submit" class="button">Probar conexión con Meta</button>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
			<input type="hidden" name="action" value="fsr_cleanup">
			<?php wp_nonce_field( 'fsr_cleanup' ); ?>
			<button type="submit" class="button">Limpiar placas antiguas (<?php echo (int) $upload_stats['count']; ?> · <?php echo esc_html( round( $upload_stats['bytes'] / 1024 / 1024, 2 ) ); ?> MB)</button>
		</form>
		<?php if ( $last ) : ?>
			<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fsr_preview&post=' . $last[0]->ID . '&variant=feed' ), 'fsr_preview_' . $last[0]->ID ) ); ?>">Ver placa Feed (última nota)</a>
			&nbsp;<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=fsr_preview&post=' . $last[0]->ID . '&variant=story' ), 'fsr_preview_' . $last[0]->ID ) ); ?>">Ver placa Story 9:16</a>
		<?php endif; ?>
		<p class="description">Envíos programados en espera: <?php echo (int) $pending; ?>. Si tu WordPress tiene WP-Cron desactivado (DISABLE_WP_CRON), asegurate de tener un Cron de sistema configurado en tu panel de hosting.</p>

		<h2>Actividad reciente</h2>
		<?php if ( empty( $log ) ) : ?>
			<p>Todavía no hay actividad registrada.</p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:1000px">
				<thead><tr><th>Fecha</th><th>Nota</th><th>Red</th><th>Resultado</th><th>Detalle</th></tr></thead>
				<tbody>
				<?php foreach ( $log as $row ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'd/m H:i', $row['t'] ) ); ?></td>
						<td><?php echo $row['p'] ? '<a href="' . esc_url( get_edit_post_link( $row['p'] ) ) . '">#' . (int) $row['p'] . '</a>' : '—'; ?></td>
						<td><?php echo esc_html( strtoupper( $row['n'] ) ); ?></td>
						<td><?php echo esc_html( array( 'ok' => 'Publicado', 'error' => 'Error', 'dry' => 'Prueba', 'warn' => 'Aviso' )[ $row['s'] ] ?? $row['s'] ); ?></td>
						<td><?php echo esc_html( $row['m'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}
