<?php
/**
 * Bootstrap de los tests unitarios.
 *
 * Carga las funciones del plugin con stubs mínimos de WordPress, para poder
 * probarlas sin una instalación completa: `includes/image.php` solo necesita
 * GD y `fsr.php` pide una docena de funciones de WordPress que acá se imitan.
 *
 * @package FSR
 */

define( 'FSR_TESTING', true );
define( 'ABSPATH', dirname( __DIR__ ) . '/' );

// Estado que los tests inspeccionan.
$GLOBALS['fsr_test_options']         = array();
$GLOBALS['fsr_test_filters']         = array();
$GLOBALS['fsr_test_filter_defaults'] = array();
$GLOBALS['fsr_test_filter_callbacks'] = array();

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
	// WordPress elimina el shortcode completo, con su contenido, cuando tiene
	// etiqueta de cierre: [embed]...[/embed] no deja rastro.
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

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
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
