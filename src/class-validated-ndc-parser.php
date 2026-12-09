<?php
/**
 * Strict ASCII National Drug Code (NDC) parser and normalizer.
 *
 * Accepts FDA's 10-digit hyphenated spellings (4-4-2, 5-3-2, 5-4-1), the
 * 11-digit HIPAA 5-4-2 billing form (with or without hyphens), and hyphenated
 * product NDCs (4-4, 5-3, 5-4). Rejects non-ASCII digits and unhyphenated
 * 10-digit codes (which are ambiguous across 4-4-2, 5-3-2, and 5-4-1).
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Parses and normalizes NDC strings for openFDA querying and transient keying.
 */
class Validated_NDC_Parser {

	/**
	 * Parses and normalizes an NDC input string.
	 *
	 * @param string $raw Raw NDC string supplied by the user.
	 * @return array<string, mixed>|WP_Error Normalized descriptor array or WP_Error.
	 */
	public static function parse( string $raw ) {
		$trimmed = trim( $raw );

		if ( '' === $trimmed ) {
			return new WP_Error(
				'validated_ndc_invalid',
				__( 'Enter an NDC to look up (for example, 0069-3150-83 or 70069-161).', 'validated-ndc-lookup' ),
				array( 'status' => 400 )
			);
		}

		// ASCII digits (0x30-0x39) and ASCII hyphen only; never use \d.
		if ( 1 !== preg_match( '/^[0-9-]+$/', $trimmed ) ) {
			return new WP_Error(
				'validated_ndc_invalid',
				__( 'NDC must contain only ASCII digits (0-9) and hyphens.', 'validated-ndc-lookup' ),
				array( 'status' => 400 )
			);
		}

		// Hyphenated 10-digit FDA package NDC: 4-4-2, 5-3-2, or 5-4-1.
		if ( 1 === preg_match( '/^([0-9]{4})-([0-9]{4})-([0-9]{2})$/', $trimmed, $m ) ) {
			$normalized = '0' . $m[1] . '-' . $m[2] . '-' . $m[3];
			return self::build_result( 'package', $trimmed, $normalized, array( $trimmed ) );
		}

		if ( 1 === preg_match( '/^([0-9]{5})-([0-9]{3})-([0-9]{2})$/', $trimmed, $m ) ) {
			$normalized = $m[1] . '-0' . $m[2] . '-' . $m[3];
			return self::build_result( 'package', $trimmed, $normalized, array( $trimmed ) );
		}

		if ( 1 === preg_match( '/^([0-9]{5})-([0-9]{4})-([0-9]{1})$/', $trimmed, $m ) ) {
			$normalized = $m[1] . '-' . $m[2] . '-0' . $m[3];
			return self::build_result( 'package', $trimmed, $normalized, array( $trimmed ) );
		}

		// 11-digit HIPAA 5-4-2 package NDC (with or without hyphens).
		if ( 1 === preg_match( '/^([0-9]{5})-([0-9]{4})-([0-9]{2})$/', $trimmed, $m )
			|| 1 === preg_match( '/^([0-9]{5})([0-9]{4})([0-9]{2})$/', $trimmed, $m ) ) {
			$normalized = $m[1] . '-' . $m[2] . '-' . $m[3];
			$candidates = self::derive_package_candidates_from_ndc11( $m[1], $m[2], $m[3] );

			if ( array() === $candidates ) {
				return new WP_Error(
					'validated_ndc_invalid',
					__( 'An 11-digit NDC must have a leading zero in at least one segment (labeler, product, or package) to match an FDA 10-digit NDC.', 'validated-ndc-lookup' ),
					array( 'status' => 400 )
				);
			}

			return self::build_result( 'package', $trimmed, $normalized, $candidates );
		}

		// Hyphenated product NDC: 4-4, 5-3, or 5-4.
		if ( 1 === preg_match( '/^([0-9]{4})-([0-9]{4})$/', $trimmed, $m ) ) {
			$normalized = '0' . $m[1] . '-' . $m[2];
			return self::build_result( 'product', $trimmed, $normalized, array( $trimmed ) );
		}

		if ( 1 === preg_match( '/^([0-9]{5})-([0-9]{3})$/', $trimmed, $m ) ) {
			$normalized = $m[1] . '-0' . $m[2];
			return self::build_result( 'product', $trimmed, $normalized, array( $trimmed ) );
		}

		if ( 1 === preg_match( '/^([0-9]{5})-([0-9]{4})$/', $trimmed, $m ) ) {
			$normalized = $m[1] . '-' . $m[2];
			$candidates = array( $normalized );
			if ( '0' === $m[1][0] ) {
				$candidates[] = substr( $m[1], 1 ) . '-' . $m[2];
			}
			if ( '0' === $m[2][0] ) {
				$candidates[] = $m[1] . '-' . substr( $m[2], 1 );
			}
			return self::build_result( 'product', $trimmed, $normalized, array_values( array_unique( $candidates ) ) );
		}

		// Unhyphenated 10-digit code: ambiguous across 4-4-2, 5-3-2, and 5-4-1.
		if ( 1 === preg_match( '/^[0-9]{10}$/', $trimmed ) ) {
			$as_442 = substr( $trimmed, 0, 4 ) . '-' . substr( $trimmed, 4, 4 ) . '-' . substr( $trimmed, 8, 2 );
			$as_532 = substr( $trimmed, 0, 5 ) . '-' . substr( $trimmed, 5, 3 ) . '-' . substr( $trimmed, 8, 2 );
			$as_541 = substr( $trimmed, 0, 5 ) . '-' . substr( $trimmed, 5, 4 ) . '-' . substr( $trimmed, 9, 1 );

			return new WP_Error(
				'validated_ndc_ambiguous',
				sprintf(
					/* translators: 1: 4-4-2 example, 2: 5-3-2 example, 3: 5-4-1 example. */
					__( 'Unhyphenated 10-digit NDCs are ambiguous. Include hyphens (%1$s, %2$s, or %3$s) or enter the 11-digit billing NDC.', 'validated-ndc-lookup' ),
					$as_442,
					$as_532,
					$as_541
				),
				array( 'status' => 400 )
			);
		}

		// Unhyphenated 8- or 9-digit product NDC: require hyphenation for clarity.
		if ( 1 === preg_match( '/^[0-9]{8,9}$/', $trimmed ) ) {
			return new WP_Error(
				'validated_ndc_ambiguous',
				__( 'Include a hyphen for product NDCs (4-4, 5-3, or 5-4, for example 0069-3150 or 70069-161).', 'validated-ndc-lookup' ),
				array( 'status' => 400 )
			);
		}

		return new WP_Error(
			'validated_ndc_invalid',
			__( 'Unrecognized NDC format. Use 4-4-2, 5-3-2, 5-4-1, 11-digit 5-4-2 (with or without hyphens), or a hyphenated product NDC (4-4, 5-3, 5-4).', 'validated-ndc-lookup' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Derives every valid 10-digit FDA package NDC spelling that zero-pads to the given 5-4-2 segments.
	 *
	 * @param string $labeler 5-digit zero-padded labeler segment.
	 * @param string $product 4-digit zero-padded product segment.
	 * @param string $package 2-digit zero-padded package segment.
	 * @return string[]
	 */
	private static function derive_package_candidates_from_ndc11( string $labeler, string $product, string $package ): array {
		$candidates = array();

		if ( '0' === $labeler[0] ) {
			$candidates[] = substr( $labeler, 1 ) . '-' . $product . '-' . $package;
		}
		if ( '0' === $product[0] ) {
			$candidates[] = $labeler . '-' . substr( $product, 1 ) . '-' . $package;
		}
		if ( '0' === $package[0] ) {
			$candidates[] = $labeler . '-' . $product . '-' . substr( $package, 1 );
		}

		return array_values( array_unique( $candidates ) );
	}

	/**
	 * Builds the normalized descriptor array.
	 *
	 * @param string   $kind       'package' or 'product'.
	 * @param string   $input      Trimmed user input.
	 * @param string   $normalized Canonical zero-padded NDC (5-4-2 or 5-4).
	 * @param string[] $candidates Hyphenated openFDA search candidates.
	 * @return array<string, mixed>
	 */
	private static function build_result( string $kind, string $input, string $normalized, array $candidates ): array {
		$prefix    = 'package' === $kind ? 'validated_ndc_pkg_' : 'validated_ndc_prod_';
		$cache_key = $prefix . str_replace( '-', '', $normalized );

		return array(
			'kind'       => $kind,
			'input'      => $input,
			'normalized' => $normalized,
			'cache_key'  => $cache_key,
			'candidates' => $candidates,
		);
	}
}
