<?php
/**
 * Live integration test against api.fda.gov (opt-in via VALIDATED_NDC_LIVE_TEST=1).
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies real openFDA responses when explicitly enabled.
 */
class Validated_NDC_Live_OpenFDA_Test extends WP_UnitTestCase {

	/**
	 * Hits live openFDA for both a 4-4-2 package NDC and an 11-digit HIPAA 5-4-2 NDC.
	 */
	public function test_live_openfda_lookup(): void {
		if ( '1' !== getenv( 'VALIDATED_NDC_LIVE_TEST' ) ) {
			$this->markTestSkipped( 'Set VALIDATED_NDC_LIVE_TEST=1 to run the live openFDA test.' );
		}

		$parsed_442 = Validated_NDC_Parser::parse( '0069-3150-83' );
		$this->assertIsArray( $parsed_442 );
		$result_442 = Validated_NDC_Client::lookup( $parsed_442, true );

		$this->assertSame( 'found', $result_442['outcome'] );
		$this->assertSame( '0069-3150', $result_442['data']['product_ndc'] );
		$this->assertNotEmpty( $result_442['meta']['last_updated'] );

		$parsed_11 = Validated_NDC_Parser::parse( '70069-0161-10' );
		$this->assertIsArray( $parsed_11 );
		$result_11 = Validated_NDC_Client::lookup( $parsed_11, true );

		$this->assertSame( 'found', $result_11['outcome'] );
		$this->assertSame( '70069-161', $result_11['data']['product_ndc'] );
		$this->assertSame( '70069-161-10', $result_11['data']['matched_package_ndc'] );
	}
}
