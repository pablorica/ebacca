<?php
/* 
 * Delete the IAE from entries **for which the user has already been activated** (`gravityformsuserregistration_is_fulfilled = 1`). Entries that have never been activated remain untouched.
 * 
 * Usage: wp eval-file iae_limpieza.php          -> dry run (list only)  
 *        wp eval-file iae_limpieza.php borrar   -> delete files
 * 
 * Copy this file into the folder mounted by the `wpcli` service—in this case: `~/Dockers/ebacca/wp_data`
*/
$borrar = in_array( 'borrar', $args, true );

$entries = GFAPI::get_entries(
	EBACCA_IAE_FORM_ID,
	array( 'field_filters' => array( array( 'key' => 'gravityformsuserregistration_is_fulfilled', 'value' => '1' ) ) ),
	null,
	array( 'offset' => 0, 'page_size' => 2000 )
);

$total = 0;
foreach ( $entries as $entry ) {
	$value = rgar( $entry, (string) EBACCA_IAE_FIELD_ID );
	if ( empty( $value ) ) {
		continue;
	}
	WP_CLI::log( "#{$entry['id']}  {$value}" );
	$total += $borrar ? ebacca_borrar_iae_de_entrada( $entry['id'] ) : 1;
}

WP_CLI::success( ( $borrar ? 'Borrados: ' : 'Se borrarían: ' ) . $total );