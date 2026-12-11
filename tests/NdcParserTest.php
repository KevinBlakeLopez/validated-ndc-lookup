<?php
/**
 * Tests for Validated_NDC_Parser.
 *
 * @package Validated_NDC_Lookup
 */

declare( strict_types=1 );

/**
 * Verifies NDC parsing, normalization, ambiguity rejection, and ASCII-only enforcement.
 */
class Validated_NDC_Parser_Test extends WP_UnitTestCase {

	/**
	 * Accepts FDA 10-digit hyphenated spellings (4-4-2, 5-3-2, 5-4-1).
	 */
	public function test_parses_fda_10_digit_hyphenated_formats(): void {
		$fmt_442 = Validated_NDC_Parser::parse( '0069-3150-83' );
		$this->assertIsArray( $fmt_442 );
		$this->assertSame( 'package', $fmt_442['kind'] );
		$this->assertSame( '00069-3150-83', $fmt_442['normalized'] );
		$this->assertSame( array( '0069-3150-83' ), $fmt_442['candidates'] );
		$this->assertSame( 'validated_ndc_pkg_00069315083', $fmt_442['cache_key'] );

		$fmt_532 = Validated_NDC_Parser::parse( '70069-161-10' );
		$this->assertIsArray( $fmt_532 );
		$this->assertSame( '70069-0161-10', $fmt_532['normalized'] );
		$this->assertSame( array( '70069-161-10' ), $fmt_532['candidates'] );

		$fmt_541 = Validated_NDC_Parser::parse( '50090-1234-5' );
		$this->assertIsArray( $fmt_541 );
		$this->assertSame( '50090-1234-05', $fmt_541['normalized'] );
		$this->assertSame( array( '50090-1234-5' ), $fmt_541['candidates'] );
	}

	/**
	 * Accepts 11-digit HIPAA 5-4-2 NDCs with or without hyphens and derives 10-digit candidates.
	 */
	public function test_parses_11_digit_ndcs_with_and_without_hyphens(): void {
		$hyphenated = Validated_NDC_Parser::parse( '70069-0161-10' );
		$bare       = Validated_NDC_Parser::parse( '70069016110' );

		$this->assertIsArray( $hyphenated );
		$this->assertIsArray( $bare );
		$this->assertSame( '70069-0161-10', $hyphenated['normalized'] );
		$this->assertSame( $hyphenated['normalized'], $bare['normalized'] );
		$this->assertSame( $hyphenated['cache_key'], $bare['cache_key'] );
		$this->assertSame( array( '70069-161-10' ), $bare['candidates'] );

		// When multiple segments start with 0, all valid 10-digit FDA candidates are generated.
		$multi = Validated_NDC_Parser::parse( '00116-0161-05' );
		$this->assertIsArray( $multi );
		$this->assertSame(
			array( '0116-0161-05', '00116-161-05', '00116-0161-5' ),
			$multi['candidates']
		);
	}

	/**
	 * Rejects 11-digit strings where no segment has a leading zero.
	 */
	public function test_rejects_impossible_11_digit_ndc_without_leading_zero(): void {
		$result = Validated_NDC_Parser::parse( '12345-6789-12' );
		$this->assertWPError( $result );
		$this->assertSame( 'validated_ndc_invalid', $result->get_error_code() );
	}

	/**
	 * Accepts hyphenated product NDCs (4-4, 5-3, 5-4).
	 */
	public function test_parses_product_ndcs(): void {
		$p44 = Validated_NDC_Parser::parse( '0069-3150' );
		$this->assertIsArray( $p44 );
		$this->assertSame( 'product', $p44['kind'] );
		$this->assertSame( '00069-3150', $p44['normalized'] );
		$this->assertSame( array( '0069-3150' ), $p44['candidates'] );

		$p53 = Validated_NDC_Parser::parse( '70069-161' );
		$this->assertIsArray( $p53 );
		$this->assertSame( '70069-0161', $p53['normalized'] );
		$this->assertSame( array( '70069-161' ), $p53['candidates'] );

		$p54 = Validated_NDC_Parser::parse( '70069-0161' );
		$this->assertIsArray( $p54 );
		$this->assertSame( '70069-0161', $p54['normalized'] );
		$this->assertSame( array( '70069-0161', '70069-161' ), $p54['candidates'] );
	}

	/**
	 * Rejects unhyphenated 10-digit NDCs as ambiguous with explicit guidance.
	 */
	public function test_rejects_unhyphenated_10_digit_as_ambiguous(): void {
		$result = Validated_NDC_Parser::parse( '0069315083' );
		$this->assertWPError( $result );
		$this->assertSame( 'validated_ndc_ambiguous', $result->get_error_code() );
		$this->assertStringContainsString( '0069-3150-83', $result->get_error_message() );
		$this->assertStringContainsString( '00693-150-83', $result->get_error_message() );
		$this->assertStringContainsString( '00693-1508-3', $result->get_error_message() );
	}

	/**
	 * Rejects non-ASCII Unicode digits, letters, and malformed strings.
	 */
	public function test_rejects_non_ascii_digits_and_invalid_strings(): void {
		$bad_inputs = array(
			'',
			'   ',
			'００６９-３１５０-８３', // Full-width Unicode digits.
			'٠١١٦-١٠٦١-١٦',       // Arabic-Indic Unicode digits.
			'0069-3150-AB',
			'0069-3150" OR *',
			'123-456-78',
			'00693150',           // Unhyphenated 8-digit product NDC.
			'000693150',          // Unhyphenated 9-digit product NDC.
		);

		foreach ( $bad_inputs as $input ) {
			$result = Validated_NDC_Parser::parse( $input );
			$this->assertWPError( $result, "Expected WP_Error for input: {$input}" );
		}
	}

	/**
	 * Inputs spelling the NDC 0069-3150-83 or 0116-1061-16 in non-ASCII digit scripts.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function non_ascii_digit_provider(): array {
		// Devanagari and Thai digits are built from the ASCII digit position (0-9) of each script.
		$devanagari = array( '०', '१', '२', '३', '४', '५', '६', '७', '८', '९' );
		$thai       = array( '๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙' );
		$ascii      = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

		return array(
			'full-width'   => array( '００６９-３１５０-８３' ),
			'Arabic-Indic' => array( '٠١١٦-١٠٦١-١٦' ),
			'Devanagari'   => array( str_replace( $ascii, $devanagari, '0069-3150-83' ) ),
			'Thai'         => array( str_replace( $ascii, $thai, '0069-3150-83' ) ),
		);
	}

	/**
	 * Non-ASCII digits are rejected with validated_ndc_invalid and the exact ASCII-only message.
	 *
	 * Characterization test (written 11 Dec 2026 against existing code, so not red-first). Spec row A1.
	 *
	 * @dataProvider non_ascii_digit_provider
	 *
	 * @param string $input NDC written with non-ASCII digits.
	 */
	public function test_non_ascii_digits_return_exact_ascii_only_error( string $input ): void {
		$result = Validated_NDC_Parser::parse( $input );

		$this->assertWPError( $result );
		$this->assertSame( 'validated_ndc_invalid', $result->get_error_code() );
		$this->assertSame( 'NDC must contain only ASCII digits (0-9) and hyphens.', $result->get_error_message() );
	}
}
