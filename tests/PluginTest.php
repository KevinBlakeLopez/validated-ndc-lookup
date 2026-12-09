<?php
/**
 * Smoke tests for the Validated NDC Lookup plugin bootstrap.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies the plugin loads cleanly inside WordPress.
 */
class Validated_NDC_Plugin_Test extends WP_UnitTestCase {

	/**
	 * Plugin constants and bootstrap hook are registered.
	 */
	public function test_plugin_constants_and_init_hook(): void {
		$this->assertTrue( defined( 'VALIDATED_NDC_VERSION' ) );
		$this->assertSame( 'validated-ndc/v1', VALIDATED_NDC_REST_NAMESPACE );
		$this->assertIsInt( has_action( 'plugins_loaded', 'validated_ndc_init' ) );
	}
}
