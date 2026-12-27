<?php
/**
 * Plugin Name: Free Social Replicator
 * Plugin URI:  https://github.com/Akiraq88/Free-Social-Replicator
 * Description: Publica automáticamente cada nota nueva en Facebook e Instagram con una imagen con título, resumen corto y enlace mediante la API oficial de Meta Graph.
 * Version:     1.2.0
 * Author:      Free Social Replicator
 * Requires PHP: 7.4
 * Text Domain: free-social-replicator
 *
 * @package FSR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FSR_VERSION', '1.2.0' );
define( 'FSR_DIR', plugin_dir_path( __FILE__ ) );
define( 'FSR_URL', plugin_dir_url( __FILE__ ) );

require_once FSR_DIR . 'includes/image.php';
require_once FSR_DIR . 'includes/api.php';
require_once FSR_DIR . 'includes/publisher.php';
require_once FSR_DIR . 'includes/admin.php';

/* ======================================================================
 * Ajustes y cifrado de credenciales
 * ====================================================================== */

/**
 * Valores por defecto de todas las opciones del plugin.
 *
 * @return array Ajustes por defecto.
 */
function fsr_defaults() {
	return array(
		'dry_run'          => '1',
		'fb_on'            => '1',
		'ig_on'            => '1',
		'page_id'          => '',
		'ig_id'            => '',
		'token'            => '',
		'api_ver'          => 'v25.0',
		'delay'            => 3,
		'max_age'          => 24,
		'fb_mode'          => 'photo',
		'img_fmt'          => 'portrait',
		'tpl_fb'           => "{titulo}\n\n{resumen}\n\nLeé la nota completa 👉 {enlace}",
		'tpl_ig'           => "{titulo}\n\n{resumen}\n\n👉 Nota completa: enlace en la bio\n\n{hashtags}",
		'hashtags'         => '#Noticias #Actualidad',
		'cat_hashtags'     => '',
		'fb_first_comment' => '0',
		'fb_comment_tpl'   => 'Leé la nota completa 👉 {enlace}',
		'fb_native_sched'  => '0',
		'fb_story_on'      => '0',
		'ig_story_on'      => '0',
		'ig_carousel'      => '0',
		'sync_delete'      => '0',
		'color_bg'         => '#151519',
		'color_cat'        => '#E3B15C',
		'color_accent'     => '#FF5C93',
		'color_title'      => '#F2F2F4',
		'color_footer'     => '#B4B4BE',
		'logo_pos'         => 'top-left',
		'show_cat'         => '1',
		'show_footer'      => '1',
		'grad_opacity'     => 97,
		'cleanup_days'     => 30,
		'post_types'       => array( 'post' ),
	);
}

/**
 * Devuelve la lista saneada de Custom Post Types habilitados para replicar.
 *
 * @return array Lista de slugs de tipos de contenido (por defecto ['post']).
 */
function fsr_allowed_post_types() {
	$o   = fsr_opts();
	$raw = isset( $o['post_types'] ) && is_array( $o['post_types'] ) ? $o['post_types'] : array( 'post' );
	$out = array();
	foreach ( $raw as $pt ) {
		$slug = sanitize_key( (string) $pt );
		if ( '' !== $slug && 'attachment' !== $slug ) {
			$out[] = $slug;
		}
	}
	return empty( $out ) ? array( 'post' ) : array_values( array_unique( $out ) );
}

/**
 * Deriva una clave binaria de 32 bytes a partir de las constantes de wp-config.php.
 *
 * @return string Clave binaria de 32 bytes.
 */
function fsr_crypto_key() {
	$key_material  = defined( 'AUTH_KEY' ) ? AUTH_KEY : '';
	$salt_material = defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : ABSPATH;
	return hash( 'sha256', $key_material . '|' . $salt_material . '|fsr_token_v1', true );
}

/**
 * Cifra un token en texto plano usando libsodium (preferido) o OpenSSL AES-256-CBC + HMAC.
 *
 * @param string $plain Token en texto plano.
 * @return string Token cifrado con prefijo `fsr_enc:` o cadena vacía.
 */
