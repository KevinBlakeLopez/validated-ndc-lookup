<?php
/**
 * Tests for Validated_NDC_Client using pre_http_request mocks and saved fixtures.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies openFDA querying, response mapping, error classification, caching, and API key privacy.
 */
class Validated_NDC_Client_Test extends WP_UnitTestCase {

	/**
	 * Active HTTP mock callback removed in tear_down().
	 *
	 * @var callable|null
	 */
	private $http_mock = null;

	/**
	 * Cleans up options, transients, and HTTP filter after each test.
	 */
	public function tear_down(): void {
		if ( null !== $this->http_mock ) {
			remove_filter( 'pre_http_request', $this->http_mock, 10 );
			$this->http_mock = null;
		}
		delete_option( Validated_NDC_Settings::OPTION_API_KEY );
		delete_option( Validated_NDC_Settings::OPTION_CACHE_TTL );
		delete_transient( 'validated_ndc_pkg_00069315083' );
		delete_transient( 'validated_ndc_pkg_70069016110' );
		delete_transient( 'validated_ndc_prod_000693150' );
		delete_transient( 'validated_ndc_prod_000000000' );
		parent::tear_down();
	}

	/**
	 * Loads a saved JSON fixture from tests/fixtures/.
	 *
	 * @param string $filename Fixture file name.
	 * @return string
	 */
	private function fixture( string $filename ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local test fixture.
		return (string) file_get_contents( __DIR__ . '/fixtures/' . $filename );
	}

	/**
	 * Registers a pre_http_request mock callback.
	 *
	 * @param callable $callback Mock handler returning WP HTTP array or WP_Error.
	 * @return void
	 */
	private function mock_http( callable $callback ): void {
		$this->http_mock = $callback;
		add_filter( 'pre_http_request', $this->http_mock, 10, 3 );
	}

