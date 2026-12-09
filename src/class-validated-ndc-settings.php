<?php
/**
 * Settings API page and option helpers for Validated NDC Lookup.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Settings -> Validated NDC Lookup page and manages plugin options.
 */
class Validated_NDC_Settings {

	/**
	 * Settings API option group name.
	 */
	public const OPTION_GROUP = 'validated_ndc_settings';

	/**
	 * Settings page slug under Settings.
	 */
	public const PAGE_SLUG = 'validated-ndc-lookup';

	/**
	 * Option key for the optional openFDA API key (stored with autoload off).
	 */
	public const OPTION_API_KEY = 'validated_ndc_api_key';

	/**
	 * Option key for the found-result cache lifetime in seconds.
	 */
	public const OPTION_CACHE_TTL = 'validated_ndc_cache_ttl';

	/**
	 * Option key for enabled block-editor post types.
	 */
	public const OPTION_POST_TYPES = 'validated_ndc_post_types';

	/**
	 * Default cache lifetime (24 hours in seconds).
	 */
	public const DEFAULT_CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Minimum allowed cache lifetime (5 minutes in seconds).
	 */
	public const MIN_CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Maximum allowed cache lifetime (7 days in seconds).
	 */
	public const MAX_CACHE_TTL = 7 * DAY_IN_SECONDS;

	/**
	 * Default post types where the editor sidebar panel appears.
	 *
	 * @var string[]
	 */
	public const DEFAULT_POST_TYPES = array( 'page', 'post' );

