<?php
/**
 * Funciones puras de fsr.php: resumen, plantillas y limpieza del token.
 *
 * @package FSR
 */

use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['fsr_test_options'] = array();
	}

	private function post( $content, $excerpt = '', $title = 'Título de prueba' ) {
		return (object) array(
			'ID'           => 7,
			'post_title'   => $title,
			'post_excerpt' => $excerpt,
			'post_content' => $content,
		);
	}

	public function test_summary_devuelve_texto_corto_sin_tocar() {
		$this->assertSame( 'Una nota corta', fsr_summary( $this->post( '<p>Una nota corta</p>' ) ) );
	}

	public function test_summary_limpia_html_shortcodes_y_entidades() {
		$texto = '<p>Hola&nbsp;mundo</p>[embed]https://example.test[/embed] <strong>fin</strong>';

		$this->assertSame( 'Hola mundo fin', fsr_summary( $this->post( $texto ) ) );
	}

	public function test_summary_prefiere_el_extracto_manual() {
		$post = $this->post( '<p>Contenido largo que no se usa</p>', 'Extracto manual' );

		$this->assertSame( 'Extracto manual', fsr_summary( $post ) );
	}

	public function test_summary_corta_en_un_final_de_oracion() {
		$texto = str_repeat( 'Primera oración completa del texto. ', 20 );

		$resumen = fsr_summary( $this->post( $texto ), 100 );

		$this->assertLessThanOrEqual( 100, mb_strlen( $resumen ) );
		$this->assertStringEndsWith( '.', $resumen );
	}

	public function test_summary_agrega_puntos_suspensivos_si_no_hay_oracion() {
		$resumen = fsr_summary( $this->post( str_repeat( 'palabra ', 60 ) ), 60 );

		$this->assertStringEndsWith( '…', $resumen );
		$this->assertLessThanOrEqual( 61, mb_strlen( $resumen ) );
	}

	public function test_caption_reemplaza_todas_las_variables() {
		$tpl = '{titulo} | {categoria} | {enlace} | {hashtags}';

		$caption = fsr_caption( $this->post( '<p>Cuerpo</p>', '', 'Un título' ), $tpl, fsr_defaults() );

		$this->assertStringContainsString( 'Un título', $caption );
		$this->assertStringContainsString( 'Actualidad', $caption );
		$this->assertStringContainsString( 'https://example.test/?p=7', $caption );
		$this->assertStringContainsString( '#Noticias #Actualidad', $caption );
		$this->assertStringNotContainsString( '{', $caption );
	}

	public function test_caption_colapsa_las_lineas_vacias_repetidas() {
		$caption = fsr_caption( $this->post( 'x', 'resumen' ), "Título\n\n\n\nCuerpo", fsr_defaults() );

		$this->assertStringNotContainsString( "\n\n\n", $caption );
	}

	public function test_caption_no_pasa_de_2200_caracteres() {
		$caption = fsr_caption( $this->post( 'x' ), str_repeat( 'a', 5000 ), fsr_defaults() );

		$this->assertSame( 2200, mb_strlen( $caption ) );
	}

	public function test_scrub_oculta_el_token_guardado() {
		$GLOBALS['fsr_test_options']['fsr_opts'] = array( 'token' => 'TOKEN-SECRETO-123' );

		$mensaje = fsr_scrub( 'Falla con TOKEN-SECRETO-123 y access_token=abc123&v=1' );

		$this->assertStringNotContainsString( 'TOKEN-SECRETO-123', $mensaje );
		$this->assertStringNotContainsString( 'abc123', $mensaje );
		$this->assertStringContainsString( '[token]', $mensaje );
	}
}
