<?php
/**
 * REST API (namespace lesson-path/v1).
 *
 *   POST /courses/{id}/enroll       logged-in learner enrols
 *   POST /lessons/{id}/complete     marks a lesson without a quiz complete
 *   POST /lessons/{id}/quiz         grades a quiz on the server; passing completes the lesson
 *   GET  /certificates/{code}       public: is this certificate genuine?
 *
 * Logged-in routes need the REST nonce (cookie authentication), so another site can't make a
 * learner's browser post on their behalf.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST routes.
 */
final class Rest {

	public const NS = 'lesson-path/v1';

	/**
	 * Register routes.
	 */
	public static function register(): void {
		$logged_in = static fn(): bool => is_user_logged_in();
		register_rest_route(
			self::NS,
			'/courses/(?P<id>\d+)/enroll',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'enroll' ),
				'permission_callback' => $logged_in,
			)
		);
		register_rest_route(
			self::NS,
			'/lessons/(?P<id>\d+)/complete',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'complete' ),
				'permission_callback' => $logged_in,
			)
		);
		register_rest_route(
			self::NS,
			'/lessons/(?P<id>\d+)/quiz',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'quiz' ),
				'permission_callback' => $logged_in,
			)
		);
		register_rest_route(
			self::NS,
			'/certificates/(?P<code>[A-Za-z0-9-]{20,40})',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'verify' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Enrol.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function enroll( WP_REST_Request $req ): WP_REST_Response|WP_Error {
		$course = get_post( (int) $req['id'] );
		if ( ! $course || Plugin::COURSE !== $course->post_type || 'publish' !== $course->post_status ) {
			return new WP_Error( 'lp_no_course', __( 'No such course.', 'lesson-path' ), array( 'status' => 404 ) );
		}
		$at = Store::enroll( get_current_user_id(), $course->ID );
		return new WP_REST_Response( array( 'enrolled_at' => $at ) );
	}

	/**
	 * The lesson, its course and an error if the learner can't use it yet.
	 *
	 * @param int $lesson_id Lesson.
	 * @return array{0:\WP_Post,1:int}|WP_Error
	 */
	private static function usable_lesson( int $lesson_id ): array|WP_Error {
		$lesson = get_post( $lesson_id );
		if ( ! $lesson || Plugin::LESSON !== $lesson->post_type || 'publish' !== $lesson->post_status ) {
			return new WP_Error( 'lp_no_lesson', __( 'No such lesson.', 'lesson-path' ), array( 'status' => 404 ) );
		}
		$opens = Plugin::opens_at( get_current_user_id(), $lesson->ID );
		if ( null === $opens ) {
			return new WP_Error( 'lp_not_enrolled', __( 'Enrol in the course first.', 'lesson-path' ), array( 'status' => 403 ) );
		}
		if ( time() < $opens ) {
			return new WP_Error( 'lp_locked', __( 'This lesson has not opened yet.', 'lesson-path' ), array( 'status' => 403 ) );
		}
		return array( $lesson, (int) get_post_meta( $lesson->ID, 'lp_course_id', true ) );
	}

	/**
	 * Complete a lesson and maybe issue the certificate.
	 *
	 * @param int $user   Learner.
	 * @param int $lesson Lesson.
	 * @param int $course Course.
	 * @return array{newly_completed:bool,certificate:?string}
	 */
	private static function finish( int $user, int $lesson, int $course ): array {
		$new  = Store::complete( $user, $lesson, $course );
		$ids  = array_map( static fn( \WP_Post $p ): int => $p->ID, Plugin::lessons( $course ) );
		$cert = Store::maybe_issue( $user, $course, $ids );
		return array(
			'newly_completed' => $new,
			'certificate'     => $cert ? $cert['code'] : null,
		);
	}

	/**
	 * Mark a lesson without a quiz complete.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function complete( WP_REST_Request $req ): WP_REST_Response|WP_Error {
		$found = self::usable_lesson( (int) $req['id'] );
		if ( $found instanceof WP_Error ) {
			return $found;
		}
		[ $lesson, $course ] = $found;
		if ( null !== Plugin::quiz( $lesson->ID ) ) {
			return new WP_Error( 'lp_quiz_required', __( 'Pass the quiz to complete this lesson.', 'lesson-path' ), array( 'status' => 409 ) );
		}
		return new WP_REST_Response( self::finish( get_current_user_id(), $lesson->ID, $course ) );
	}

	/**
	 * Grade a quiz.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function quiz( WP_REST_Request $req ): WP_REST_Response|WP_Error {
		$found = self::usable_lesson( (int) $req['id'] );
		if ( $found instanceof WP_Error ) {
			return $found;
		}
		[ $lesson, $course ] = $found;
		$quiz                = Plugin::quiz( $lesson->ID );
		if ( null === $quiz ) {
			return new WP_Error( 'lp_no_quiz', __( 'This lesson has no quiz.', 'lesson-path' ), array( 'status' => 404 ) );
		}
		$user = get_current_user_id();
		if ( $quiz['max_attempts'] > 0 && Store::attempts( $user, $lesson->ID ) >= $quiz['max_attempts'] ) {
			return new WP_Error( 'lp_no_attempts', __( 'No attempts left.', 'lesson-path' ), array( 'status' => 429 ) );
		}
		$answers = $req->get_param( 'answers' );
		$result  = Quiz::grade( $quiz, is_array( $answers ) ? $answers : array() );
		Store::record_attempt( $user, $lesson->ID, $result );
		$out = array( 'result' => $result );
		if ( $result['passed'] ) {
			$out += self::finish( $user, $lesson->ID, $course );
		}
		return new WP_REST_Response( $out );
	}

	/**
	 * Public certificate check.
	 *
	 * @param WP_REST_Request $req Request.
	 */
	public static function verify( WP_REST_Request $req ): WP_REST_Response|WP_Error {
		$code = Certificate::normalise( (string) $req['code'] );
		$cert = null === $code ? null : Store::certificate( $code );
		if ( null === $cert ) {
			return new WP_Error( 'lp_not_found', __( 'No genuine certificate has this code.', 'lesson-path' ), array( 'status' => 404 ) );
		}
		$user = get_userdata( $cert['user_id'] );
		return new WP_REST_Response(
			array(
				'valid'   => true,
				'learner' => $user ? $user->display_name : '',
				'course'  => get_the_title( $cert['course_id'] ),
				'issued'  => wp_date( 'Y-m-d', $cert['issued_at'] ),
			)
		);
	}
}
