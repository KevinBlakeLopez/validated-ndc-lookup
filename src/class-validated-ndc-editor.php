<?php
/**
 * Block-editor asset registration for Validated NDC Lookup.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the zero-build editor sidebar script and stylesheet on enabled post types.
 */
class Validated_NDC_Editor {

	/**
	 * Script and style handle.
	 */
	public const HANDLE = 'validated-ndc-editor';

	/**
	 * Registers block-editor hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Enqueues the sidebar script and styles when the current screen and user qualify.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		if ( ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_pages' ) ) {
			return;
		}

		$post_type = self::current_post_type();
		if ( '' === $post_type || ! in_array( $post_type, Validated_NDC_Settings::get_enabled_post_types(), true ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			VALIDATED_NDC_PLUGIN_URL . 'assets/editor.js',
			array(
				'wp-api-fetch',
				'wp-components',
				'wp-editor',
				'wp-element',
				'wp-i18n',
				'wp-plugins',
				'wp-url',
			),
			VALIDATED_NDC_VERSION,
			array( 'in_footer' => true )
		);

		$config = array(
			'restPath' => '/' . VALIDATED_NDC_REST_NAMESPACE . '/lookup',
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.validatedNdcLookup = ' . wp_json_encode( $config ) . ';',
			'before'
		);

		wp_enqueue_style(
			self::HANDLE,
			VALIDATED_NDC_PLUGIN_URL . 'assets/editor.css',
			array( 'wp-components' ),
			VALIDATED_NDC_VERSION
		);
	}

	/**
	 * Resolves the post type of the currently open editor screen.
	 *
	 * @return string
	 */
	private static function current_post_type(): string {
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen instanceof WP_Screen && is_string( $screen->post_type ) && '' !== $screen->post_type ) {
				return $screen->post_type;
			}
		}

		$post = get_post();
		if ( $post instanceof WP_Post && is_string( $post->post_type ) ) {
			return $post->post_type;
		}

		return '';
	}
}
