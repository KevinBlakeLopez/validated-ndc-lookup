<?php
/**
 * REST API controller for GET validated-ndc/v1/lookup.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles the authenticated editor-only NDC lookup REST route.
 */
class Validated_NDC_REST_Controller {

	/**
	 * Hooks route registration into rest_api_init.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers GET validated-ndc/v1/lookup.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			VALIDATED_NDC_REST_NAMESPACE,
			'/lookup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_lookup' ),
				'permission_callback' => array( __CLASS__, 'check_permissions' ),
				'args'                => array(
					'ndc' => array(
						'description'       => __( 'National Drug Code (4-4-2, 5-3-2, 5-4-1, 11-digit 5-4-2, or hyphenated product NDC).', 'validated-ndc-lookup' ),
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => array( __CLASS__, 'sanitize_ndc_param' ),
						'validate_callback' => array( __CLASS__, 'validate_ndc_param' ),
					),
				),
			)
		);
	}

	/**
	 * Ensures the caller is logged in and has an editing capability.
	 *
	 * @return bool|WP_Error
	 */
	public static function check_permissions() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'You must be logged in to look up NDCs.', 'validated-ndc-lookup' ),
				array( 'status' => 401 )
			);
		}

		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to use NDC lookup.', 'validated-ndc-lookup' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Sanitizes the ndc query parameter without altering non-ASCII digits (which validation rejects).
	 *
	 * @param mixed $value Raw parameter value.
	 * @return string
	 */
	public static function sanitize_ndc_param( $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Validates the ndc query parameter via Validated_NDC_Parser.
	 *
	 * @param mixed $value Parameter value.
	 * @return bool|WP_Error
	 */
	public static function validate_ndc_param( $value ) {
		if ( ! is_string( $value ) ) {
			return new WP_Error(
				'validated_ndc_invalid',
				__( 'NDC parameter must be a string.', 'validated-ndc-lookup' ),
				array( 'status' => 400 )
			);
		}
		$parsed = Validated_NDC_Parser::parse( $value );
		return is_wp_error( $parsed ) ? $parsed : true;
	}

	/**
	 * Handles GET validated-ndc/v1/lookup?ndc=...
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_lookup( WP_REST_Request $request ) {
		$ndc    = (string) $request->get_param( 'ndc' );
		$parsed = Validated_NDC_Parser::parse( $ndc );

		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$result = Validated_NDC_Client::lookup( $parsed );

		if ( 'found' === $result['outcome'] ) {
			$response = new WP_REST_Response( $result, 200 );
			$response->header( 'Cache-Control', 'private, no-store' );
			return $response;
		}

		$status_map = array(
			'not_found'       => 404,
			'rate_limited'    => 429,
			'invalid_api_key' => 502,
			'timeout'         => 504,
			'upstream_error'  => 502,
		);

		$outcome = (string) ( $result['outcome'] ?? 'upstream_error' );
		$status  = $status_map[ $outcome ] ?? 502;
		$code    = 'validated_ndc_' . $outcome;

		return new WP_Error(
			$code,
			(string) ( $result['message'] ?? __( 'Lookup failed.', 'validated-ndc-lookup' ) ),
			array(
				'status'         => $status,
				'outcome'        => $outcome,
				'ndc_normalized' => $result['ndc_normalized'] ?? null,
				'meta'           => $result['meta'] ?? array(),
			)
		);
	}
}
