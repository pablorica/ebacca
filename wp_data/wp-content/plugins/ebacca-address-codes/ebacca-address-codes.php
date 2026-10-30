<?php
/**
 * Plugin Name: Ebacca – Address codes
 * Description: Converts the country and province names saved by the Gravity Forms registration into WooCommerce codes (España → ES, Segovia → SG).
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  gravityforms, gravityformsuserregistration
 * Author: Pablo Rica
 * Author URI: https://codigo.co.uk/team/pablo-rica
 * 
 */

defined( 'ABSPATH' ) || exit;

/**
 * After the User Registration feed creates the user (on manual activation),
 * convert billing country/state to WooCommerce codes.
 */
add_action( 'gform_user_registered', 'ebacca_fix_registered_address', 20, 4 );

function ebacca_fix_registered_address( $user_id, $feed, $entry, $password ) {
	if ( ! function_exists( 'WC' ) ) {
		return;
	}
	ebacca_normalize_user_address( $user_id, 'billing', true );
}

/**
 * Normalizes {type}_country and {type}_state for one user.
 *
 * @param int    $user_id
 * @param string $type    'billing' or 'shipping'.
 * @param bool   $apply   Write the changes (false = report only).
 * @return array { changes: [meta_key => [old, new]], unresolved: [meta_key => old] }
 */
function ebacca_normalize_user_address( $user_id, $type, $apply = false ) {
	$country_raw = (string) get_user_meta( $user_id, "{$type}_country", true );
	$state_raw   = (string) get_user_meta( $user_id, "{$type}_state", true );
	$postcode    = (string) get_user_meta( $user_id, "{$type}_postcode", true );

	$changes    = array();
	$unresolved = array();

	$country = ebacca_country_code( $country_raw );
	if ( null === $country ) {
		$unresolved[ "{$type}_country" ] = $country_raw;
	} elseif ( $country !== $country_raw ) {
		$changes[ "{$type}_country" ] = array( $country_raw, $country );
	}

	// The state can only be resolved once the country is known.
	if ( null !== $country && '' !== $country ) {
		$state = ebacca_state_code( $state_raw, $country, $postcode );
		if ( null === $state ) {
			$unresolved[ "{$type}_state" ] = $state_raw;
		} elseif ( $state !== $state_raw ) {
			$changes[ "{$type}_state" ] = array( $state_raw, $state );
		}
	}

	if ( $apply ) {
		foreach ( $changes as $meta_key => $pair ) {
			update_user_meta( $user_id, $meta_key, $pair[1] );
		}
	}

	return array(
		'changes'    => $changes,
		'unresolved' => $unresolved,
	);
}

/**
 * Lowercase, no accents, no parentheses or punctuation: "Valencia (46)" → "valencia".
 */
function ebacca_addr_key( $value ) {
	$value = strtolower( remove_accents( (string) $value ) );
	$value = preg_replace( '/\(.*?\)/', ' ', $value );
	$value = preg_replace( '/[^a-z0-9]+/', ' ', $value );
	return trim( preg_replace( '/\s+/', ' ', $value ) );
}

/**
 * Country name or code → ISO code. '' if empty, null if it can't be resolved.
 */
function ebacca_country_code( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	$countries = WC()->countries->get_countries();
	$upper     = strtoupper( $value );
	if ( 2 === strlen( $value ) && isset( $countries[ $upper ] ) ) {
		return $upper;
	}

	$key     = ebacca_addr_key( $value );
	$aliases = array(
		'espana'       => 'ES',
		'espanya'      => 'ES',
		'spain'        => 'ES',
		'portugal'     => 'PT',
		'alemania'     => 'DE',
		'francia'      => 'FR',
		'italia'       => 'IT',
		'paises bajos' => 'NL',
		'holanda'      => 'NL',
	);
	if ( isset( $aliases[ $key ] ) ) {
		return $aliases[ $key ];
	}

	foreach ( $countries as $code => $name ) {
		if ( ebacca_addr_key( $name ) === $key ) {
			return $code;
		}
	}

	return null;
}

