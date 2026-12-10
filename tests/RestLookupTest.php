<?php
/**
 * Tests for GET validated-ndc/v1/lookup REST endpoint.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies REST authentication, authorization, validation, caching, and error status codes.
 */
class Validated_NDC_REST_Lookup_Test extends WP_UnitTestCase {

	/**
	 * Active HTTP mock callback removed in tear_down().
	 *
	 * @var callable|null
	 */
	private $http_mock = null;

	/**
	 * Cleans up test state after each test.
	 */
	public function tear_down(): void {
		if ( null !== $this->http_mock ) {
			remove_filter( 'pre_http_request', $this->http_mock, 10 );
			$this->http_mock = null;
		}
		wp_set_current_user( 0 );
		delete_option( Validated_NDC_Settings::OPTION_API_KEY );
		delete_transient( 'validated_ndc_pkg_00069315083' );
		delete_transient( 'validated_ndc_prod_000000000' );
		delete_transient( 'validated_ndc_prod_000693150' );
		parent::tear_down();
	}

	/**
	 * Loads a JSON fixture.
	 *
	 * @param string $filename Fixture name.
	 * @return string
	 */
	private function fixture( string $filename ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local test fixture.
		return (string) file_get_contents( __DIR__ . '/fixtures/' . $filename );
	}

	/**
	 * Registers a pre_http_request mock.
	 *
	 * @param callable $callback Mock handler.
	 * @return void
	 */
	private function mock_http( callable $callback ): void {
		$this->http_mock = $callback;
		add_filter( 'pre_http_request', $this->http_mock, 10, 3 );
	}

	/**
	 * Dispatches a GET /validated-ndc/v1/lookup request.
	 *
	 * @param string|null $ndc Optional ndc query parameter.
	 * @return WP_REST_Response
	 */
	private function dispatch_lookup( ?string $ndc = '0069-3150-83' ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/validated-ndc/v1/lookup' );
		if ( null !== $ndc ) {
			$request->set_param( 'ndc', $ndc );
		}
		return rest_do_request( $request );
	}

