<?php
/**
 * Free Social Replicator (FSR)
 * Al borrar el plugin se eliminan sus ajustes, registros, metadatos e imágenes temporales generadas.
 *
 * @package FSR
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Elimina opciones, metadatos y archivos temporales de FSR en el sitio actual.
 *
 * @return void
 */
function fsr_uninstall_site() {
	delete_option( 'fsr_opts' );
	delete_option( 'fsr_log' );
	delete_transient( 'fsr_token_health' );
	wp_clear_scheduled_hook( 'fsr_weekly_cleanup' );

	$meta_keys = array(
		'_fsr_fb',
		'_fsr_ig',
		'_fsr_fb_story',
		'_fsr_ig_story',
		'_fsr_status',
		'_fsr_skip',
		'_fsr_ig_container',
		'_fsr_ig_story_container',
		'_fsr_fb_sched_ts',
		'_fsr_fb_mode',
		'_fsr_custom_title',
		'_fsr_custom_fb',
		'_fsr_custom_ig',
	);
	foreach ( $meta_keys as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}

	$u   = wp_upload_dir();
	$dir = trailingslashit( $u['basedir'] ) . 'fsr';

	if ( is_dir( $dir ) ) {
		foreach ( (array) glob( $dir . '/{,.}[!.,!..]*', GLOB_BRACE ) as $f ) {
			if ( is_file( $f ) ) {
				@unlink( $f );
			}
		}
		@rmdir( $dir );
	}
}

if ( is_multisite() ) {
	$site_ids = get_sites( array( 'fields' => 'ids' ) );
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		fsr_uninstall_site();
		restore_current_blog();
	}
} else {
	fsr_uninstall_site();
}
