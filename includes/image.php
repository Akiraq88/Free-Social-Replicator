<?php
/**
 * Free Social Replicator (FSR)
 * Generador de imagen destacada para redes sociales (1080 px de ancho).
 * Función pura: no depende de WordPress, solo de GD con FreeType.
 *
 * @package FSR
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'FSR_TESTING' ) ) {
	exit;
}

/**
 * Divide el texto en líneas que entren en $maxw píxeles.
 *
 * @param string $text Texto a envolver.
 * @param string $font Ruta a la fuente TTF.
 * @param int    $size Tamaño de fuente.
 * @param int    $maxw Ancho máximo en píxeles.
 * @return array Lista de líneas.
 */
function fsr_wrap( $text, $font, $size, $maxw ) {
	$words = preg_split( '/\s+/u', trim( (string) $text ) );
	$lines = array();
	$cur   = '';
	if ( ! is_array( $words ) ) {
		return $lines;
	}
	foreach ( $words as $wd ) {
		if ( '' === $wd ) {
			continue;
		}
		$try = '' === $cur ? $wd : $cur . ' ' . $wd;
		$bb  = imagettfbbox( $size, 0, $font, $try );
		$tw  = $bb ? ( $bb[2] - $bb[0] ) : 0;
		if ( $tw <= $maxw || '' === $cur ) {
			$cur = $try;
		} else {
			$lines[] = $cur;
			$cur     = $wd;
		}
	}
	if ( '' !== $cur ) {
		$lines[] = $cur;
	}
	return $lines;
}

/**
 * Carga una imagen (JPEG, PNG, WebP o GIF) validando MIME, dimensiones y peso.
 *
 * @param string $path       Ruta local al archivo de imagen.
 * @param int    $max_pixels Máximo de píxeles permitidos.
 * @param int    $max_bytes  Máximo de bytes permitidos (por defecto 15 MB).
 * @return resource|\GdImage|false Recurso GD o false si falla o excede límites.
 */
function fsr_load_image( $path, $max_pixels = 36000000, $max_bytes = 15728640 ) {
	if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
		return false;
	}
	$size = @filesize( $path );
	if ( false === $size || $size <= 0 || $size > $max_bytes ) {
		return false;
	}
	$info = @getimagesize( $path );
	if ( ! $info || empty( $info['mime'] ) ) {
		return false;
	}
	$allowed_mimes = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
	if ( ! in_array( $info['mime'], $allowed_mimes, true ) ) {
		return false;
	}
	if ( ( (int) $info[0] * (int) $info[1] ) > $max_pixels ) {
		return false;
	}
	$data = @file_get_contents( $path );
	if ( false === $data ) {
		return false;
	}
	$im = @imagecreatefromstring( $data );
	return $im ? $im : false;
}

/**
 * Valida y acota un color RGB devuelto por filtros o ajustes a [0..255, 0..255, 0..255].
 *
 * @param mixed $rgb     Valor recibido.
 * @param array $default Color por defecto válido de 3 enteros.
 * @return array Array indexado de 3 enteros entre 0 y 255.
 */
function fsr_clamp_rgb( $rgb, array $default ) {
	if ( ! is_array( $rgb ) || ! isset( $rgb[0], $rgb[1], $rgb[2] ) ) {
		return $default;
	}
	if ( ! is_numeric( $rgb[0] ) || ! is_numeric( $rgb[1] ) || ! is_numeric( $rgb[2] ) ) {
		return $default;
	}
	return array(
		max( 0, min( 255, (int) $rgb[0] ) ),
		max( 0, min( 255, (int) $rgb[1] ) ),
		max( 0, min( 255, (int) $rgb[2] ) ),
	);
}

/**
 * Convierte un color hexadecimal #RRGGBB en array RGB.
 *
 * @param string $hex     Color hexadecimal.
 * @param array  $default Color por defecto si $hex es inválido.
 * @return array Array de 3 enteros RGB.
 */
function fsr_hex_to_rgb( $hex, array $default ) {
	$clean = ltrim( trim( (string) $hex ), '#' );
	if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $clean ) ) {
		return $default;
	}
	return array(
		hexdec( substr( $clean, 0, 2 ) ),
		hexdec( substr( $clean, 2, 2 ) ),
		hexdec( substr( $clean, 4, 2 ) ),
	);
}