function fsr_encrypt_token( $plain ) {
	$plain = trim( (string) $plain );
	if ( '' === $plain ) {
		return '';
	}
	if ( 0 === strpos( $plain, 'fsr_enc:' ) ) {
		return $plain;
	}
	$key = fsr_crypto_key();
	if ( function_exists( 'sodium_crypto_secretbox' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
		try {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $key );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			return 'fsr_enc:s1:' . base64_encode( $nonce . $cipher );
		} catch ( Throwable $e ) {
			// Si random_bytes falla, intentamos con OpenSSL abajo.
			unset( $e );
		}
	}
	if ( function_exists( 'openssl_encrypt' ) ) {
		try {
			$iv     = random_bytes( 16 );
			$cipher = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			if ( false !== $cipher ) {
				$hmac = hash_hmac( 'sha256', $iv . $cipher, $key, true );
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				return 'fsr_enc:o1:' . base64_encode( $iv . $hmac . $cipher );
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
	}
	return $plain;
}

/**
 * Descifra un token almacenado. Mantiene compatibilidad con tokens legados sin cifrar.
 *
 * @param string $stored Valor guardado en opciones.
 * @return string Token en texto plano o cadena vacía si falla la verificación.
 */
function fsr_decrypt_token( $stored ) {
	$stored = (string) $stored;
	if ( '' === $stored ) {
		return '';
	}
	if ( 0 !== strpos( $stored, 'fsr_enc:' ) ) {
		return $stored;
	}
	$key = fsr_crypto_key();
	if ( 0 === strpos( $stored, 'fsr_enc:s1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$raw       = base64_decode( substr( $stored, 11 ), true );
		$nonce_len = defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ? SODIUM_CRYPTO_SECRETBOX_NONCEBYTES : 24;
		if ( false !== $raw && strlen( $raw ) > $nonce_len ) {
			$nonce  = substr( $raw, 0, $nonce_len );
			$cipher = substr( $raw, $nonce_len );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			return ( false !== $plain ) ? $plain : '';
		}
		return '';
	}
	if ( 0 === strpos( $stored, 'fsr_enc:o1:' ) && function_exists( 'openssl_decrypt' ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$raw = base64_decode( substr( $stored, 11 ), true );
		if ( false !== $raw && strlen( $raw ) > 48 ) {
			$iv     = substr( $raw, 0, 16 );
			$hmac   = substr( $raw, 16, 32 );
			$cipher = substr( $raw, 48 );
			$calc   = hash_hmac( 'sha256', $iv . $cipher, $key, true );
			if ( hash_equals( $hmac, $calc ) ) {
				$plain = openssl_decrypt( $cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
				return ( false !== $plain ) ? $plain : '';
			}
		}
		return '';
	}
	return '';
}

/**
 * Devuelve las opciones activas del plugin con el token descifrado o desde FSR_META_TOKEN.
 *
 * @return array Opciones normalizadas.
 */
function fsr_opts() {
	$raw = get_option( 'fsr_opts', array() );
	$o   = wp_parse_args( is_array( $raw ) ? $raw : array(), fsr_defaults() );

	if ( defined( 'FSR_META_TOKEN' ) && is_string( FSR_META_TOKEN ) && '' !== trim( FSR_META_TOKEN ) ) {
		$o['token'] = trim( FSR_META_TOKEN );
	} else {
		$o['token'] = fsr_decrypt_token( $o['token'] );
	}
	return $o;
}

/**
 * Indica si el token guardado en wp_options está cifrado en reposo.
 *
 * @return bool True si tiene prefijo de cifrado.
 */
function fsr_token_is_encrypted() {
	$raw = get_option( 'fsr_opts', array() );
	return is_array( $raw ) && ! empty( $raw['token'] ) && 0 === strpos( (string) $raw['token'], 'fsr_enc:' );
}

/* ======================================================================
 * Registro de actividad y avisos
 * ====================================================================== */

/**
 * Oculta credenciales o fragmentos de tokens en mensajes de log y errores.
 *
 * @param mixed $s Texto original.
 * @return string Texto saneado sin tokens.
 */
function fsr_scrub( $s ) {
	$s = (string) $s;
	$o = fsr_opts();
	if ( ! empty( $o['token'] ) ) {
		$s = str_replace( $o['token'], '[token]', $s );
	}
	$s = preg_replace( '/access_token=[^&\s"\']+/i', 'access_token=[token]', $s );
	$s = preg_replace( '/(Bearer\s+)[A-Za-z0-9\-_\.=]+/i', '$1[token]', $s );
	return (string) preg_replace( '/\bEAA[A-Za-z0-9]{20,}\b/', '[token]', $s );
}

/**
 * Registra un evento en los últimos 60 registros del plugin.
 *
 * @param int    $post_id ID de la entrada.
 * @param string $network Red o subsistema (fb, ig, img, fb_story, ig_story).
 * @param string $status  Estado (ok, error, dry, warn).
 * @param string $msg     Detalle del evento.
 * @return void
 */
function fsr_log( $post_id, $network, $status, $msg ) {
	$log = get_option( 'fsr_log', array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	array_unshift(
		$log,
		array(
			't' => time(),
			'p' => (int) $post_id,
			'n' => sanitize_key( $network ),
			's' => sanitize_key( $status ),
			'm' => mb_substr( fsr_scrub( $msg ), 0, 400 ),
		)
	);
	update_option( 'fsr_log', array_slice( $log, 0, 60 ), false );
}

/**
 * Guarda un aviso temporal en el escritorio para el usuario actual.
 *
 * @param string $type Tipo de aviso (success, error, warning, info).
 * @param string $msg  Mensaje a mostrar.
 * @return void
 */
function fsr_notice( $type, $msg ) {
	set_transient( 'fsr_notice_' . get_current_user_id(), array( sanitize_key( $type ), $msg ), 60 );
}

add_action( 'admin_notices', 'fsr_show_notice' );
/**
 * Muestra el aviso temporal pendiente para el administrador actual.
 *
 * @return void
 */
function fsr_show_notice() {
	$n = get_transient( 'fsr_notice_' . get_current_user_id() );
	if ( ! $n || ! is_array( $n ) ) {
		return;
	}
	delete_transient( 'fsr_notice_' . get_current_user_id() );
	printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $n[0] ), esc_html( $n[1] ) );
}
