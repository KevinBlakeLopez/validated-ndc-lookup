<?php
/**
 * OpenFDA NDC Directory API client with transient caching.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Queries openFDA's drug/ndc.json endpoint, caches outcomes in transients, and
 * maps responses into a small, explicit JSON contract without inventing data.
 */
class Validated_NDC_Client {

	/**
	 * OpenFDA Drug NDC Directory API endpoint.
	 */
	public const ENDPOINT = 'https://api.fda.gov/drug/ndc.json';

	/**
	 * HTTP request timeout in seconds.
	 */
	public const TIMEOUT_SECONDS = 10;

	/**
	 * Maximum cache TTL for confirmed "not found" responses (15 minutes).
	 */
	public const NOT_FOUND_CACHE_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Looks up a parsed NDC descriptor, using transients when available.
	 *
	 * @param array<string, mixed> $parsed       Output of Validated_NDC_Parser::parse().
	 * @param bool                 $bypass_cache Skip reading existing transient when true.
	 * @return array<string, mixed> Outcome envelope with 'outcome' in {found, not_found, rate_limited, invalid_api_key, timeout, upstream_error}.
	 */
	public static function lookup( array $parsed, bool $bypass_cache = false ): array {
		$cache_key = (string) $parsed['cache_key'];

		if ( ! $bypass_cache ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['outcome'] ) ) {
				$cached['ndc_input']      = (string) $parsed['input'];
				$cached['meta']['cached'] = true;
				return $cached;
			}
		}

		$source_url  = self::build_source_url( (string) $parsed['kind'], (array) $parsed['candidates'] );
		$request_url = self::append_api_key( $source_url, Validated_NDC_Settings::get_api_key() );

		$response   = wp_remote_get(
			$request_url,
			array(
				'timeout'     => self::TIMEOUT_SECONDS,
				'redirection' => 2,
				'headers'     => array(
					'Accept' => 'application/json',
				),
			)
		);
		$fetched_at = gmdate( 'Y-m-d\TH:i:s\Z' );

		if ( is_wp_error( $response ) ) {
			$is_timeout = self::is_timeout_error( $response );
			return array(
				'outcome'        => $is_timeout ? 'timeout' : 'upstream_error',
				'ndc_input'      => (string) $parsed['input'],
				'ndc_normalized' => (string) $parsed['normalized'],
				'message'        => $is_timeout
					? __( 'The openFDA request timed out. Try again in a moment.', 'validated-ndc-lookup' )
					: __( 'Could not reach openFDA. Try again later.', 'validated-ndc-lookup' ),
				'data'           => null,
				'meta'           => array(
					'last_updated' => null,
					'source_url'   => $source_url,
					'fetched_at'   => $fetched_at,
					'cached'       => false,
				),
			);
		}

		$http_status = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$decoded     = json_decode( $raw_body, true );

		if ( 429 === $http_status ) {
			return array(
				'outcome'        => 'rate_limited',
				'ndc_input'      => (string) $parsed['input'],
				'ndc_normalized' => (string) $parsed['normalized'],
				'message'        => __( 'openFDA rate limit reached (HTTP 429). Wait a moment or configure an openFDA API key in Settings.', 'validated-ndc-lookup' ),
				'data'           => null,
				'meta'           => array(
					'last_updated' => null,
					'source_url'   => $source_url,
					'fetched_at'   => $fetched_at,
					'cached'       => false,
				),
			);
		}

		if ( 404 === $http_status ) {
			$error_code = is_array( $decoded ) && isset( $decoded['error']['code'] ) ? (string) $decoded['error']['code'] : '';
			if ( 'NOT_FOUND' === $error_code ) {
				$result = array(
					'outcome'        => 'not_found',
					'ndc_input'      => (string) $parsed['input'],
					'ndc_normalized' => (string) $parsed['normalized'],
					'message'        => __( 'No FDA NDC Directory listing matched this NDC.', 'validated-ndc-lookup' ),
					'data'           => null,
					'meta'           => array(
						'last_updated' => null,
						'source_url'   => $source_url,
						'fetched_at'   => $fetched_at,
						'cached'       => false,
					),
				);
				$ttl    = min( self::NOT_FOUND_CACHE_TTL, Validated_NDC_Settings::get_cache_ttl() );
				set_transient( $cache_key, $result, $ttl );
				return $result;
			}

			return self::upstream_error_result( $parsed, $source_url, $fetched_at, $http_status );
		}

		if ( 403 === $http_status ) {
			$error_code = is_array( $decoded ) && isset( $decoded['error']['code'] ) ? (string) $decoded['error']['code'] : '';
			if ( 'API_KEY_INVALID' === $error_code ) {
				return array(
					'outcome'        => 'invalid_api_key',
					'ndc_input'      => (string) $parsed['input'],
					'ndc_normalized' => (string) $parsed['normalized'],
					'message'        => __( 'openFDA rejected the API key saved in Settings -> Validated NDC Lookup. Ask an administrator to update or clear it.', 'validated-ndc-lookup' ),
					'data'           => null,
					'meta'           => array(
						'last_updated' => null,
						'source_url'   => $source_url,
						'fetched_at'   => $fetched_at,
						'cached'       => false,
					),
				);
			}

			if ( Validated_NDC_Settings::has_api_key() ) {
				$result            = self::upstream_error_result( $parsed, $source_url, $fetched_at, $http_status );
				$result['message'] = __( 'openFDA refused the request (HTTP 403). The API key saved in Settings may be invalid.', 'validated-ndc-lookup' );
				return $result;
			}
		}

		if ( 200 !== $http_status ) {
			return self::upstream_error_result( $parsed, $source_url, $fetched_at, $http_status );
		}

		if ( ! is_array( $decoded ) || empty( $decoded['results'] ) || ! is_array( $decoded['results'][0] ) ) {
			return self::upstream_error_result( $parsed, $source_url, $fetched_at, $http_status );
		}

		$record       = $decoded['results'][0];
		$last_updated = isset( $decoded['meta']['last_updated'] ) && is_string( $decoded['meta']['last_updated'] )
			? $decoded['meta']['last_updated']
			: null;

		$result = array(
			'outcome'        => 'found',
			'ndc_input'      => (string) $parsed['input'],
			'ndc_normalized' => (string) $parsed['normalized'],
			'lookup_kind'    => (string) $parsed['kind'],
			'data'           => self::map_record( $record, (array) $parsed['candidates'] ),
			'meta'           => array(
				'last_updated' => $last_updated,
				'source_url'   => $source_url,
				'fetched_at'   => $fetched_at,
				'cached'       => false,
			),
		);

		set_transient( $cache_key, $result, Validated_NDC_Settings::get_cache_ttl() );

		return $result;
	}

	/**
	 * Builds the public openFDA search URL without any API key.
	 *
	 * @param string   $kind       'package' or 'product'.
	 * @param string[] $candidates Hyphenated openFDA NDC candidates (ASCII digits & hyphens only).
	 * @return string
	 */
	public static function build_source_url( string $kind, array $candidates ): string {
		$field   = 'package' === $kind ? 'packaging.package_ndc' : 'product_ndc';
		$clauses = array();
		foreach ( $candidates as $candidate ) {
			$clauses[] = $field . ':%22' . rawurlencode( (string) $candidate ) . '%22';
		}

		return self::ENDPOINT . '?search=' . implode( '+', $clauses ) . '&limit=5';
	}

	/**
	 * Appends api_key to a request URL when a key is configured.
	 *
	 * @param string $url     Public source URL.
	 * @param string $api_key Optional openFDA API key.
	 * @return string
	 */
	private static function append_api_key( string $url, string $api_key ): string {
		if ( '' === $api_key ) {
			return $url;
		}
		return $url . '&api_key=' . rawurlencode( $api_key );
	}

	/**
	 * Detects whether a WordPress HTTP WP_Error represents a timeout.
	 *
	 * @param WP_Error $error Transport error from wp_remote_get().
	 * @return bool
	 */
	private static function is_timeout_error( WP_Error $error ): bool {
		$message = strtolower( $error->get_error_message() );
		return str_contains( $message, 'timed out' )
			|| str_contains( $message, 'timeout' )
			|| str_contains( $message, 'curl error 28' );
	}

	/**
	 * Builds an honest upstream-error response without caching.
	 *
	 * @param array<string, mixed> $parsed      Parsed NDC descriptor.
	 * @param string               $source_url  Public openFDA URL.
	 * @param string               $fetched_at  ISO-8601 UTC timestamp.
	 * @param int                  $http_status HTTP status code returned by openFDA.
	 * @return array<string, mixed>
	 */
	private static function upstream_error_result( array $parsed, string $source_url, string $fetched_at, int $http_status ): array {
		return array(
			'outcome'        => 'upstream_error',
			'ndc_input'      => (string) $parsed['input'],
			'ndc_normalized' => (string) $parsed['normalized'],
			'message'        => sprintf(
				/* translators: %d: HTTP status code returned by openFDA. */
				__( 'openFDA returned an unexpected error (HTTP %d). Try again later.', 'validated-ndc-lookup' ),
				$http_status
			),
			'data'           => null,
			'meta'           => array(
				'last_updated' => null,
				'source_url'   => $source_url,
				'fetched_at'   => $fetched_at,
				'cached'       => false,
			),
		);
	}

	/**
	 * Maps one openFDA NDC directory record into our compact JSON shape.
	 *
	 * @param array<string, mixed> $record     Raw openFDA result object.
	 * @param string[]             $candidates Candidate NDC strings queried.
	 * @return array<string, mixed>
	 */
	private static function map_record( array $record, array $candidates ): array {
		$packaging           = array();
		$matched_package_ndc = null;

		if ( isset( $record['packaging'] ) && is_array( $record['packaging'] ) ) {
			foreach ( $record['packaging'] as $pkg ) {
				if ( ! is_array( $pkg ) ) {
					continue;
				}
				$pkg_ndc = self::nullable_string( $pkg['package_ndc'] ?? null );
				if ( null !== $pkg_ndc && in_array( $pkg_ndc, $candidates, true ) ) {
					$matched_package_ndc = $pkg_ndc;
				}
				$packaging[] = array(
					'package_ndc'          => $pkg_ndc,
					'description'          => self::nullable_string( $pkg['description'] ?? null ),
					'marketing_start_date' => self::format_fda_date( $pkg['marketing_start_date'] ?? null ),
					'marketing_end_date'   => self::format_fda_date( $pkg['marketing_end_date'] ?? null ),
					'sample'               => isset( $pkg['sample'] ) ? (bool) $pkg['sample'] : null,
				);
			}
		}

		$active_ingredients = array();
		if ( isset( $record['active_ingredients'] ) && is_array( $record['active_ingredients'] ) ) {
			foreach ( $record['active_ingredients'] as $ingredient ) {
				if ( ! is_array( $ingredient ) ) {
					continue;
				}
				$active_ingredients[] = array(
					'name'     => self::nullable_string( $ingredient['name'] ?? null ),
					'strength' => self::nullable_string( $ingredient['strength'] ?? null ),
				);
			}
		}

		$routes = array();
		if ( isset( $record['route'] ) && is_array( $record['route'] ) ) {
			foreach ( $record['route'] as $route ) {
				if ( is_string( $route ) && '' !== trim( $route ) ) {
					$routes[] = trim( $route );
				}
			}
		}

		return array(
			'product_ndc'             => self::nullable_string( $record['product_ndc'] ?? null ),
			'matched_package_ndc'     => $matched_package_ndc,
			'brand_name'              => self::nullable_string( $record['brand_name'] ?? null ),
			'generic_name'            => self::nullable_string( $record['generic_name'] ?? null ),
			'labeler_name'            => self::nullable_string( $record['labeler_name'] ?? null ),
			'dosage_form'             => self::nullable_string( $record['dosage_form'] ?? null ),
			'route'                   => $routes,
			'product_type'            => self::nullable_string( $record['product_type'] ?? null ),
			'marketing_category'      => self::nullable_string( $record['marketing_category'] ?? null ),
			'application_number'      => self::nullable_string( $record['application_number'] ?? null ),
			'finished'                => isset( $record['finished'] ) ? (bool) $record['finished'] : null,
			'marketing_start_date'    => self::format_fda_date( $record['marketing_start_date'] ?? null ),
			'marketing_end_date'      => self::format_fda_date( $record['marketing_end_date'] ?? null ),
			'listing_expiration_date' => self::format_fda_date( $record['listing_expiration_date'] ?? null ),
			'active_ingredients'      => $active_ingredients,
			'packaging'               => $packaging,
		);
	}

	/**
	 * Converts an openFDA YYYYMMDD date string to ISO YYYY-MM-DD, or passes through / null.
	 *
	 * @param mixed $value Raw date value from openFDA.
	 * @return string|null
	 */
	private static function format_fda_date( $value ): ?string {
		$str = self::nullable_string( $value );
		if ( null === $str ) {
			return null;
		}
		if ( 1 === preg_match( '/^([0-9]{4})([0-9]{2})([0-9]{2})$/', $str, $m ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return $str;
	}

	/**
	 * Trims a string value or returns null when absent/empty.
	 *
	 * @param mixed $value Raw field value.
	 * @return string|null
	 */
	private static function nullable_string( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$trimmed = trim( $value );
		return '' === $trimmed ? null : $trimmed;
	}
}
