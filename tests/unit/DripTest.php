<?php
/**
 * Drip schedule across time zones and daylight-saving changes.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath\Tests;

use DateTimeImmutable;
use DateTimeZone;
use LessonPath\Drip;
use PHPUnit\Framework\TestCase;

final class DripTest extends TestCase {

	/**
	 * Local wall-clock time of a timestamp.
	 *
	 * @param int    $ts Unix time.
	 * @param string $tz Zone.
	 */
	private function local( int $ts, string $tz ): string {
		return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $tz ) )->format( 'Y-m-d H:i' );
	}

	public function test_unlocks_at_local_midnight_n_days_later(): void {
		$enrolled = ( new DateTimeImmutable( '2026-03-10 15:42', new DateTimeZone( 'Europe/London' ) ) )->getTimestamp();
		$this->assertSame( '2026-03-17 00:00', $this->local( Drip::unlocks_at( $enrolled, 7, 'Europe/London' ), 'Europe/London' ) );
	}

	public function test_across_the_spring_change(): void {
		// Clocks go forward on 29 March 2026 in London: that day has 23 hours.
		$enrolled = ( new DateTimeImmutable( '2026-03-28 09:00', new DateTimeZone( 'Europe/London' ) ) )->getTimestamp();
		$this->assertSame( '2026-03-30 00:00', $this->local( Drip::unlocks_at( $enrolled, 2, 'Europe/London' ), 'Europe/London' ) );
		$this->assertSame( '2026-03-30 10:00', $this->local( Drip::naive_unlocks_at( $enrolled, 2 ), 'Europe/London' ) );
	}

	public function test_across_the_autumn_change_in_new_york(): void {
		// Clocks go back on 1 November 2026 in New York: that day has 25 hours.
		$enrolled = ( new DateTimeImmutable( '2026-10-31 23:30', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp();
		$this->assertSame( '2026-11-02 00:00', $this->local( Drip::unlocks_at( $enrolled, 2, 'America/New_York' ), 'America/New_York' ) );
		$this->assertSame( '2026-11-02 22:30', $this->local( Drip::naive_unlocks_at( $enrolled, 2 ), 'America/New_York' ) );
	}

	public function test_zero_days_is_immediate(): void {
		$this->assertSame( 123, Drip::unlocks_at( 123, 0, 'UTC' ) );
	}
}
