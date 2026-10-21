<?php
/**
 * Plugin Name:       Ebacca – Delete IAE after user activation
 * Description:       Deletes the IAE file (field 10 of Gravity Forms form 1) as soon as the user is activated, so no tax documents are kept on the server.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  gravityforms, gravityformsuserregistration
 * Author: Pablo Rica
 * Author URI: https://codigo.co.uk/team/pablo-rica
 * 
 * 
 * GFFormsModel::delete_file() deletes the physical file and also clears the value in the entry, ensuring there are no broken links. Check that your version of Gravity Forms includes this signature:
 * grep -n "function delete_file" wp-content/plugins/gravityforms/forms_model.php
 * 
 */

defined( 'ABSPATH' ) || exit;

const EBACCA_IAE_FORM_ID  = 1;
const EBACCA_IAE_FIELD_ID = 10;

/**
 * Deletes the IAE file(s) attached to an entry.
 *
 * @param int $entry_id Gravity Forms entry ID.
 * @return int Number of files deleted.
 */
function ebacca_borrar_iae_de_entrada( $entry_id ) {
	if ( ! class_exists( 'GFAPI' ) || ! class_exists( 'GFFormsModel' ) ) {
		return 0;
	}

	$entry = GFAPI::get_entry( $entry_id );
	if ( is_wp_error( $entry ) || (int) $entry['form_id'] !== EBACCA_IAE_FORM_ID ) {
		return 0;
	}

	$value = rgar( $entry, (string) EBACCA_IAE_FIELD_ID );
	if ( empty( $value ) ) {
		return 0;
	}

	// Single file = URL; multiple files = JSON array. Delete from last to first
	// so the remaining indexes stay valid.
	$files = json_decode( $value, true );
	$count = is_array( $files ) ? count( $files ) : 1;

	for ( $i = $count - 1; $i >= 0; $i-- ) {
		GFFormsModel::delete_file( $entry_id, EBACCA_IAE_FIELD_ID, $i );
	}

	GFAPI::add_note( $entry_id, 0, 'Sistema', 'Archivo IAE eliminado tras la activación del usuario.' );

	return $count;
}

// Runs when User Registration creates the user (i.e. on manual activation).
add_action( 'gform_user_registered', function ( $user_id, $feed, $entry ) {
	ebacca_borrar_iae_de_entrada( $entry['id'] );
}, 10, 3 );


/**
 * Local development only. 
 * Docker loopback requests to ebacca.localhost:8450 fail inside the container,
 * so Gravity Forms background feed processing never runs. Process feeds synchronously instead.
 */

 if ( 'local' === wp_get_environment_type() ) {
   add_filter( 'gform_is_feed_asynchronous', '__return_false' );
 }