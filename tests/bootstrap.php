<?php
/**
 * PHPUnit bootstrap for Validated NDC Lookup.
 *
 * Loads WordPress's test suite from wp-env (/wordpress-phpunit), WP_TESTS_DIR,
 * or WP_PHPUNIT__DIR, with our plugin activated on muplugins_loaded.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

$validated_ndc_root = dirname( __DIR__ );

if ( file_exists( $validated_ndc_root . '/vendor/autoload.php' ) ) {
	require_once $validated_ndc_root . '/vendor/autoload.php';
}

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) && is_dir( $validated_ndc_root . '/vendor/yoast/phpunit-polyfills' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress test suite constant.
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $validated_ndc_root . '/vendor/yoast/phpunit-polyfills' );
}

$validated_ndc_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $validated_ndc_tests_dir ) {
	$validated_ndc_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
}
if ( ! $validated_ndc_tests_dir && is_dir( '/wordpress-phpunit' ) ) {
	$validated_ndc_tests_dir = '/wordpress-phpunit';
}
if ( ! $validated_ndc_tests_dir ) {
	$validated_ndc_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $validated_ndc_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI stderr before WordPress loads.
	fwrite(
		STDERR,
		sprintf(
			"Could not find WordPress test suite in %s.\nRun tests via `npm test` (wp-env) or set WP_TESTS_DIR / WP_PHPUNIT__DIR.\n",
			$validated_ndc_tests_dir
		)
	);
	exit( 1 );
}

require_once $validated_ndc_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $validated_ndc_root ): void {
		require_once $validated_ndc_root . '/validated-ndc-lookup.php';
	}
);

require_once $validated_ndc_tests_dir . '/includes/bootstrap.php';
