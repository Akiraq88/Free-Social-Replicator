<?php
/**
 * Bootstrap de los tests unitarios.
 *
 * Carga las funciones del plugin con stubs mínimos de WordPress, para poder
 * probarlas sin una instalación completa: `includes/image.php` solo necesita
 * GD y el resto del plugin pide funciones básicas de WordPress que acá se imitan.
 *
 * @package FSR
 */

define( 'FSR_TESTING', true );
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

// Estado que los tests inspeccionan.
$GLOBALS['fsr_test_options']          = array();
$GLOBALS['fsr_test_filters']          = array();
$GLOBALS['fsr_test_filter_defaults']  = array();
$GLOBALS['fsr_test_filter_callbacks'] = array();
$GLOBALS['fsr_test_tags']             = array();
$GLOBALS['fsr_test_post_meta']        = array();
$GLOBALS['fsr_test_http_requests']    = array();
$GLOBALS['fsr_test_http_queue']       = array();
$GLOBALS['fsr_test_http_response']    = array(
	'response' => array( 'code' => 200 ),
	'body'     => '{"id":"999","post_id":"12345_999"}',
);

/* ---------------------------------------------------------------------
 * Stubs de WordPress
 * ------------------------------------------------------------------ */

function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/' ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://example.test/wp-content/plugins/free-social-replicator/';
}

function add_action() {}

function add_filter() {}

function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( $defaults, (array) $args );
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['fsr_test_options'] )
		? $GLOBALS['fsr_test_options'][ $name ]
		: $default;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $name, $GLOBALS['fsr_test_options'] ) ) {
		return false;
	}
	$GLOBALS['fsr_test_options'][ $name ] = $value;
	return true;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['fsr_test_options'][ $name ] = $value;
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['fsr_test_options'][ $name ] );
	return true;
}

function get_transient( $name ) {
	return false;
}

function set_transient( $name, $value, $expiration = 0 ) {
	return true;
}

function delete_transient( $name ) {
	return true;
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	if ( isset( $GLOBALS['fsr_test_post_meta'][ $post_id ][ $key ] ) ) {
		return $GLOBALS['fsr_test_post_meta'][ $post_id ][ $key ];
	}
	return $single ? '' : array();
}

function update_post_meta( $post_id, $key, $value ) {
	if ( ! isset( $GLOBALS['fsr_test_post_meta'][ $post_id ] ) ) {
		$GLOBALS['fsr_test_post_meta'][ $post_id ] = array();
	}
	$GLOBALS['fsr_test_post_meta'][ $post_id ][ $key ] = $value;
	return true;
}

function delete_post_meta( $post_id, $key ) {
	unset( $GLOBALS['fsr_test_post_meta'][ $post_id ][ $key ] );
	return true;
}

/**
 * Registra cada filtro aplicado y devuelve el default o el callback del test.
 */
function apply_filters( $tag, $value ) {
	$GLOBALS['fsr_test_filters'][] = $tag;

	if ( ! isset( $GLOBALS['fsr_test_filter_defaults'][ $tag ] ) ) {
		$GLOBALS['fsr_test_filter_defaults'][ $tag ] = $value;
	}

	if ( isset( $GLOBALS['fsr_test_filter_callbacks'][ $tag ] ) ) {
		return call_user_func( $GLOBALS['fsr_test_filter_callbacks'][ $tag ], $value );
	}

	return $value;
}

function has_excerpt( $post ) {
	return ! empty( $post->post_excerpt );
}

function strip_shortcodes( $text ) {
	$text = (string) $text;
	$text = preg_replace( '/\[([a-zA-Z_][\w-]*)[^\]]*\].*?\[\/\1\]/s', '', $text );

	return preg_replace( '/\[[^\]]*\]/', '', $text );
}

function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( (string) $text );
	if ( $remove_breaks ) {
		$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}
	return trim( $text );
}

function get_the_title( $post ) {
	return is_object( $post ) ? $post->post_title : (string) $post;
}

function get_permalink( $post ) {
	return 'https://example.test/?p=' . ( is_object( $post ) ? $post->ID : (int) $post );
}

function get_the_category( $post_id ) {
	return array( (object) array( 'name' => 'Actualidad' ) );
}

function get_the_tags( $post_id ) {
	return $GLOBALS['fsr_test_tags'];
}

function get_the_author_meta( $field = '', $user_id = false ) {
	return 'Redacción FSR';
}

function get_the_date( $format = '', $post = null ) {
	return '23/12/2026';
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_text_field( $str ) {
	return trim( wp_strip_all_tags( (string) $str, true ) );
}

function sanitize_textarea_field( $str ) {
	return trim( wp_strip_all_tags( (string) $str, false ) );
}

function sanitize_hex_color( $color ) {
	if ( '' === $color ) {
		return '';
	}
	return preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', $color ) ? $color : null;
}

function absint( $maybeint ) {
	return abs( (int) $maybeint );
}

function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}

function wp_mkdir_p( $target ) {
	return is_dir( $target ) || @mkdir( $target, 0777, true );
}

function wp_upload_dir() {
	$base = sys_get_temp_dir() . '/fsr-test-uploads';
	wp_mkdir_p( $base );
	return array(
		'basedir' => $base,
		'baseurl' => 'https://example.test/wp-content/uploads',
	);
}

function add_query_arg( $args, $url ) {
	if ( empty( $args ) ) {
		return $url;
	}
	$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}

function fsr_test_next_http_response() {
	if ( ! empty( $GLOBALS['fsr_test_http_queue'] ) ) {
		return array_shift( $GLOBALS['fsr_test_http_queue'] );
	}
	return $GLOBALS['fsr_test_http_response'];
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['fsr_test_http_requests'][] = array(
		'method' => 'GET',
		'url'    => $url,
		'args'   => $args,
	);
	return fsr_test_next_http_response();
}

function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['fsr_test_http_requests'][] = array(
		'method' => 'POST',
		'url'    => $url,
		'args'   => $args,
	);
	return fsr_test_next_http_response();
}

function wp_remote_request( $url, $args = array() ) {
	$GLOBALS['fsr_test_http_requests'][] = array(
		'method' => isset( $args['method'] ) ? $args['method'] : 'GET',
		'url'    => $url,
		'args'   => $args,
	);
	return fsr_test_next_http_response();
}

function wp_remote_retrieve_response_code( $res ) {
	return isset( $res['response']['code'] ) ? (int) $res['response']['code'] : 0;
}

function wp_remote_retrieve_body( $res ) {
	return isset( $res['body'] ) ? (string) $res['body'] : '';
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * Versión mínima de WP_Error para los caminos de error del plugin.
 */
class WP_Error {

	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

/* ---------------------------------------------------------------------
 * Carga del plugin
 * ------------------------------------------------------------------ */

require_once dirname( __DIR__ ) . '/fsr.php';