	/**
	 * Unauthenticated requests receive HTTP 401.
	 */
	public function test_unauthenticated_request_returns_401(): void {
		wp_set_current_user( 0 );
		$response = $this->dispatch_lookup( '0069-3150-83' );
		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * Subscribers without editing capability receive HTTP 403.
	 */
	public function test_subscriber_without_edit_capability_returns_403(): void {
		$subscriber_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		$response = $this->dispatch_lookup( '0069-3150-83' );
		$this->assertSame( 403, $response->get_status() );
	}

	/**
	 * Bad input (ambiguous 10-digit, non-ASCII, missing) returns HTTP 400.
	 */
	public function test_bad_input_returns_400(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$missing = $this->dispatch_lookup( null );
		$this->assertSame( 400, $missing->get_status() );

		$ambiguous = $this->dispatch_lookup( '0069315083' );
		$this->assertSame( 400, $ambiguous->get_status() );

		$unicode = $this->dispatch_lookup( '００６９-３１５０-８３' );
		$this->assertSame( 400, $unicode->get_status() );
	}

	/**
	 * Editor lookup returns 200 with mapped shape, metadata, and no API key leakage.
	 */
	public function test_editor_found_lookup_returns_200_with_meta(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'SECRET_REST_KEY', false );

		$body = $this->fixture( '2026-12-08-openfda-found-package.json' );
		$this->mock_http(
			static function () use ( $body ) {
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => $body,
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$response = $this->dispatch_lookup( '0069-3150-83' );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'private, no-store', $response->get_headers()['Cache-Control'] );
		$this->assertSame( 'found', $data['outcome'] );
		$this->assertSame( 'Zithromax', $data['data']['brand_name'] );
		$this->assertSame( '2026-12-08', $data['meta']['last_updated'] );
		$this->assertNotEmpty( $data['meta']['fetched_at'] );
		$this->assertStringNotContainsString( 'SECRET_REST_KEY', wp_json_encode( $data ) );
	}

	/**
	 * Editor product-NDC lookup returns 200 with the product mapped and no matched package.
	 */
	public function test_editor_found_product_lookup_returns_200(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		$body = $this->fixture( '2026-12-08-openfda-found-product.json' );
		$this->mock_http(
			static function () use ( $body ) {
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => $body,
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$response = $this->dispatch_lookup( '0069-3150' );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'found', $data['outcome'] );
		$this->assertSame( 'product', $data['lookup_kind'] );
		$this->assertSame( '0069-3150', $data['data']['product_ndc'] );
		$this->assertNull( $data['data']['matched_package_ndc'] );
		$this->assertStringContainsString( 'product_ndc:%220069-3150%22', $data['meta']['source_url'] );
	}

	/**
	 * Maps not_found, rate_limited, server error, a rejected API key, and timeout to distinct HTTP statuses or codes.
	 */
	public function test_error_outcomes_map_to_distinct_http_statuses(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );

		// 404 Not Found.
		$body_404 = $this->fixture( '2026-12-08-openfda-not-found-404.json' );
		$this->mock_http(
			static fn() => array(
				'headers'  => array(),
				'body'     => $body_404,
				'response' => array(
					'code'    => 404,
					'message' => 'Not Found',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$res_404 = $this->dispatch_lookup( '0000-0000' );
		$this->assertSame( 404, $res_404->get_status() );
		$this->assertSame( 'validated_ndc_not_found', $res_404->get_data()['code'] );

		remove_filter( 'pre_http_request', $this->http_mock, 10 );

		// 429 Rate Limited.
		$body_429 = $this->fixture( 'openfda-rate-limited-429.json' );
		$this->mock_http(
			static fn() => array(
				'headers'  => array(),
				'body'     => $body_429,
				'response' => array(
					'code'    => 429,
					'message' => 'Too Many Requests',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$res_429 = $this->dispatch_lookup( '0069-3150' );
		$this->assertSame( 429, $res_429->get_status() );
		$this->assertSame( 'validated_ndc_rate_limited', $res_429->get_data()['code'] );

		remove_filter( 'pre_http_request', $this->http_mock, 10 );

		// 500 Upstream Error -> 502.
		$body_500 = $this->fixture( 'openfda-server-error-500.json' );
		$this->mock_http(
			static fn() => array(
				'headers'  => array(),
				'body'     => $body_500,
				'response' => array(
					'code'    => 500,
					'message' => 'Internal Server Error',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$res_502 = $this->dispatch_lookup( '0069-3150' );
		$this->assertSame( 502, $res_502->get_status() );
		$this->assertSame( 'validated_ndc_upstream_error', $res_502->get_data()['code'] );

		remove_filter( 'pre_http_request', $this->http_mock, 10 );

		// 403 API_KEY_INVALID -> 502 with its own code, key never echoed.
		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'REJECTED_REST_KEY', false );
		$body_403 = $this->fixture( '2026-12-09-openfda-invalid-api-key-403.json' );
		$this->mock_http(
			static fn() => array(
				'headers'  => array(),
				'body'     => $body_403,
				'response' => array(
					'code'    => 403,
					'message' => 'Forbidden',
				),
				'cookies'  => array(),
				'filename' => null,
			)
		);
		$res_key = $this->dispatch_lookup( '0069-3150' );
		$this->assertSame( 502, $res_key->get_status() );
		$this->assertSame( 'validated_ndc_invalid_api_key', $res_key->get_data()['code'] );
		$this->assertStringNotContainsString( 'REJECTED_REST_KEY', wp_json_encode( $res_key->get_data() ) );
		delete_option( Validated_NDC_Settings::OPTION_API_KEY );

		remove_filter( 'pre_http_request', $this->http_mock, 10 );

		// Timeout -> 504.
		$this->mock_http(
			static fn() => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' )
		);
		$res_504 = $this->dispatch_lookup( '0069-3150' );
		$this->assertSame( 504, $res_504->get_status() );
		$this->assertSame( 'validated_ndc_timeout', $res_504->get_data()['code'] );
	}
}
