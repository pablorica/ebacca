<?php
/**
 * One-off migration: convert existing customers' country/state names to WooCommerce codes.
 * Requires the "Ebacca – Address codes" plugin to be active (it provides the helpers).
 *
 * Dry run (report only):  wp eval-file direcciones_migrar.php
 * Apply changes:          wp eval-file direcciones_migrar.php apply
 *
 * Output is tab-separated: user_id, meta_key, old value, new value (or UNRESOLVED).
 */

defined( 'WP_CLI' ) || exit;

if ( ! function_exists( 'ebacca_normalize_user_address' ) ) {
	WP_CLI::error( 'Activate the "Ebacca - Address codes" plugin first.' );
}

$apply = in_array( 'apply', $args ?? array(), true );

global $wpdb;
$user_ids = $wpdb->get_col(
	"SELECT DISTINCT user_id FROM {$wpdb->usermeta}
	 WHERE meta_key IN ('billing_country','billing_state','shipping_country','shipping_state')
	 ORDER BY user_id"
);

$changed    = 0;
$unresolved = 0;

echo "user_id\tmeta_key\told\tnew\n";

foreach ( $user_ids as $user_id ) {
	foreach ( array( 'billing', 'shipping' ) as $type ) {
		$result = ebacca_normalize_user_address( (int) $user_id, $type, $apply );

		foreach ( $result['changes'] as $meta_key => $pair ) {
			echo "{$user_id}\t{$meta_key}\t{$pair[0]}\t{$pair[1]}\n";
			$changed++;
		}
		foreach ( $result['unresolved'] as $meta_key => $old ) {
			echo "{$user_id}\t{$meta_key}\t{$old}\tUNRESOLVED\n";
			$unresolved++;
		}
	}
}

WP_CLI::log( '' );
WP_CLI::log( sprintf( 'Users scanned: %d', count( $user_ids ) ) );
WP_CLI::log( sprintf( 'Values %s: %d', $apply ? 'updated' : 'to update', $changed ) );
WP_CLI::log( sprintf( 'Unresolved (manual review): %d', $unresolved ) );
if ( ! $apply ) {
	WP_CLI::warning( 'Dry run — nothing was written. Run again with "apply" to save.' );
}