	/**
	 * Maps a real 4-4-2 package fixture, caches it, and serves cache hits across 11-digit equivalents.
	 */
	public function test_found_package_and_cache_hit_across_equivalent_spellings(): void {
		$calls = 0;
		$body  = $this->fixture( '2026-12-08-openfda-found-package.json' );

		$this->mock_http(
			static function () use ( &$calls, $body ) {
				++$calls;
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

		// First lookup (4-4-2): cache miss.
		$parsed_10 = Validated_NDC_Parser::parse( '0069-3150-83' );
		$first     = Validated_NDC_Client::lookup( $parsed_10 );

		$this->assertSame( 1, $calls );
		$this->assertSame( 'found', $first['outcome'] );
		$this->assertFalse( $first['meta']['cached'] );
		$this->assertSame( '2026-12-08', $first['meta']['last_updated'] );
		$this->assertSame( 'Zithromax', $first['data']['brand_name'] );
		$this->assertSame( 'azithromycin dihydrate', $first['data']['generic_name'] );
		$this->assertSame( 'Pfizer Laboratories Div Pfizer Inc', $first['data']['labeler_name'] );
		$this->assertSame( 'INJECTION, POWDER, LYOPHILIZED, FOR SOLUTION', $first['data']['dosage_form'] );
		$this->assertSame( '0069-3150-83', $first['data']['matched_package_ndc'] );
		$this->assertSame( '1997-01-30', $first['data']['marketing_start_date'] );
		$this->assertSame( '2027-12-31', $first['data']['listing_expiration_date'] );

		// Second lookup via 11-digit unhyphenated equivalent: cache hit, no extra HTTP request.
		$parsed_11 = Validated_NDC_Parser::parse( '00069315083' );
		$second    = Validated_NDC_Client::lookup( $parsed_11 );

		$this->assertSame( 1, $calls );
		$this->assertSame( 'found', $second['outcome'] );
		$this->assertTrue( $second['meta']['cached'] );
		$this->assertSame( '00069315083', $second['ndc_input'] );
	}

	/**
	 * Sends configured API key outbound but never exposes it in source_url.
	 */
	public function test_api_key_sent_outbound_never_in_source_url(): void {
		$secret       = 'MY_PRIVATE_OPENFDA_KEY_777';
		$captured_url = '';
		$body         = $this->fixture( '2026-12-08-openfda-found-532.json' );

		update_option( Validated_NDC_Settings::OPTION_API_KEY, $secret, false );

		$this->mock_http(
			static function ( $preempt, $args, $url ) use ( &$captured_url, $body ) {
				unset( $preempt, $args );
				$captured_url = $url;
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

		$parsed = Validated_NDC_Parser::parse( '70069-0161-10' );
		$result = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 'found', $result['outcome'] );
		$this->assertStringContainsString( 'api_key=' . $secret, $captured_url );
		$this->assertStringNotContainsString( $secret, $result['meta']['source_url'] );
		$this->assertStringNotContainsString( 'api_key', $result['meta']['source_url'] );
	}

	/**
	 * HTTP 404 with openFDA NOT_FOUND returns not_found and caches with shorter TTL.
	 */
	public function test_not_found_404_is_distinct_and_cached(): void {
		$calls = 0;
		$body  = $this->fixture( '2026-12-08-openfda-not-found-404.json' );

		$this->mock_http(
			static function () use ( &$calls, $body ) {
				++$calls;
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => $body,
					'response' => array(
						'code'    => 404,
						'message' => 'Not Found',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$parsed = Validated_NDC_Parser::parse( '0000-0000' );
		$first  = Validated_NDC_Client::lookup( $parsed );
		$second = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 1, $calls );
		$this->assertSame( 'not_found', $first['outcome'] );
		$this->assertFalse( $first['meta']['cached'] );
		$this->assertSame( 'not_found', $second['outcome'] );
		$this->assertTrue( $second['meta']['cached'] );
	}

	/**
	 * HTTP 429 returns rate_limited and is never cached.
	 */
	public function test_rate_limited_429_not_cached(): void {
		$calls = 0;
		$body  = $this->fixture( 'openfda-rate-limited-429.json' );

		$this->mock_http(
			static function () use ( &$calls, $body ) {
				++$calls;
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => $body,
					'response' => array(
						'code'    => 429,
						'message' => 'Too Many Requests',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$parsed = Validated_NDC_Parser::parse( '0069-3150' );
		$first  = Validated_NDC_Client::lookup( $parsed );
		$second = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 2, $calls );
		$this->assertSame( 'rate_limited', $first['outcome'] );
		$this->assertSame( 'rate_limited', $second['outcome'] );
		$this->assertNull( $first['data'] );
	}

	/**
	 * HTTP 500 returns upstream_error and is never cached.
	 */
	public function test_server_error_500_not_cached(): void {
		$calls = 0;
		$body  = $this->fixture( 'openfda-server-error-500.json' );

		$this->mock_http(
			static function () use ( &$calls, $body ) {
				++$calls;
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => $body,
					'response' => array(
						'code'    => 500,
						'message' => 'Internal Server Error',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$parsed = Validated_NDC_Parser::parse( '0069-3150' );
		$first  = Validated_NDC_Client::lookup( $parsed );
		$second = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 2, $calls );
		$this->assertSame( 'upstream_error', $first['outcome'] );
		$this->assertNull( $first['data'] );
	}

	/**
	 * Transport timeout returns timeout outcome and is never cached.
	 */
	public function test_timeout_returns_timeout_and_not_cached(): void {
		$calls = 0;

		$this->mock_http(
			static function () use ( &$calls ) {
				++$calls;
				return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds' );
			}
		);

		$parsed = Validated_NDC_Parser::parse( '0069-3150' );
		$first  = Validated_NDC_Client::lookup( $parsed );
		$second = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 2, $calls );
		$this->assertSame( 'timeout', $first['outcome'] );
		$this->assertNull( $first['data'] );
	}

	/**
	 * A key openFDA rejects (recorded 403 API_KEY_INVALID) returns invalid_api_key, is never cached, and never leaks.
	 */
	public function test_invalid_api_key_403_is_distinct_and_not_cached(): void {
		$secret = 'REJECTED_OPENFDA_KEY_403';
		$calls  = 0;
		$body   = $this->fixture( '2026-12-09-openfda-invalid-api-key-403.json' );

		update_option( Validated_NDC_Settings::OPTION_API_KEY, $secret, false );

		$this->mock_http(
			static function () use ( &$calls, $body ) {
				++$calls;
				return array(
					'headers'  => array( 'content-type' => 'application/json' ),
					'body'     => $body,
					'response' => array(
						'code'    => 403,
						'message' => 'Forbidden',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$parsed = Validated_NDC_Parser::parse( '0069-3150-83' );
		$first  = Validated_NDC_Client::lookup( $parsed );
		$second = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 2, $calls );
		$this->assertSame( 'invalid_api_key', $first['outcome'] );
		$this->assertSame( 'invalid_api_key', $second['outcome'] );
		$this->assertFalse( $second['meta']['cached'] );
		$this->assertNull( $first['data'] );
		$this->assertStringContainsString( 'API key', $first['message'] );
		$this->assertStringNotContainsString( 'Try again', $first['message'] );
		$this->assertStringNotContainsString( $secret, wp_json_encode( $first ) );
	}

	/**
	 * Any other 403 stays upstream_error; with a key saved, the message points at the key.
	 */
	public function test_other_403_is_upstream_error_with_key_hint_only_when_key_set(): void {
		$this->mock_http(
			static function () {
				return array(
					'headers'  => array( 'content-type' => 'text/html' ),
					'body'     => '<html>Forbidden</html>',
					'response' => array(
						'code'    => 403,
						'message' => 'Forbidden',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$parsed  = Validated_NDC_Parser::parse( '0069-3150-83' );
		$without = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 'upstream_error', $without['outcome'] );
		$this->assertStringNotContainsString( 'API key', $without['message'] );

		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'SOME_SAVED_KEY', false );
		$with = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( 'upstream_error', $with['outcome'] );
		$this->assertStringContainsString( 'API key', $with['message'] );
	}

	/**
	 * A hyphenated product NDC queries product_ndc, maps the recorded product fixture, and caches under its own key.
	 */
	public function test_found_product_ndc_queries_product_field_and_caches(): void {
		$calls        = 0;
		$captured_url = '';
		$body         = $this->fixture( '2026-12-08-openfda-found-product.json' );

		$this->mock_http(
			static function ( $preempt, $args, $url ) use ( &$calls, &$captured_url, $body ) {
				unset( $preempt, $args );
				++$calls;
				$captured_url = $url;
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

		$parsed = Validated_NDC_Parser::parse( '0069-3150' );
		$first  = Validated_NDC_Client::lookup( $parsed );
		$second = Validated_NDC_Client::lookup( $parsed );

		$this->assertSame( Validated_NDC_Client::ENDPOINT . '?search=product_ndc:%220069-3150%22&limit=5', $captured_url );
		$this->assertSame( 1, $calls );
		$this->assertSame( 'found', $first['outcome'] );
		$this->assertSame( 'product', $first['lookup_kind'] );
		$this->assertFalse( $first['meta']['cached'] );
		$this->assertSame( '0069-3150', $first['data']['product_ndc'] );
		$this->assertSame( 'Zithromax', $first['data']['brand_name'] );
		$this->assertNull( $first['data']['matched_package_ndc'] );
		$this->assertTrue( $second['meta']['cached'] );
		$this->assertIsArray( get_transient( 'validated_ndc_prod_000693150' ) );
	}
}
