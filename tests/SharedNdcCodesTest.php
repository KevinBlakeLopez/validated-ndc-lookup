<?php
/**
 * Tests Validated_NDC_Parser against the NDC list our tools share.
 *
 * The fixture ndc-codes.json is a copy. The original is Validated-Wagtail's
 * packages/wagtail-core/fixtures/ndc/ndc-codes.json. Change it there, copy it
 * whole, then raise VERSION.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * The parser reads each code on the shared list as the list says.
 */
class Shared_NDC_Codes_Test extends WP_UnitTestCase {

	private const VERSION = 1;

	/**
	 * Reads the shared list.
	 *
	 * @return array<string, mixed>
	 */
	private static function shared_list(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test fixture.
		return json_decode( file_get_contents( __DIR__ . '/fixtures/ndc-codes.json' ), true, 16, JSON_THROW_ON_ERROR );
	}

	/**
	 * Each case on the list, by its id.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function cases(): array {
		return array_map( static fn( $entry ) => array( $entry ), array_column( self::shared_list()['cases'], null, 'id' ) );
	}

	/**
	 * A stale or half-updated copy fails here.
	 */
	public function test_the_copy_is_the_version_these_tests_were_written_for(): void {
		$this->assertSame( self::VERSION, self::shared_list()['version'] );
	}

	/**
	 * The lookup needs one answer, so it refuses 10 digits with no hyphens, and
	 * a billing code that no printed code can have.
	 *
	 * @dataProvider cases
	 *
	 * @param array<string, mixed> $entry One case from the list.
	 */
	public function test_reads_each_code_as_the_list_says( array $entry ): void {
		$result = Validated_NDC_Parser::parse( $entry['input'] );

		if ( 'printed_digits' === $entry['kind'] ) {
			$this->assertWPError( $result );
			$this->assertSame( 'validated_ndc_ambiguous', $result->get_error_code() );
		} elseif ( 'product' === $entry['kind'] ) {
			$this->assertIsArray( $result );
			$this->assertSame( 'product', $result['kind'] );
			$this->assertSame( $entry['product'], $result['normalized'] );
		} elseif ( array() === $entry['printed'] ) {
			$this->assertWPError( $result );
			$this->assertSame( 'validated_ndc_invalid', $result->get_error_code() );
		} else {
			$this->assertIsArray( $result );
			$this->assertSame( 'package', $result['kind'] );
			$this->assertSame( $entry['billing'], $result['normalized'] );
			$this->assertEqualsCanonicalizing( $entry['printed'], $result['candidates'] );
		}
	}
}