	/**
	 * Registers admin menu, Settings API fields, and option autoload guards.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'added_option', array( __CLASS__, 'ensure_api_key_not_autoloaded' ), 10, 1 );
		add_action( 'updated_option', array( __CLASS__, 'ensure_api_key_not_autoloaded' ), 10, 1 );
	}

	/**
	 * Ensures the API key option row exists with autoload disabled on activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		if ( false === get_option( self::OPTION_API_KEY, false ) ) {
			add_option( self::OPTION_API_KEY, '', '', false );
		} else {
			self::ensure_api_key_not_autoloaded( self::OPTION_API_KEY );
		}
	}

	/**
	 * Forces autoload off whenever the API key option is added or updated.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public static function ensure_api_key_not_autoloaded( string $option ): void {
		if ( self::OPTION_API_KEY !== $option ) {
			return;
		}
		if ( function_exists( 'wp_set_option_autoload' ) ) {
			wp_set_option_autoload( self::OPTION_API_KEY, false );
		}
	}

	/**
	 * Adds the settings page under the WordPress Settings menu.
	 *
	 * @return void
	 */
	public static function add_settings_page(): void {
		add_options_page(
			__( 'Validated NDC Lookup', 'validated-ndc-lookup' ),
			__( 'Validated NDC Lookup', 'validated-ndc-lookup' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Registers settings, sections, and fields via the WordPress Settings API.
	 *
	 * @return void
	 */
	public static function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_API_KEY,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_key' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::OPTION_GROUP,
			self::OPTION_CACHE_TTL,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( __CLASS__, 'sanitize_cache_ttl' ),
				'default'           => self::DEFAULT_CACHE_TTL,
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::OPTION_GROUP,
			self::OPTION_POST_TYPES,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_post_types' ),
				'default'           => self::DEFAULT_POST_TYPES,
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'validated_ndc_openfda_section',
			__( 'openFDA API & Caching', 'validated-ndc-lookup' ),
			array( __CLASS__, 'render_openfda_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_API_KEY,
			__( 'openFDA API Key (optional)', 'validated-ndc-lookup' ),
			array( __CLASS__, 'render_api_key_field' ),
			self::PAGE_SLUG,
			'validated_ndc_openfda_section',
			array( 'label_for' => self::OPTION_API_KEY )
		);

		add_settings_field(
			self::OPTION_CACHE_TTL,
			__( 'Cache Lifetime (seconds)', 'validated-ndc-lookup' ),
			array( __CLASS__, 'render_cache_ttl_field' ),
			self::PAGE_SLUG,
			'validated_ndc_openfda_section',
			array( 'label_for' => self::OPTION_CACHE_TTL )
		);

		add_settings_section(
			'validated_ndc_editor_section',
			__( 'Block Editor', 'validated-ndc-lookup' ),
			array( __CLASS__, 'render_editor_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			self::OPTION_POST_TYPES,
			__( 'Enabled Post Types', 'validated-ndc-lookup' ),
			array( __CLASS__, 'render_post_types_field' ),
			self::PAGE_SLUG,
			'validated_ndc_editor_section'
		);
	}

	/**
	 * Sanitizes the openFDA API key.
	 *
	 * Preserves the existing key when the settings form is submitted with an empty
	 * password input unless the clear checkbox is ticked. Never allows newlines or
	 * non-ASCII characters.
	 *
	 * @param mixed $value Submitted option value.
	 * @return string
	 */
	public static function sanitize_api_key( $value ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by options.php before sanitize_callback runs.
		$is_settings_submit = isset( $_POST['option_page'] ) && self::OPTION_GROUP === sanitize_key( wp_unslash( $_POST['option_page'] ) );

		if ( $is_settings_submit ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by options.php.
			$clear_requested = isset( $_POST['validated_ndc_clear_api_key'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['validated_ndc_clear_api_key'] ) );
			if ( $clear_requested ) {
				return '';
			}
		}

		$cleaned = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';

		if ( '' === $cleaned && $is_settings_submit ) {
			return self::get_api_key();
		}

		if ( '' !== $cleaned && ! preg_match( '/^[A-Za-z0-9_-]+$/', $cleaned ) ) {
			add_settings_error(
				self::OPTION_API_KEY,
				'validated_ndc_invalid_api_key',
				__( 'The openFDA API key must contain only ASCII letters, digits, hyphens, or underscores.', 'validated-ndc-lookup' ),
				'error'
			);
			return self::get_api_key();
		}

		return $cleaned;
	}

	/**
	 * Sanitizes the cache lifetime in seconds, clamping between 5 minutes and 7 days.
	 *
	 * @param mixed $value Submitted cache TTL.
	 * @return int
	 */
	public static function sanitize_cache_ttl( $value ): int {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_CACHE_TTL;
		}
		$ttl = (int) $value;
		if ( $ttl < self::MIN_CACHE_TTL ) {
			return self::MIN_CACHE_TTL;
		}
		if ( $ttl > self::MAX_CACHE_TTL ) {
			return self::MAX_CACHE_TTL;
		}
		return $ttl;
	}

	/**
	 * Sanitizes the list of enabled post types against registered block-editor post types.
	 *
	 * @param mixed $value Submitted post type slugs.
	 * @return string[]
	 */
	public static function sanitize_post_types( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$available = array_keys( self::get_available_post_types() );
		$clean     = array();
		foreach ( $value as $slug ) {
			if ( ! is_scalar( $slug ) ) {
				continue;
			}
			$key = sanitize_key( (string) $slug );
			if ( in_array( $key, $available, true ) && ! in_array( $key, $clean, true ) ) {
				$clean[] = $key;
			}
		}
		return $clean;
	}

	/**
	 * Returns the stored openFDA API key, or empty string if none is configured.
	 *
	 * @return string
	 */
	public static function get_api_key(): string {
		$value = get_option( self::OPTION_API_KEY, '' );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Returns whether a non-empty openFDA API key is stored.
	 *
	 * @return bool
	 */
	public static function has_api_key(): bool {
		return '' !== self::get_api_key();
	}

	/**
	 * Returns the configured found-result cache lifetime in seconds.
	 *
	 * @return int
	 */
	public static function get_cache_ttl(): int {
		$value = get_option( self::OPTION_CACHE_TTL, self::DEFAULT_CACHE_TTL );
		return self::sanitize_cache_ttl( $value );
	}

	/**
	 * Returns the enabled post type slugs where the editor panel loads.
	 *
	 * @return string[]
	 */
	public static function get_enabled_post_types(): array {
		$value = get_option( self::OPTION_POST_TYPES, null );
		if ( null === $value || false === $value ) {
			return self::DEFAULT_POST_TYPES;
		}
		return self::sanitize_post_types( $value );
	}

	/**
	 * Returns registered post types that have an editor UI and REST support.
	 *
	 * @return array<string, WP_Post_Type>
	 */
	public static function get_available_post_types(): array {
		$types = get_post_types(
			array(
				'show_ui'      => true,
				'show_in_rest' => true,
			),
			'objects'
		);
		unset( $types['attachment'], $types['wp_block'], $types['wp_navigation'], $types['wp_template'], $types['wp_template_part'] );
		return $types;
	}

	/**
	 * Renders the top-level settings page.
	 *
	 * @return void
	 */
	public static function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p>
				<?php
				esc_html_e(
					'Configure how editors look up National Drug Codes against the openFDA NDC Directory API. Nothing looked up in the editor is written to published pages.',
					'validated-ndc-lookup'
				);
				?>
			</p>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
			<p class="description">
				<?php
				esc_html_e(
					'Disclaimer: Validated NDC Lookup is not affiliated with or endorsed by the U.S. Food and Drug Administration (FDA). openFDA data may lag or be incomplete and must not be relied upon for clinical decisions.',
					'validated-ndc-lookup'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Renders the openFDA section intro text.
	 *
	 * @return void
	 */
	public static function render_openfda_section_intro(): void {
		echo '<p>';
		esc_html_e(
			'Without an API key, openFDA allows 240 requests/minute and 1,000 requests/day per IP. With a free openFDA API key, daily limits increase to 120,000 requests/day.',
			'validated-ndc-lookup'
		);
		echo '</p>';
	}

	/**
	 * Renders the API key password field without ever echoing the stored key.
	 *
	 * @return void
	 */
	public static function render_api_key_field(): void {
		$has_key = self::has_api_key();
		?>
		<input
			type="password"
			id="<?php echo esc_attr( self::OPTION_API_KEY ); ?>"
			name="<?php echo esc_attr( self::OPTION_API_KEY ); ?>"
			value=""
			class="regular-text"
			autocomplete="new-password"
			placeholder="<?php echo esc_attr( $has_key ? __( 'Saved — leave blank to keep current key', 'validated-ndc-lookup' ) : __( 'Optional openFDA API key', 'validated-ndc-lookup' ) ); ?>"
		/>
		<?php if ( $has_key ) : ?>
			<p class="description">
				<strong><?php esc_html_e( 'An openFDA API key is currently stored.', 'validated-ndc-lookup' ); ?></strong>
				<?php esc_html_e( 'For security, it is stored server-side with autoload disabled and is never sent to the browser.', 'validated-ndc-lookup' ); ?>
			</p>
			<label for="validated_ndc_clear_api_key">
				<input type="checkbox" id="validated_ndc_clear_api_key" name="validated_ndc_clear_api_key" value="1" />
				<?php esc_html_e( 'Remove stored API key', 'validated-ndc-lookup' ); ?>
			</label>
		<?php else : ?>
			<p class="description">
				<?php esc_html_e( 'Optional. Stored server-side only (autoload off) and never exposed to the browser or REST API.', 'validated-ndc-lookup' ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Renders the cache lifetime number input.
	 *
	 * @return void
	 */
	public static function render_cache_ttl_field(): void {
		$ttl = self::get_cache_ttl();
		?>
		<input
			type="number"
			id="<?php echo esc_attr( self::OPTION_CACHE_TTL ); ?>"
			name="<?php echo esc_attr( self::OPTION_CACHE_TTL ); ?>"
			value="<?php echo esc_attr( (string) $ttl ); ?>"
			min="<?php echo esc_attr( (string) self::MIN_CACHE_TTL ); ?>"
			max="<?php echo esc_attr( (string) self::MAX_CACHE_TTL ); ?>"
			step="60"
			style="width: 8em;"
		/>
		<p class="description">
			<?php
			printf(
				/* translators: 1: minimum seconds, 2: default seconds, 3: maximum seconds. */
				esc_html__( 'How long to cache found NDC lookups (minimum %1$d, default %2$d = 24 hours, maximum %3$d = 7 days). Not-found responses are cached for up to 15 minutes; upstream errors are never cached.', 'validated-ndc-lookup' ),
				(int) self::MIN_CACHE_TTL,
				(int) self::DEFAULT_CACHE_TTL,
				(int) self::MAX_CACHE_TTL
			);
			?>
		</p>
		<?php
	}

	/**
	 * Renders the editor section intro text.
	 *
	 * @return void
	 */
	public static function render_editor_section_intro(): void {
		echo '<p>';
		esc_html_e( 'Choose which block-editor post types display the FDA NDC Lookup sidebar panel.', 'validated-ndc-lookup' );
		echo '</p>';
	}

	/**
	 * Renders post type checkboxes.
	 *
	 * @return void
	 */
	public static function render_post_types_field(): void {
		$available = self::get_available_post_types();
		$enabled   = self::get_enabled_post_types();
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Enabled Post Types', 'validated-ndc-lookup' ); ?></legend>
			<?php foreach ( $available as $slug => $post_type ) : ?>
				<label style="display:block; margin-bottom:4px;">
					<input
						type="checkbox"
						name="<?php echo esc_attr( self::OPTION_POST_TYPES ); ?>[]"
						value="<?php echo esc_attr( $slug ); ?>"
						<?php checked( in_array( $slug, $enabled, true ) ); ?>
					/>
					<?php echo esc_html( $post_type->labels->singular_name . ' (' . $slug . ')' ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}
}
