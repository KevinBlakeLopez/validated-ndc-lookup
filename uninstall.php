<?php
/**
 * Uninstall handler for Validated NDC Lookup.
 *
 * Deletes all plugin options and cached openFDA transients (through
 * delete_transient() so both the database rows and any object cache entries
 * are evicted cleanly) when the plugin is uninstalled through WordPress.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$validated_ndc_options = array(
	'validated_ndc_api_key',
	'validated_ndc_cache_ttl',
	'validated_ndc_post_types',
);

foreach ( $validated_ndc_options as $validated_ndc_option ) {
	delete_option( $validated_ndc_option );
}

global $wpdb;

$validated_ndc_prefix         = '_transient_';
$validated_ndc_transient_like = $wpdb->esc_like( '_transient_validated_ndc_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Discovering plugin transient keys on uninstall.
$validated_ndc_option_names = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
		$validated_ndc_transient_like
	)
);

if ( is_array( $validated_ndc_option_names ) ) {
	foreach ( $validated_ndc_option_names as $validated_ndc_option_name ) {
		if ( is_string( $validated_ndc_option_name ) && str_starts_with( $validated_ndc_option_name, $validated_ndc_prefix ) ) {
			delete_transient( substr( $validated_ndc_option_name, strlen( $validated_ndc_prefix ) ) );
		}
	}
}
