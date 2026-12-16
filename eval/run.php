<?php
/**
 * Drip schedule evaluation (no WordPress needed): 10,000 random enrolments over a year in four
 * time zones, drip delays of 1 to 14 days. "Correct" is local midnight, N calendar days after
 * the enrolment date. Compares Drip::unlocks_at() with enrolled_at + N * 86400.
 *
 * Usage: php eval/run.php [--gate]   (writes eval/reports/drip.json)
 *
 * @package LessonPath
 */

declare(strict_types=1);

require dirname( __DIR__ ) . '/src/Drip.php';

use LessonPath\Drip;

mt_srand( 20261215 );
$zones   = array( 'Europe/London', 'America/New_York', 'Australia/Sydney', 'Asia/Kolkata' );
$results = array();
foreach ( array( 'calendar (Lesson Path)', 'enrolled_at + N x 86400' ) as $method ) {
	$results[ $method ] = array(
		'cases'           => 0,
		'exact'           => 0,
		'wrong_day'       => 0,
		'off_by_dst_hour' => 0,
		'max_error_h'     => 0.0,
	);
}
$start = ( new DateTimeImmutable( '2026-01-01', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
for ( $i = 0; $i < 10000; $i++ ) {
	$tz       = $zones[ $i % count( $zones ) ];
	$enrolled = $start + mt_rand( 0, 365 * 86400 );
	$days     = mt_rand( 1, 14 );
	$zone     = new DateTimeZone( $tz );
	$local    = ( new DateTimeImmutable( '@' . $enrolled ) )->setTimezone( $zone );
	$expected = $local->setTime( 0, 0 )->modify( "+$days days" );
	foreach ( array(
		'calendar (Lesson Path)'  => Drip::unlocks_at( $enrolled, $days, $tz ),
		'enrolled_at + N x 86400' => Drip::naive_unlocks_at( $enrolled, $days ),
	) as $method => $got ) {
		$r = &$results[ $method ];
		++$r['cases'];
		$got_local = ( new DateTimeImmutable( '@' . $got ) )->setTimezone( $zone );
		$err_h     = ( $got - $expected->getTimestamp() ) / 3600;
		if ( 0 === $got - $expected->getTimestamp() ) {
			++$r['exact'];
		}
		if ( $got_local->format( 'Y-m-d' ) !== $expected->format( 'Y-m-d' ) ) {
			++$r['wrong_day'];
		}
		// Same time of day as enrolment would be expected of the naive method; anything else is DST.
		if ( $got_local->format( 'H:i' ) !== $local->format( 'H:i' ) && 'enrolled_at + N x 86400' === $method ) {
			++$r['off_by_dst_hour'];
		}
		$r['max_error_h'] = max( $r['max_error_h'], abs( $err_h ) );
		unset( $r );
	}
}
@mkdir( dirname( __DIR__ ) . '/eval/reports', 0777, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
file_put_contents( dirname( __DIR__ ) . '/eval/reports/drip.json', json_encode( $results, JSON_PRETTY_PRINT ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
foreach ( $results as $method => $r ) {
	printf( "%-26s exact %5d/%d  wrong day %5d  shifted by a DST hour %4d  max error %.1f h\n", $method, $r['exact'], $r['cases'], $r['wrong_day'], $r['off_by_dst_hour'], $r['max_error_h'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
if ( in_array( '--gate', $argv, true ) && $results['calendar (Lesson Path)']['exact'] !== $results['calendar (Lesson Path)']['cases'] ) {
	fwrite( STDERR, "GATE FAILED: calendar drip is not exact\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}
