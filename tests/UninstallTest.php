<?php
/**
 * Tests for uninstall.php cleanup of plugin options and transients.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies uninstall.php deletes all plugin options and transients while sparing unrelated data.
 */
class Validated_NDC_Uninstall_Test extends WP_UnitTestCase {

	/**
	 * Cleans up sentinel options created by the test.
	 */
	public function tear_down(): void {
		delete_option( 'validated_ndc_unrelated_sentinel_keep' );
		delete_transient( 'other_plugin_transient_keep' );
		parent::tear_down();
	}

	/**
	 * Running uninstall.php removes plugin options and transients without touching unrelated rows.
	 */
	public function test_uninstall_deletes_plugin_options_and_transients(): void {
		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'KEY_TO_DELETE', false );
		update_option( Validated_NDC_Settings::OPTION_CACHE_TTL, 3600 );
		update_option( Validated_NDC_Settings::OPTION_POST_TYPES, array( 'page' ) );

		set_transient( 'validated_ndc_pkg_00069315083', array( 'outcome' => 'found' ), HOUR_IN_SECONDS );
		set_transient( 'validated_ndc_prod_000000000', array( 'outcome' => 'not_found' ), MINUTE_IN_SECONDS );

		update_option( 'other_plugin_option_keep', 'still_here' );
		set_transient( 'other_plugin_transient_keep', 'still_here', HOUR_IN_SECONDS );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core uninstall guard constant.
			define( 'WP_UNINSTALL_PLUGIN', 'validated-ndc-lookup/validated-ndc-lookup.php' );
		}

		require dirname( __DIR__ ) . '/uninstall.php';

		$this->assertFalse( get_option( Validated_NDC_Settings::OPTION_API_KEY, false ) );
		$this->assertFalse( get_option( Validated_NDC_Settings::OPTION_CACHE_TTL, false ) );
		$this->assertFalse( get_option( Validated_NDC_Settings::OPTION_POST_TYPES, false ) );
		$this->assertFalse( get_transient( 'validated_ndc_pkg_00069315083' ) );
		$this->assertFalse( get_transient( 'validated_ndc_prod_000000000' ) );

		$this->assertSame( 'still_here', get_option( 'other_plugin_option_keep' ) );
		$this->assertSame( 'still_here', get_transient( 'other_plugin_transient_keep' ) );
		delete_option( 'other_plugin_option_keep' );
	}
}