/**
 * Province name or code → WooCommerce state code for $country.
 * Countries without a state list keep their free text.
 * For Spain, falls back to the postcode when the text doesn't match.
 * Returns null if it can't be resolved.
 */
function ebacca_state_code( $value, $country, $postcode = '' ) {
	$value  = trim( (string) $value );
	$states = WC()->countries->get_states( $country );

	if ( empty( $states ) ) {
		return $value;
	}

	if ( '' !== $value ) {
		$upper = strtoupper( $value );
		if ( isset( $states[ $upper ] ) ) {
			return $upper;
		}

		$key     = ebacca_addr_key( $value );
		$aliases = 'ES' === $country ? ebacca_es_state_aliases() : array();
		if ( isset( $aliases[ $key ], $states[ $aliases[ $key ] ] ) ) {
			return $aliases[ $key ];
		}

		foreach ( $states as $code => $name ) {
			if ( ebacca_addr_key( $name ) === $key ) {
				return $code;
			}
		}
	}

	if ( 'ES' === $country ) {
		$from_postcode = ebacca_es_state_from_postcode( $postcode );
		if ( $from_postcode ) {
			return $from_postcode;
		}
	}

	return '' === $value ? '' : null;
}

/**
 * Old/alternative Spanish province names that don't match WooCommerce's labels.
 */
function ebacca_es_state_aliases() {
	return array(
		'a coruna'                => 'C',
		'la coruna'               => 'C',
		'coruna'                  => 'C',
		'alava'                   => 'VI',
		'alaba'                   => 'VI',
		'araba'                   => 'VI',
		'araba alava'             => 'VI',
		'alacant'                 => 'A',
		'alacant alicante'        => 'A',
		'alicante alacant'        => 'A',
		'baleares'                => 'PM',
		'balears'                 => 'PM',
		'islas baleares'          => 'PM',
		'illes balears'           => 'PM',
		'mallorca'                => 'PM',
		'castellon'               => 'CS',
		'castello'                => 'CS',
		'gerona'                  => 'GI',
		'lerida'                  => 'L',
		'orense'                  => 'OR',
		'guipuzcoa'               => 'SS',
		'gipuzkoa'                => 'SS',
		'vizcaya'                 => 'BI',
		'bizkaia'                 => 'BI',
		'biscay'                  => 'BI',
		'c real'                  => 'CR',
		'tenerife'                => 'TF',
		'sc de tenerife la palma' => 'TF',
	);
}

/**
 * Spanish postcode → province code (first two digits, INE numbering).
 */
function ebacca_es_state_from_postcode( $postcode ) {
	$postcode = preg_replace( '/\D/', '', (string) $postcode );
	if ( 5 !== strlen( $postcode ) ) {
		return null;
	}

	$map = array(
		'01' => 'VI', '02' => 'AB', '03' => 'A',  '04' => 'AL', '05' => 'AV',
		'06' => 'BA', '07' => 'PM', '08' => 'B',  '09' => 'BU', '10' => 'CC',
		'11' => 'CA', '12' => 'CS', '13' => 'CR', '14' => 'CO', '15' => 'C',
		'16' => 'CU', '17' => 'GI', '18' => 'GR', '19' => 'GU', '20' => 'SS',
		'21' => 'H',  '22' => 'HU', '23' => 'J',  '24' => 'LE', '25' => 'L',
		'26' => 'LO', '27' => 'LU', '28' => 'M',  '29' => 'MA', '30' => 'MU',
		'31' => 'NA', '32' => 'OR', '33' => 'O',  '34' => 'P',  '35' => 'GC',
		'36' => 'PO', '37' => 'SA', '38' => 'TF', '39' => 'S',  '40' => 'SG',
		'41' => 'SE', '42' => 'SO', '43' => 'T',  '44' => 'TE', '45' => 'TO',
		'46' => 'V',  '47' => 'VA', '48' => 'BI', '49' => 'ZA', '50' => 'Z',
		'51' => 'CE', '52' => 'ML',
	);

	return $map[ substr( $postcode, 0, 2 ) ] ?? null;
}