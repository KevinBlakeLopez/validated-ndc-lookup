<?php
/**
 * Tests for Validated_NDC_Settings (Settings API, autoload off, sanitization).
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies Settings API registration, sanitization, and API key handling.
 */
class Validated_NDC_Settings_Test extends WP_UnitTestCase {

	/**
	 * Resets plugin options before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		delete_option( Validated_NDC_Settings::OPTION_API_KEY );
		delete_option( Validated_NDC_Settings::OPTION_CACHE_TTL );
		delete_option( Validated_NDC_Settings::OPTION_POST_TYPES );
		unset( $_POST['option_page'], $_POST['validated_ndc_clear_api_key'] );
	}

	/**
	 * Defaults match specification: empty key, 24h TTL, page & post enabled.
	 */
	public function test_defaults(): void {
		$this->assertSame( '', Validated_NDC_Settings::get_api_key() );
		$this->assertFalse( Validated_NDC_Settings::has_api_key() );
		$this->assertSame( DAY_IN_SECONDS, Validated_NDC_Settings::get_cache_ttl() );
		$this->assertSame( array( 'page', 'post' ), Validated_NDC_Settings::get_enabled_post_types() );
	}

	/**
	 * Settings are registered under Settings API with show_in_rest disabled.
	 */
	public function test_settings_registered_not_in_rest(): void {
		Validated_NDC_Settings::register_settings();
		$registered = get_registered_settings();

		$this->assertArrayHasKey( Validated_NDC_Settings::OPTION_API_KEY, $registered );
		$this->assertFalse( $registered[ Validated_NDC_Settings::OPTION_API_KEY ]['show_in_rest'] );
		$this->assertArrayHasKey( Validated_NDC_Settings::OPTION_CACHE_TTL, $registered );
		$this->assertArrayHasKey( Validated_NDC_Settings::OPTION_POST_TYPES, $registered );
	}

	/**
	 * API key is stored in wp_options with autoload disabled.
	 */
	public function test_api_key_option_has_autoload_off(): void {
		global $wpdb;

		Validated_NDC_Settings::activate();
		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'TEST_KEY_12345' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verifying wp_options autoload column.
		$autoload = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT autoload FROM {$wpdb->options} WHERE option_name = %s",
				Validated_NDC_Settings::OPTION_API_KEY
			)
		);

		$this->assertContains( $autoload, array( 'off', 'no' ) );
		$this->assertSame( 'TEST_KEY_12345', Validated_NDC_Settings::get_api_key() );
	}

	/**
	 * Rendered settings page never echoes the stored API key into HTML.
	 */
	public function test_settings_page_never_echoes_api_key(): void {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$secret = 'SUPER_SECRET_OPENFDA_KEY_999';
		update_option( Validated_NDC_Settings::OPTION_API_KEY, $secret, false );

		Validated_NDC_Settings::register_settings();
		$previous_title   = $GLOBALS['title'] ?? null;
		$GLOBALS['title'] = 'Validated NDC Lookup';
		ob_start();
		Validated_NDC_Settings::render_settings_page();
		$html = (string) ob_get_clean();
		if ( null === $previous_title ) {
			unset( $GLOBALS['title'] );
		} else {
			$GLOBALS['title'] = $previous_title;
		}

		$this->assertStringNotContainsString( $secret, $html );
		$this->assertStringContainsString( 'An openFDA API key is currently stored.', $html );
		$this->assertStringContainsString( 'not affiliated with or endorsed by', $html );
	}

	/**
	 * Blank form submission keeps existing API key; clear checkbox removes it.
	 */
	public function test_api_key_keep_on_blank_and_clear_on_checkbox(): void {
		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'EXISTING_KEY_1', false );

		$_POST['option_page'] = Validated_NDC_Settings::OPTION_GROUP;
		$this->assertSame( 'EXISTING_KEY_1', Validated_NDC_Settings::sanitize_api_key( '' ) );

		$_POST['validated_ndc_clear_api_key'] = '1';
		$this->assertSame( '', Validated_NDC_Settings::sanitize_api_key( '' ) );
	}

	/**
	 * Cache TTL is clamped to [MIN_CACHE_TTL, MAX_CACHE_TTL].
	 */
	public function test_cache_ttl_sanitization(): void {
		$this->assertSame( Validated_NDC_Settings::MIN_CACHE_TTL, Validated_NDC_Settings::sanitize_cache_ttl( 10 ) );
		$this->assertSame( Validated_NDC_Settings::MAX_CACHE_TTL, Validated_NDC_Settings::sanitize_cache_ttl( 9999999 ) );
		$this->assertSame( 3600, Validated_NDC_Settings::sanitize_cache_ttl( '3600' ) );
		$this->assertSame( Validated_NDC_Settings::DEFAULT_CACHE_TTL, Validated_NDC_Settings::sanitize_cache_ttl( 'invalid' ) );
	}

	/**
	 * Post types sanitization filters out unknown/non-editor post types.
	 */
	public function test_post_types_sanitization(): void {
		$result = Validated_NDC_Settings::sanitize_post_types( array( 'page', 'nonexistent_cpt', 'attachment', 'page', 'post' ) );
		$this->assertSame( array( 'page', 'post' ), $result );
		$this->assertSame( array(), Validated_NDC_Settings::sanitize_post_types( null ) );
	}
}
