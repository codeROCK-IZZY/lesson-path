<?php
/**
 * Enrolments, progress, quiz attempts and certificates, in four small tables.
 *
 * Every "exactly once" rule is a key in the database, not a check in PHP:
 * a lesson is completed once per learner (primary key), a learner holds one certificate per
 * course (unique key), and the certificate is issued with INSERT IGNORE then read back. Two
 * tabs finishing the last lesson at the same moment both get the same certificate, and no
 * second one exists. A "check, then insert" in PHP lets both requests pass the check.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

/**
 * Database access for enrolments, progress, attempts and certificates.
 */
final class Store {

	public const DB_VERSION = '1';

	/**
	 * Table names.
	 *
	 * @return array{enrol:string,progress:string,attempts:string,certs:string}
	 */
	public static function t(): array {
		global $wpdb;
		return array(
			'enrol'    => $wpdb->prefix . 'lp_enrollments',
			'progress' => $wpdb->prefix . 'lp_progress',
			'attempts' => $wpdb->prefix . 'lp_attempts',
			'certs'    => $wpdb->prefix . 'lp_certificates',
		);
	}

	/**
	 * Create the tables if missing.
	 */
	public static function install(): void {
		global $wpdb;
		$t       = self::t();
		$charset = $wpdb->get_charset_collate();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t['enrol']} ( user_id BIGINT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, enrolled_at BIGINT NOT NULL, PRIMARY KEY (user_id, course_id) ) $charset" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t['progress']} ( user_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, completed_at BIGINT NOT NULL, PRIMARY KEY (user_id, lesson_id), KEY course_user (course_id, user_id) ) $charset" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t['attempts']} ( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL, lesson_id BIGINT UNSIGNED NOT NULL, score INT NOT NULL, total INT NOT NULL, passed TINYINT(1) NOT NULL, created_at BIGINT NOT NULL, PRIMARY KEY (id), KEY user_lesson (user_id, lesson_id) ) $charset" );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$t['certs']} ( code CHAR(23) NOT NULL, user_id BIGINT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, issued_at BIGINT NOT NULL, PRIMARY KEY (code), UNIQUE KEY user_course (user_id, course_id) ) $charset" );
		// phpcs:enable
		update_option( 'lp_db_version', self::DB_VERSION );
	}

	/**
	 * Enrol a learner (idempotent). Returns the enrolment time.
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course.
	 */
	public static function enroll( int $user_id, int $course_id ): int {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (user_id, course_id, enrolled_at) VALUES (%d, %d, %d)', $t['enrol'], $user_id, $course_id, time() ) );
		return (int) self::enrolled_at( $user_id, $course_id );
	}

	/**
	 * Enrolment time, or null if not enrolled.
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course.
	 */
	public static function enrolled_at( int $user_id, int $course_id ): ?int {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$v = $wpdb->get_var( $wpdb->prepare( 'SELECT enrolled_at FROM %i WHERE user_id = %d AND course_id = %d', $t['enrol'], $user_id, $course_id ) );
		return null === $v ? null : (int) $v;
	}

	/**
	 * Mark a lesson complete. Returns true only the first time.
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson.
	 * @param int $course_id Course the lesson belongs to.
	 */
	public static function complete( int $user_id, int $lesson_id, int $course_id ): bool {
		global $wpdb;
		$t = self::t();
		$n = self::serialized(
			"lp_done_{$user_id}_{$lesson_id}",
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			static fn() => $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (user_id, lesson_id, course_id, completed_at) VALUES (%d, %d, %d, %d)', $t['progress'], $user_id, $lesson_id, $course_id, time() ) )
		);
		return 1 === $n;
	}

	/**
	 * Run an INSERT IGNORE while holding a MySQL named lock for its key.
	 *
	 * The unique key alone already guarantees one row. But when many requests insert the same
	 * key at once, InnoDB's duplicate-key handling takes shared locks that can deadlock, and
	 * the losers get an error instead of "already there". The integration test hit exactly
	 * that with 40 simultaneous requests. Taking a short named lock first makes those inserts
	 * wait their turn. If the lock can't be had within 5 seconds, the insert runs anyway and
	 * the unique key still holds.
	 *
	 * @param string   $name   Lock name (at most 64 characters).
	 * @param callable $insert The insert.
	 * @return mixed What $insert returned.
	 */
	private static function serialized( string $name, callable $insert ): mixed {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$got = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
		try {
			return $insert();
		} finally {
			if ( 1 === $got ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			}
		}
	}

	/**
	 * Lessons the learner has completed in a course.
	 *
	 * @param int $user_id   Learner.
	 * @param int $course_id Course.
	 * @return list<int>
	 */
	public static function completed( int $user_id, int $course_id ): array {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT lesson_id FROM %i WHERE user_id = %d AND course_id = %d', $t['progress'], $user_id, $course_id ) );
		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Issue the course certificate if every lesson is complete. Safe to call concurrently:
	 * whoever loses the race reads back the winner's certificate.
	 *
	 * @param int   $user_id    Learner.
	 * @param int   $course_id  Course.
	 * @param int[] $lesson_ids All lessons of the course.
	 * @return array{code:string,user_id:int,course_id:int,issued_at:int}|null
	 */
	public static function maybe_issue( int $user_id, int $course_id, array $lesson_ids ): ?array {
		if ( array() === $lesson_ids || array_diff( $lesson_ids, self::completed( $user_id, $course_id ) ) ) {
			return null;
		}
		global $wpdb;
		$t   = self::t();
		$now = time();
		$key = Plugin::secret();
		self::serialized(
			"lp_cert_{$user_id}_{$course_id}",
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			static fn() => $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (code, user_id, course_id, issued_at) VALUES (%s, %d, %d, %d)', $t['certs'], Certificate::code( $user_id, $course_id, $now, $key ), $user_id, $course_id, $now ) )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT code, user_id, course_id, issued_at FROM %i WHERE user_id = %d AND course_id = %d', $t['certs'], $user_id, $course_id ), ARRAY_A );
		return is_array( $row ) ? self::cert_row( $row ) : null;
	}

	/**
	 * A genuine certificate by code, or null (unknown code, or a row that fails its HMAC).
	 *
	 * @param string $code Normalised code.
	 * @return array{code:string,user_id:int,course_id:int,issued_at:int}|null
	 */
	public static function certificate( string $code ): ?array {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT code, user_id, course_id, issued_at FROM %i WHERE code = %s', $t['certs'], $code ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$cert = self::cert_row( $row );
		return Certificate::verify_row( $cert, Plugin::secret() ) ? $cert : null;
	}

	/**
	 * Attempts so far.
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson.
	 */
	public static function attempts( int $user_id, int $lesson_id ): int {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND lesson_id = %d', $t['attempts'], $user_id, $lesson_id ) );
	}

	/**
	 * Record a graded attempt.
	 *
	 * @param int                                                                   $user_id   Learner.
	 * @param int                                                                   $lesson_id Lesson.
	 * @param array{score:int,total:int,percent:int,passed:bool,wrong:list<string>} $result    Grade.
	 */
	public static function record_attempt( int $user_id, int $lesson_id, array $result ): void {
		global $wpdb;
		$wpdb->insert(
			self::t()['attempts'],
			array(
				'user_id'    => $user_id,
				'lesson_id'  => $lesson_id,
				'score'      => $result['score'],
				'total'      => $result['total'],
				'passed'     => $result['passed'] ? 1 : 0,
				'created_at' => time(),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%d' )
		);
	}

	/**
	 * Typed certificate row.
	 *
	 * @param array<string,mixed> $row Raw row.
	 * @return array{code:string,user_id:int,course_id:int,issued_at:int}
	 */
	private static function cert_row( array $row ): array {
		return array(
			'code'      => (string) $row['code'],
			'user_id'   => (int) $row['user_id'],
			'course_id' => (int) $row['course_id'],
			'issued_at' => (int) $row['issued_at'],
		);
	}
}
