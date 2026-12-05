<?php
/**
 * Las tipografías tienen que viajar dentro del paquete.
 *
 * La 1.0.1 las referenciaba desde fsr.php pero no las distribuía: cualquier
 * instalación desde el tag fallaba al generar la primera imagen.
 *
 * @package FSR
 */

use PHPUnit\Framework\TestCase;

final class FontsTest extends TestCase {

	private $fonts = array( 'Poppins-Bold.ttf', 'Poppins-Medium.ttf' );

	public function test_las_dos_tipografias_estan_en_el_paquete() {
		foreach ( $this->fonts as $font ) {
			$path = FSR_DIR . 'assets/fonts/' . $font;

			$this->assertFileExists( $path, "Falta $font: sin ella la generación de imágenes falla." );
			$this->assertGreaterThan( 100000, (int) filesize( $path ), "$font parece truncada o vacía." );
		}
	}

	public function test_las_tipografias_son_archivos_ttf_validos() {
		$validos = array( "\x00\x01\x00\x00", 'true', 'OTTO' );

		foreach ( $this->fonts as $font ) {
			$header = (string) file_get_contents( FSR_DIR . 'assets/fonts/' . $font, false, null, 0, 4 );
			$this->assertTrue( in_array( $header, $validos, true ), "$font no parece un archivo TTF." );
		}
	}

	public function test_sin_tipografias_el_render_falla_con_un_mensaje_claro() {
		if ( ! function_exists( 'imagettftext' ) ) {
			$this->markTestSkipped( 'GD con FreeType no está disponible.' );
		}

		$out = sys_get_temp_dir() . '/fsr-sin-fuentes.jpg';
		@unlink( $out );

		$resultado = fsr_render(
			array(
				'out'        => $out,
				'w'          => 400,
				'h'          => 500,
				'photo'      => '',
				'logo'       => '',
				'title'      => 'Una nota',
				'category'   => '',
				'footer'     => 'example.test',
				'font_title' => FSR_DIR . 'assets/fonts/No-Existe.ttf',
				'font_label' => FSR_DIR . 'assets/fonts/No-Existe.ttf',
			)
		);

		$this->assertSame( 'No se encontró la tipografía.', $resultado );
		$this->assertFileDoesNotExist( $out, 'No debería escribirse una imagen cuando no hay tipografía.' );
	}
}