/**
 * Dibuja la imagen y la guarda como JPEG.
 *
 * Claves de $a: out, w, h, photo, logo, title, category, footer, font_title, font_label,
 * y opcionales: logo_pos, show_cat, show_footer, grad_opacity, colors.
 *
 * @param array $a Parámetros de renderizado.
 * @return true|string true si salió bien; si no, el texto del error.
 */
function fsr_render( array $a ) {
	if ( ! function_exists( 'imagettftext' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
		return 'El servidor no tiene GD con FreeType (imagettftext).';
	}
	$w = (int) $a['w'];
	$h = (int) $a['h'];
	if ( $w < 200 || $h < 200 || $w > 4096 || $h > 4096 ) {
		return 'Dimensiones de imagen fuera de rango.';
	}
	if ( ! is_readable( $a['font_title'] ) || ! is_readable( $a['font_label'] ) ) {
		return 'No se encontró la tipografía.';
	}

	$colors_in = ( isset( $a['colors'] ) && is_array( $a['colors'] ) ) ? $a['colors'] : array();
	$bg_base   = fsr_clamp_rgb( isset( $colors_in['bg'] ) ? $colors_in['bg'] : array( 21, 21, 25 ), array( 21, 21, 25 ) );
	$bg        = fsr_clamp_rgb( apply_filters( 'fsr_bg_color', $bg_base ), array( 21, 21, 25 ) );

	$im = imagecreatetruecolor( $w, $h );
	if ( ! $im ) {
		return 'No se pudo inicializar el lienzo de imagen.';
	}
	imagealphablending( $im, true );
	imagefill( $im, 0, 0, imagecolorallocate( $im, $bg[0], $bg[1], $bg[2] ) );

	// Foto de fondo, recortada al centro (un poco hacia arriba, donde suelen estar las caras).
	$src = fsr_load_image( isset( $a['photo'] ) ? $a['photo'] : '' );
	if ( $src ) {
		$sw    = imagesx( $src );
		$sh    = imagesy( $src );
		$scale = max( $w / $sw, $h / $sh );
		$cw    = $w / $scale;
		$ch    = $h / $scale;
		$sx    = ( $sw - $cw ) / 2;
		$sy    = ( $sh - $ch ) * 0.30;
		imagecopyresampled( $im, $src, 0, 0, (int) $sx, (int) $sy, $w, $h, (int) round( $cw ), (int) round( $ch ) );
		imagedestroy( $src );
	}

	// Degradado oscuro abajo (para leer el título) y suave arriba (para el logo).
	$grad_pct = isset( $a['grad_opacity'] ) ? max( 30, min( 100, (int) $a['grad_opacity'] ) ) : 97;
	$grad_max = $grad_pct / 100;
	$y0       = (int) ( $h * 0.34 );
	for ( $y = $y0; $y < $h; $y++ ) {
		$t       = ( $y - $y0 ) / ( $h - $y0 );
		$opacity = min( 0.96, $grad_max * pow( $t, 1.12 ) );
		imageline( $im, 0, $y, $w, $y, imagecolorallocatealpha( $im, 11, 11, 13, (int) round( 127 * ( 1 - $opacity ) ) ) );
	}
	$top = ( $h >= 1800 ) ? 340 : 280;
	for ( $y = 0; $y < $top; $y++ ) {
		$opacity = 0.55 * ( 1 - $y / $top );
		imageline( $im, 0, $y, $w, $y, imagecolorallocatealpha( $im, 11, 11, 13, (int) round( 127 * ( 1 - $opacity ) ) ) );
	}

	$mx       = 72;
	$is_story = ( $h >= 1800 );
	$logo_y   = $is_story ? 120 : 56;
	$logo_pos = isset( $a['logo_pos'] ) ? (string) $a['logo_pos'] : 'top-left';

	// Logo arriba según posición elegida.
	if ( 'none' !== $logo_pos && ! empty( $a['logo'] ) ) {
		$logo = fsr_load_image( $a['logo'], 16000000 );
		if ( $logo ) {
			$lw = imagesx( $logo );
			$lh = imagesy( $logo );
			$th = 120;
			$tw = ( $lh > 0 ) ? (int) round( $lw * ( $th / $lh ) ) : 120;
			if ( 'top-right' === $logo_pos ) {
				$lx = $w - $mx - $tw;
			} elseif ( 'top-center' === $logo_pos ) {
				$lx = (int) round( ( $w - $tw ) / 2 );
			} else {
				$lx = $mx;
			}
			imagecopyresampled( $im, $logo, $lx, $logo_y, 0, 0, $tw, $th, $lw, $lh );
			imagedestroy( $logo );
		}
	}

	// Título: se achica la letra hasta que entre en 5 líneas (máximo 6 en el tamaño más chico).
	$maxw  = $w - 2 * $mx;
	$title = trim( preg_replace( '/\s+/u', ' ', (string) $a['title'] ) );
	$lines = array();
	$size  = 78;
	foreach ( array( 78, 70, 62, 56, 50, 46 ) as $s ) {
		$size  = $s;
		$lines = fsr_wrap( $title, $a['font_title'], $s, $maxw );
		if ( count( $lines ) <= 5 ) {
			break;
		}
	}
	if ( count( $lines ) > 6 ) {
		$lines    = array_slice( $lines, 0, 6 );
		$lines[5] = rtrim( $lines[5], ' ,.;:-' ) . '…';
	}
	$line_h      = (int) round( $size * 1.28 );
	$show_footer = isset( $a['show_footer'] ) ? (bool) $a['show_footer'] : true;
	$footer_y    = $is_story ? ( $h - 140 ) : ( $h - 68 );
	$y_end       = $is_story ? ( $h - 240 ) : ( $show_footer ? ( $h - 150 ) : ( $h - 90 ) );
	$y_top       = $y_end - count( $lines ) * $line_h;
	$title_base  = fsr_clamp_rgb( isset( $colors_in['title'] ) ? $colors_in['title'] : array( 242, 242, 244 ), array( 242, 242, 244 ) );
	$white_rgb   = fsr_clamp_rgb( apply_filters( 'fsr_title_color', $title_base ), array( 242, 242, 244 ) );
	$white       = imagecolorallocate( $im, $white_rgb[0], $white_rgb[1], $white_rgb[2] );
	$shadow      = imagecolorallocatealpha( $im, 0, 0, 0, 80 );
	$y_base      = $y_top + $size;
	foreach ( $lines as $ln ) {
		imagettftext( $im, $size, 0, $mx + 2, $y_base + 2, $shadow, $a['font_title'], $ln );
		imagettftext( $im, $size, 0, $mx, $y_base, $white, $a['font_title'], $ln );
		$y_base += $line_h;
	}

	// Categoría / volanta y barra de acento sobre el título.
	$show_cat = isset( $a['show_cat'] ) ? (bool) $a['show_cat'] : true;
	$cat_text = $show_cat ? trim( (string) $a['category'] ) : '';
	$y_label  = $y_top - 28;
	if ( '' !== $cat_text ) {
		$cat_base = fsr_clamp_rgb( isset( $colors_in['cat'] ) ? $colors_in['cat'] : array( 227, 177, 92 ), array( 227, 177, 92 ) );
		$gold     = fsr_clamp_rgb( apply_filters( 'fsr_cat_label_color', $cat_base ), array( 227, 177, 92 ) );
		imagettftext( $im, 28, 0, $mx, $y_label, imagecolorallocate( $im, $gold[0], $gold[1], $gold[2] ), $a['font_label'], mb_strtoupper( $cat_text, 'UTF-8' ) );
		$y_bar = $y_label - 28 - 26;
	} else {
		$y_bar = $y_top - 36;
	}
	$accent_base = fsr_clamp_rgb( isset( $colors_in['accent'] ) ? $colors_in['accent'] : array( 255, 92, 147 ), array( 255, 92, 147 ) );
	$accent      = fsr_clamp_rgb( apply_filters( 'fsr_accent_color', $accent_base ), array( 255, 92, 147 ) );
	imagefilledrectangle( $im, $mx, $y_bar, $mx + 96, $y_bar + 10, imagecolorallocate( $im, $accent[0], $accent[1], $accent[2] ) );

	// Pie: dirección del sitio.
	if ( $show_footer && '' !== trim( (string) $a['footer'] ) ) {
		$footer_base = fsr_clamp_rgb( isset( $colors_in['footer'] ) ? $colors_in['footer'] : array( 180, 180, 190 ), array( 180, 180, 190 ) );
		$muted       = fsr_clamp_rgb( apply_filters( 'fsr_footer_color', $footer_base ), array( 180, 180, 190 ) );
		imagettftext( $im, 28, 0, $mx, $footer_y, imagecolorallocate( $im, $muted[0], $muted[1], $muted[2] ), $a['font_label'], (string) $a['footer'] );
	}

	$ok = imagejpeg( $im, $a['out'], 90 );
	imagedestroy( $im );
	return $ok ? true : 'No se pudo guardar la imagen en el servidor.';
}
