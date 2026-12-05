<?php
/**
 * Coherencia de versión: header del plugin, constante y Stable tag del readme.
 *
 * Un tag publicado con la versión vieja en el código es exactamente el bug de
 * la 1.0.1, así que conviene que falle el CI antes que el usuario.
 *
 * @package FSR
 */

use PHPUnit\Framework\TestCase;

final class ReleaseTest extends TestCase {

	private function version_en_header() {
		$header = (string) file_get_contents( FSR_DIR . 'fsr.php' );
		preg_match( '/^ \* Version:\s*(\S+)/m', $header, $matches );

		return isset( $matches[1] ) ? $matches[1] : '';
	}

	private function stable_tag() {
		$readme = (string) file_get_contents( FSR_DIR . 'readme.txt' );
		preg_match( '/^Stable tag:\s*(\S+)/m', $readme, $matches );

		return isset( $matches[1] ) ? $matches[1] : '';
	}

	public function test_la_version_tiene_formato_semver() {
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $this->version_en_header() );
	}

	public function test_header_constante_y_stable_tag_coinciden() {
		$header = $this->version_en_header();

		$this->assertSame( $header, FSR_VERSION, 'FSR_VERSION no coincide con la versión del header.' );
		$this->assertSame( $header, $this->stable_tag(), 'El Stable tag de readme.txt no coincide con la versión del plugin.' );
	}

	public function test_el_changelog_cubre_la_version_actual() {
		$readme = (string) file_get_contents( FSR_DIR . 'readme.txt' );

		$this->assertStringContainsString( '= ' . FSR_VERSION . ' =', $readme, 'Falta la entrada de changelog de la versión actual.' );
	}
}
