<?php
/**
 * Certificate codes.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath\Tests;

use LessonPath\Certificate;
use PHPUnit\Framework\TestCase;

final class CertificateTest extends TestCase {

	private const KEY = 'test-key-not-a-secret-0123456789abcdef';

	public function test_code_shape_and_determinism(): void {
		$code = Certificate::code( 7, 42, 1_765_000_000, self::KEY );
		$this->assertMatchesRegularExpression( '/^[A-HJ-NP-Z2-9]{5}(-[A-HJ-NP-Z2-9]{5}){3}$/', $code );
		$this->assertSame( $code, Certificate::code( 7, 42, 1_765_000_000, self::KEY ) );
		$this->assertNotSame( $code, Certificate::code( 8, 42, 1_765_000_000, self::KEY ) );
		$this->assertNotSame( $code, Certificate::code( 7, 42, 1_765_000_000, 'another-key-another-key-another-key' ) );
	}

	public function test_typed_codes_are_normalised(): void {
		$code = Certificate::code( 1, 2, 3, self::KEY );
		$this->assertSame( $code, Certificate::normalise( strtolower( str_replace( '-', ' ', $code ) ) ) );
		$this->assertNull( Certificate::normalise( 'too-short' ) );
		$this->assertNull( Certificate::normalise( '00000-00000-00000-00000' ) ); // 0 is not in the alphabet.
	}

	public function test_a_row_edited_to_another_learner_fails(): void {
		$row = array(
			'code'      => Certificate::code( 5, 9, 1000, self::KEY ),
			'user_id'   => 5,
			'course_id' => 9,
			'issued_at' => 1000,
		);
		$this->assertTrue( Certificate::verify_row( $row, self::KEY ) );
		$row['user_id'] = 6;
		$this->assertFalse( Certificate::verify_row( $row, self::KEY ) );
	}
}
