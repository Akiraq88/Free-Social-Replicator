<?php
/**
 * Funciones puras, seguridad y clientes Meta de FSR.
 *
 * @package FSR
 */

use PHPUnit\Framework\TestCase;

final class CoreTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['fsr_test_options']       = array();
		$GLOBALS['fsr_test_tags']          = array();
		$GLOBALS['fsr_test_post_meta']     = array();
		$GLOBALS['fsr_test_http_requests'] = array();
		$GLOBALS['fsr_test_http_queue']    = array();
		$GLOBALS['fsr_test_http_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"id":"999","post_id":"123456_999"}',
		);
	}

	private function post( $content, $excerpt = '', $title = 'Título de prueba' ) {
		return (object) array(
			'ID'           => 7,
			'post_author'  => 1,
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
		$GLOBALS['fsr_test_tags'] = array(
			(object) array( 'name' => 'Buenos Aires' ),
			(object) array( 'name' => 'Economía!' ),
		);
		$tpl                      = '{titulo} | {categoria} | {enlace} | {hashtags} | {tags} | {autor} | {fecha}';

		$caption = fsr_caption( $this->post( '<p>Cuerpo</p>', '', 'Un título' ), $tpl, fsr_defaults() );

		$this->assertStringContainsString( 'Un título', $caption );
		$this->assertStringContainsString( 'Actualidad', $caption );
		$this->assertStringContainsString( 'https://example.test/?p=7', $caption );
		$this->assertStringContainsString( '#Noticias #Actualidad', $caption );
		$this->assertStringContainsString( '#BuenosAires #Economía', $caption );
		$this->assertStringContainsString( 'Redacción FSR', $caption );
		$this->assertStringContainsString( '23/12/2026', $caption );
		$this->assertStringNotContainsString( '{', $caption );
	}

	public function test_caption_usa_hashtags_mapeados_por_categoria() {
		$opts                 = fsr_defaults();
		$opts['cat_hashtags'] = "Política => #Política\nActualidad => #Urgente #ÚltimoMomento";

		$caption = fsr_caption( $this->post( 'Texto' ), '{hashtags}', $opts );

		$this->assertSame( '#Urgente #ÚltimoMomento', $caption );
	}

	public function test_caption_colapsa_las_lineas_vacias_repetidas() {
		$caption = fsr_caption( $this->post( 'x', 'resumen' ), "Título\n\n\n\nCuerpo", fsr_defaults() );

		$this->assertStringNotContainsString( "\n\n\n", $caption );
	}

	public function test_caption_no_pasa_de_2200_caracteres() {
		$caption = fsr_caption( $this->post( 'x' ), str_repeat( 'a', 5000 ), fsr_defaults() );

		$this->assertSame( 2200, mb_strlen( $caption ) );
	}

	public function test_scrub_oculta_tokens_guardados_bearer_y_eaa() {
		$GLOBALS['fsr_test_options']['fsr_opts'] = array( 'token' => 'TOKEN-SECRETO-123' );

		$mensaje = fsr_scrub( 'Falla TOKEN-SECRETO-123 access_token=abc123&v=1 Bearer xyZ999token EAABwzLixnjYBO1234567890abcdef' );

		$this->assertStringNotContainsString( 'TOKEN-SECRETO-123', $mensaje );
		$this->assertStringNotContainsString( 'abc123', $mensaje );
		$this->assertStringNotContainsString( 'xyZ999token', $mensaje );
		$this->assertStringNotContainsString( 'EAABwzLixnjYBO1234567890abcdef', $mensaje );
		$this->assertStringContainsString( '[token]', $mensaje );
	}

	public function test_cifrado_y_descifrado_de_token_en_reposo() {
		$plain = 'EAAB_token_de_prueba_muy_largo_123456789';
		$enc   = fsr_encrypt_token( $plain );

		$this->assertStringStartsWith( 'fsr_enc:', $enc );
		$this->assertNotSame( $plain, $enc );
		$this->assertSame( $plain, fsr_decrypt_token( $enc ) );
		$this->assertSame( 'legacy_plain', fsr_decrypt_token( 'legacy_plain' ) );
	}

	public function test_graph_usa_bearer_header_y_no_envia_token_en_body_ni_acepta_path_traversal() {
		$GLOBALS['fsr_test_options']['fsr_opts'] = array( 'token' => fsr_encrypt_token( 'SECRET_META_TOKEN' ) );

		$bad = fsr_graph( 'GET', '../me', array() );
		$this->assertInstanceOf( WP_Error::class, $bad );
		$this->assertSame( 'fsr_badpath', $bad->get_error_code() );

		$res = fsr_graph( 'POST', '123456789/feed', array( 'message' => 'Hola', 'access_token' => 'SHOULD_BE_REMOVED' ) );
		$this->assertIsArray( $res );
		$this->assertCount( 1, $GLOBALS['fsr_test_http_requests'] );

		$req = $GLOBALS['fsr_test_http_requests'][0];
		$this->assertSame( 'Bearer SECRET_META_TOKEN', $req['args']['headers']['Authorization'] );
		$this->assertTrue( $req['args']['sslverify'] );
		$this->assertArrayNotHasKey( 'access_token', $req['args']['body'] );
	}

	public function test_lock_atomico_evita_ejecucion_concurrente() {
		$this->assertTrue( fsr_acquire_lock( 42 ) );
		$this->assertFalse( fsr_acquire_lock( 42 ) );
		fsr_release_lock( 42 );
		$this->assertTrue( fsr_acquire_lock( 42 ) );
		fsr_release_lock( 42 );
	}

	public function test_validacion_estricta_de_ids_meta_y_rutas_uploads() {
		$this->assertTrue( fsr_is_valid_meta_id( '1234567890123' ) );
		$this->assertFalse( fsr_is_valid_meta_id( '12345/../etc' ) );
		$this->assertFalse( fsr_is_valid_meta_id( 'abc' ) );
		$this->assertSame( '', fsr_validate_upload_path( __FILE__ ) );
	}

	public function test_post_fb_modo_foto_y_primer_comentario() {
		$o                     = fsr_defaults();
		$o['page_id']          = '1234567890';
		$o['token']            = 'SECRET';
		$o['fb_mode']          = 'photo';
		$o['fb_first_comment'] = '1';
		$o['fb_comment_tpl']   = 'Link: {enlace}';

		$GLOBALS['fsr_test_options']['fsr_opts'] = $o;
		$GLOBALS['fsr_test_http_queue']          = array(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '{"id":"555","post_id":"1234567890_555"}',
			),
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '{"id":"comment_1"}',
			),
		);

		$fb_id = fsr_post_fb( $this->post( 'Nota' ), array( 'url' => 'https://example.test/img.jpg' ), $o, 0 );

		$this->assertSame( '1234567890_555', $fb_id );
		$this->assertCount( 2, $GLOBALS['fsr_test_http_requests'] );
		$this->assertStringContainsString( '/1234567890/photos', $GLOBALS['fsr_test_http_requests'][0]['url'] );
		$this->assertStringContainsString( '/1234567890_555/comments', $GLOBALS['fsr_test_http_requests'][1]['url'] );
		$this->assertStringContainsString( 'https://example.test/?p=7', $GLOBALS['fsr_test_http_requests'][1]['args']['body']['message'] );
	}

	public function test_post_fb_programacion_nativa() {
		$o            = fsr_defaults();
		$o['page_id'] = '1234567890';
		$o['token']   = 'SECRET';
		$o['fb_mode'] = 'link';

		$GLOBALS['fsr_test_options']['fsr_opts'] = $o;
		$sched_ts                                = time() + 1800;
		$fb_id                                   = fsr_post_fb( $this->post( 'Nota' ), null, $o, $sched_ts );

		$this->assertSame( '123456_999', $fb_id );
		$req = $GLOBALS['fsr_test_http_requests'][0];
		$this->assertStringContainsString( '/1234567890/feed', $req['url'] );
		$this->assertSame( 'false', $req['args']['body']['published'] );
		$this->assertSame( $sched_ts, $req['args']['body']['scheduled_publish_time'] );
	}

	public function test_post_ig_carrusel_y_contenedor_rechazado() {
		$o                = fsr_defaults();
		$o['ig_id']       = '9876543210';
		$o['token']       = 'SECRET';
		$o['ig_carousel'] = '1';

		$GLOBALS['fsr_test_options']['fsr_opts'] = $o;
		$GLOBALS['fsr_test_http_queue']          = array(
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"11111111"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"22222222"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"33333333"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"status_code":"FINISHED"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"44444444"}' ),
		);

		$pub = fsr_post_ig(
			$this->post( 'Nota' ),
			array( 'url' => 'https://example.test/1.jpg' ),
			$o,
			array( 'https://example.test/2.jpg' )
		);

		$this->assertSame( '44444444', $pub );
		$this->assertSame( 'CAROUSEL', $GLOBALS['fsr_test_http_requests'][2]['args']['body']['media_type'] );
		$this->assertSame( '11111111,22222222', $GLOBALS['fsr_test_http_requests'][2]['args']['body']['children'] );
		$this->assertSame( '', get_post_meta( 7, '_fsr_ig_container', true ) );

		// Contenedor rechazado limpia el meta para permitir reintento limpio.
		$GLOBALS['fsr_test_http_requests'] = array();
		$GLOBALS['fsr_test_http_queue']    = array(
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"55555555"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"status_code":"ERROR"}' ),
		);
		$err = fsr_post_ig( $this->post( 'Nota' ), array( 'url' => 'https://example.test/1.jpg' ), $o, array() );
		$this->assertInstanceOf( WP_Error::class, $err );
		$this->assertSame( '', get_post_meta( 7, '_fsr_ig_container', true ) );
	}

	public function test_stories_fb_y_ig() {
		$o            = fsr_defaults();
		$o['page_id'] = '1234567890';
		$o['ig_id']   = '9876543210';
		$o['token']   = 'SECRET';

		$GLOBALS['fsr_test_options']['fsr_opts'] = $o;
		$GLOBALS['fsr_test_http_queue']          = array(
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"77777777"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"post_id":"1234567890_77777777"}' ),
		);
		$fb_story = fsr_post_fb_story( $this->post( 'Nota' ), array( 'url' => 'https://example.test/story.jpg' ), $o );
		$this->assertSame( '1234567890_77777777', $fb_story );
		$this->assertStringContainsString( '/1234567890/photo_stories', $GLOBALS['fsr_test_http_requests'][1]['url'] );

		$GLOBALS['fsr_test_http_requests'] = array();
		$GLOBALS['fsr_test_http_queue']    = array(
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"88888888"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"status_code":"FINISHED"}' ),
			array( 'response' => array( 'code' => 200 ), 'body' => '{"id":"99999999"}' ),
		);
		$ig_story = fsr_post_ig_story( $this->post( 'Nota' ), array( 'url' => 'https://example.test/story.jpg' ), $o );
		$this->assertSame( '99999999', $ig_story );
		$this->assertSame( 'STORIES', $GLOBALS['fsr_test_http_requests'][0]['args']['body']['media_type'] );
	}

	public function test_cleanup_old_images_borra_solo_placas_viejas() {
		list( $dir ) = fsr_upload_dir();
		$old_file    = $dir . '/post-999-feed-old.jpg';
		$new_file    = $dir . '/post-999-feed-new.jpg';

		file_put_contents( $old_file, 'old-data' );
		file_put_contents( $new_file, 'new-data' );
		touch( $old_file, time() - ( 40 * DAY_IN_SECONDS ) );
		touch( $new_file, time() );

		$res = fsr_cleanup_old_images( 30 );
		$this->assertSame( 1, $res['deleted'] );
		$this->assertFileDoesNotExist( $old_file );
		$this->assertFileExists( $new_file );
		$this->assertFileExists( $dir . '/index.php' );
		$this->assertFileExists( $dir . '/.htaccess' );

		@unlink( $new_file );
	}

	public function test_allowed_post_types_sanea_y_excluye_attachment() {
		$GLOBALS['fsr_test_options']['fsr_opts'] = array(
			'post_types' => array( 'post', 'evento', 'attachment', 'evento', '   ' ),
		);
		$this->assertSame( array( 'post', 'evento' ), fsr_allowed_post_types() );
	}
}
