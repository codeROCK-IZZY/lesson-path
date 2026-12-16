<?php
/**
 * Certificate codes that can be checked by anyone and forged by no one.
 *
 * A code is 20 base-32 characters (100 bits) taken from an HMAC-SHA256 of the learner, the
 * course and the issue time, keyed with a site secret. The public verify page looks the code
 * up and recomputes the HMAC. That means a guessed code finds nothing (2^100 possibilities, no
 * sequence to walk), and a database row edited to point a real code at another learner fails
 * the check.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

/**
 * Certificate codes and their checks.
 */
final class Certificate {

	private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // No 0/O or 1/I.

	/**
	 * The code for one learner, course and issue time.
	 *
	 * @param int    $user_id   Learner.
	 * @param int    $course_id Course.
	 * @param int    $issued_at Unix time.
	 * @param string $key       Site secret.
	 */
	public static function code( int $user_id, int $course_id, int $issued_at, string $key ): string {
		$mac  = hash_hmac( 'sha256', "lesson-path:v1:$user_id:$course_id:$issued_at", $key, true );
		$bits = '';
		foreach ( str_split( substr( $mac, 0, 13 ) ) as $byte ) {
			$bits .= str_pad( decbin( ord( $byte ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		for ( $i = 0; $i < 20; $i++ ) {
			$out .= self::ALPHABET[ (int) bindec( substr( $bits, $i * 5, 5 ) ) ]; // 5 bits: always 0-31.
		}
		return implode( '-', str_split( $out, 5 ) );
	}

	/**
	 * Normalise what a person typed: case, spaces, missing dashes.
	 *
	 * @param string $input Typed code.
	 */
	public static function normalise( string $input ): ?string {
		$clean = strtoupper( (string) preg_replace( '/[^A-Za-z0-9]/', '', $input ) );
		if ( 20 !== strlen( $clean ) || strspn( $clean, self::ALPHABET ) !== 20 ) {
			return null;
		}
		return implode( '-', str_split( $clean, 5 ) );
	}

	/**
	 * True if a stored row is genuine: its code matches its contents under the site key.
	 *
	 * @param array{code:string,user_id:int,course_id:int,issued_at:int} $row Stored certificate.
	 * @param string                                                     $key Site secret.
	 */
	public static function verify_row( array $row, string $key ): bool {
		return hash_equals( self::code( $row['user_id'], $row['course_id'], $row['issued_at'], $key ), $row['code'] );
	}
}
