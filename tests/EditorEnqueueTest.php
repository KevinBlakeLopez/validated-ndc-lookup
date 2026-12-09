<?php
/**
 * Tests for Validated_NDC_Editor asset enqueueing and API key privacy.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies editor script enqueueing respects post type settings, capabilities, and secret privacy.
 */
class Validated_NDC_Editor_Enqueue_Test extends WP_UnitTestCase {

	/**
	 * Resets script queue, screen, user, and options before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_dequeue_script( Validated_NDC_Editor::HANDLE );
		wp_deregister_script( Validated_NDC_Editor::HANDLE );
		wp_dequeue_style( Validated_NDC_Editor::HANDLE );
		wp_deregister_style( Validated_NDC_Editor::HANDLE );
		delete_option( Validated_NDC_Settings::OPTION_POST_TYPES );
		delete_option( Validated_NDC_Settings::OPTION_API_KEY );
	}

	/**
	 * Cleans up current user and screen after each test.
	 */
	public function tear_down(): void {
		wp_set_current_user( 0 );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Enqueues editor script and style on enabled post types for editors, without leaking the API key.
	 */
	public function test_enqueues_on_enabled_post_type_without_api_key(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		update_option( Validated_NDC_Settings::OPTION_API_KEY, 'SUPER_SECRET_EDITOR_KEY', false );

		set_current_screen( 'page' );
		Validated_NDC_Editor::enqueue_assets();

		$this->assertTrue( wp_script_is( Validated_NDC_Editor::HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Validated_NDC_Editor::HANDLE, 'enqueued' ) );

		$before = wp_scripts()->get_data( Validated_NDC_Editor::HANDLE, 'before' );
		$joined = is_array( $before ) ? implode( "\n", $before ) : '';

		$this->assertStringContainsString( (string) wp_json_encode( '/validated-ndc/v1/lookup' ), $joined );
		$this->assertStringNotContainsString( 'SUPER_SECRET_EDITOR_KEY', $joined );
	}

	/**
	 * Does not enqueue on post types excluded by settings.
	 */
	public function test_skips_disabled_post_type(): void {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		update_option( Validated_NDC_Settings::OPTION_POST_TYPES, array( 'page' ) );

		set_current_screen( 'post' );
		Validated_NDC_Editor::enqueue_assets();

		$this->assertFalse( wp_script_is( Validated_NDC_Editor::HANDLE, 'enqueued' ) );
	}

	/**
	 * Does not enqueue for subscribers lacking editing capabilities.
	 */
	public function test_skips_subscriber_without_edit_capability(): void {
		$sub_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $sub_id );

		set_current_screen( 'page' );
		Validated_NDC_Editor::enqueue_assets();

		$this->assertFalse( wp_script_is( Validated_NDC_Editor::HANDLE, 'enqueued' ) );
	}
}
