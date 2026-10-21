<?php
/* 
 * Deletes every file under uploads/gravity_forms/1-* / that is no longer referenced by any entry of form 1, field 10 (keeps pending registrations).
 * 
 * Usage: wp eval-file iae_huerfanos.php          -> dry run (list only)      
 *        wp eval-file iae_huerfanos.php borrar   -> delete files
 * 
 * Copy this file into the folder mounted by the `wpcli` service—in this case: `~/Dockers/ebacca/wp_data`
*/
global $wpdb;

$borrar = in_array( 'borrar', $args, true );
$base   = wp_upload_dir()['basedir'] . '/gravity_forms/';

// Files still referenced by an entry (pending activations).
$keep   = array();
$values = $wpdb->get_col( $wpdb->prepare(
	"SELECT meta_value FROM {$wpdb->prefix}gf_entry_meta WHERE form_id = %d AND meta_key = %s AND meta_value <> ''",
	1,
	'10'
) );

foreach ( $values as $value ) {
	$urls = json_decode( $value, true );
	foreach ( is_array( $urls ) ? $urls : array( $value ) as $url ) {
		$pos = strpos( $url, '/gravity_forms/' );
		if ( false !== $pos ) {
			$keep[] = rawurldecode( substr( $url, $pos + strlen( '/gravity_forms/' ) ) );
		}
	}
}

WP_CLI::log( 'Se conservan (entradas pendientes): ' . count( $keep ) );
foreach ( $keep as $k ) {
	WP_CLI::log( "  KEEP  {$k}" );
}

$total = $deleted = $failed = 0;

foreach ( glob( $base . '1-*', GLOB_ONLYDIR ) as $dir ) {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $files as $file ) {
		if ( ! $file->isFile() || in_array( $file->getFilename(), array( 'index.html', '.htaccess' ), true ) ) {
			continue;
		}

		$rel = substr( $file->getPathname(), strlen( $base ) );
		if ( in_array( $rel, $keep, true ) ) {
			continue;
		}

		$total++;

		if ( ! $borrar ) {
			WP_CLI::log( "  DEL   {$rel}" );
			continue;
		}

		if ( @unlink( $file->getPathname() ) ) {
			$deleted++;
		} else {
			$failed++;
			WP_CLI::warning( "No se pudo borrar: {$rel}" );
		}
	}
}

if ( $borrar ) {
	WP_CLI::success( "Borrados: {$deleted} · Fallidos: {$failed}" );
} else {
	WP_CLI::success( "Se borrarían: {$total}" );
}