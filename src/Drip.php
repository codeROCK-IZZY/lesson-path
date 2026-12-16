<?php
/**
 * When a dripped lesson unlocks: at local midnight, N calendar days after enrolment, in the
 * site's timezone.
 *
 * The usual implementation is `enrolled_at + N * 86400`. It is wrong twice. It unlocks at the
 * time of day the learner happened to enrol, not at midnight. And across a daylight-saving
 * change a day is 23 or 25 hours, so it unlocks an hour early or late. Calendar arithmetic
 * in the right timezone fixes both.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Drip schedule calculations.
 */
final class Drip {

	/**
	 * Unix time the lesson unlocks.
	 *
	 * @param int    $enrolled_at Unix time of enrolment.
	 * @param int    $days        Days after enrolment (0 = immediately).
	 * @param string $timezone    IANA timezone of the site.
	 */
	public static function unlocks_at( int $enrolled_at, int $days, string $timezone ): int {
		if ( $days <= 0 ) {
			return $enrolled_at;
		}
		$tz    = new DateTimeZone( $timezone );
		$local = ( new DateTimeImmutable( '@' . $enrolled_at ) )->setTimezone( $tz );
		return $local->setTime( 0, 0 )->modify( "+$days days" )->getTimestamp();
	}

	/**
	 * The naive version, kept for the evaluation.
	 *
	 * @param int $enrolled_at Unix time of enrolment.
	 * @param int $days        Days after enrolment.
	 */
	public static function naive_unlocks_at( int $enrolled_at, int $days ): int {
		return $enrolled_at + $days * 86400;
	}
}
