<?php
/**
 * Composición de la placa: corte de líneas, tamaños de salida, seguridad GD y filtros.
 *
 * @package FSR
 */

use PHPUnit\Framework\TestCase;

final class ImageTest extends TestCase {

	private $font_title;
	private $font_label;

	protected function setUp(): void {
		if ( ! function_exists( 'imagettftext' ) ) {
			$this->markTestSkipped( 'GD con FreeType no está disponible.' );
		}

		$this->font_title = FSR_DIR . 'assets/fonts/Poppins-Bold.ttf';
		$this->font_label = FSR_DIR . 'assets/fonts/Poppins-Medium.ttf';

		$GLOBALS['fsr_test_filters']          = array();
		$GLOBALS['fsr_test_filter_defaults']  = array();
		$GLOBALS['fsr_test_filter_callbacks'] = array();
	}

	private function args( array $overrides = array() ) {
		return array_merge(
			array(
				'out'        => sys_get_temp_dir() . '/fsr-test.jpg',
				'w'          => 1080,
				'h'          => 1350,
				'photo'      => '',
				'logo'       => '',
				'title'      => 'El gobierno anunció un plan de obras para la provincia',
				'category'   => 'Actualidad',
				'footer'     => 'example.test',
				'font_title' => $this->font_title,
				'font_label' => $this->font_label,
			),
			$overrides
		);
	}

	public function test_render_genera_una_placa_vertical_1080x1350() {
		$out = $this->args()['out'];
		@unlink( $out );

		$this->assertTrue( fsr_render( $this->args() ) );
		$this->assertFileExists( $out );

		$info = getimagesize( $out );
		$this->assertSame( 1080, $info[0] );
		$this->assertSame( 1350, $info[1] );
		$this->assertSame( 'image/jpeg', $info['mime'] );
		$this->assertGreaterThan( 5000, (int) filesize( $out ) );

		@unlink( $out );
	}

	public function test_render_genera_una_placa_cuadrada_1080x1080() {
		$args = $this->args( array( 'h' => 1080 ) );
		@unlink( $args['out'] );

		$this->assertTrue( fsr_render( $args ) );

		$info = getimagesize( $args['out'] );
		$this->assertSame( 1080, $info[0] );
		$this->assertSame( 1080, $info[1] );

		@unlink( $args['out'] );
	}

	public function test_render_genera_una_placa_story_1080x1920() {
		$args = $this->args(
			array(
				'h'           => 1920,
				'out'         => sys_get_temp_dir() . '/fsr-test-story.jpg',
				'show_cat'    => false,
				'show_footer' => false,
				'logo_pos'    => 'none',
			)
		);
		@unlink( $args['out'] );

		$this->assertTrue( fsr_render( $args ) );

		$info = getimagesize( $args['out'] );
		$this->assertSame( 1080, $info[0] );
		$this->assertSame( 1920, $info[1] );

		@unlink( $args['out'] );
	}

	public function test_wrap_corta_el_texto_sin_perder_palabras() {
		$texto = 'El gobierno anunció un plan de obras públicas para la provincia y '
			. 'aseguró que las tareas comenzarán antes de fin de año en varios municipios.';

		$lineas = fsr_wrap( $texto, $this->font_title, 78, 936 );

		$this->assertGreaterThan( 1, count( $lineas ), 'El texto debería ocupar más de una línea.' );
		$this->assertSame( $texto, implode( ' ', $lineas ), 'No se deben perder ni duplicar palabras.' );

		foreach ( $lineas as $linea ) {
			$box = imagettfbbox( 78, 0, $this->font_title, $linea );
			$this->assertLessThanOrEqual( 936, $box[2] - $box[0], "La línea \"$linea\" se pasa del ancho máximo." );
		}
	}

	public function test_wrap_devuelve_una_linea_para_un_texto_corto() {
		$this->assertSame( array( 'Hola' ), fsr_wrap( 'Hola', $this->font_title, 78, 936 ) );
	}

	public function test_los_cinco_filtros_reciben_los_defaults_documentados() {
		$this->assertTrue( fsr_render( $this->args() ) );

		$defaults = $GLOBALS['fsr_test_filter_defaults'];

		$this->assertSame( array( 21, 21, 25 ), $defaults['fsr_bg_color'] );
		$this->assertSame( array( 227, 177, 92 ), $defaults['fsr_cat_label_color'] );
		$this->assertSame( array( 255, 92, 147 ), $defaults['fsr_accent_color'] );
		$this->assertSame( array( 242, 242, 244 ), $defaults['fsr_title_color'] );
		$this->assertSame( array( 180, 180, 190 ), $defaults['fsr_footer_color'] );

		@unlink( $this->args()['out'] );
	}

	public function test_un_filtro_puede_cambiar_un_color() {
		$GLOBALS['fsr_test_filter_callbacks']['fsr_accent_color'] = function ( $rgb ) {
			return array( 0, 180, 160 );
		};

		$this->assertTrue( fsr_render( $this->args() ) );
		$this->assertContains( 'fsr_accent_color', $GLOBALS['fsr_test_filters'] );

		@unlink( $this->args()['out'] );
	}

	public function test_filtros_con_valores_invalidos_no_rompen_el_render() {
		$GLOBALS['fsr_test_filter_callbacks']['fsr_accent_color'] = function () {
			return 'invalido';
		};
		$GLOBALS['fsr_test_filter_callbacks']['fsr_title_color']  = function () {
			return array( -10, 999, 120 );
		};

		$this->assertTrue( fsr_render( $this->args() ) );
		$this->assertSame( array( 0, 255, 120 ), fsr_clamp_rgb( array( -10, 999, 120 ), array( 1, 2, 3 ) ) );
		$this->assertSame( array( 1, 2, 3 ), fsr_clamp_rgb( 'bad', array( 1, 2, 3 ) ) );

		@unlink( $this->args()['out'] );
	}

	public function test_load_image_rechaza_archivos_no_imagen() {
		$this->assertFalse( fsr_load_image( __FILE__ ) );
	}
}
