<?php
/**
 * Evaluation only (loaded as a must-use plugin in the test container, never shipped): the
 * same features built the way many LMS plugins build them, to measure against.
 *
 * - Quiz data sent to the browser with the answers, for grading in JavaScript.
 * - Certificates numbered 1, 2, 3, ... and shown to anyone at /naive/v1/certificates/{id}.
 * - "Has this learner got a certificate? If not, insert one": a check, then an insert.
 *
 * @package LessonPath
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'naive/v1',
			'/lessons/(?P<id>\d+)/quiz',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static fn( WP_REST_Request $r ) => json_decode( (string) get_post_meta( (int) $r['id'], 'lp_quiz', true ), true ),
			)
		);
		register_rest_route(
			'naive/v1',
			'/courses/(?P<id>\d+)/certificate',
			array(
				'methods'             => 'POST',
				'permission_callback' => 'is_user_logged_in',
				'callback'            => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$table = $wpdb->prefix . 'naive_certs';
					$user  = get_current_user_id();
					$have  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d AND course_id = %d', $table, $user, (int) $r['id'] ) );
					if ( 0 === $have ) {
						usleep( 20000 ); // The work real plugins do here: render a PDF, send an email.
						$wpdb->insert( $table, array( 'user_id' => $user, 'course_id' => (int) $r['id'] ), array( '%d', '%d' ) );
					}
					return array( 'ok' => true );
				},
			)
		);
		register_rest_route(
			'naive/v1',
			'/certificates/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, course_id FROM %i WHERE id = %d', $wpdb->prefix . 'naive_certs', (int) $r['id'] ) );
					if ( ! $row ) {
						return new WP_Error( 'none', 'none', array( 'status' => 404 ) );
					}
					$u = get_userdata( (int) $row->user_id );
					return array(
						'learner' => $u ? $u->display_name : '',
						'course'  => get_the_title( (int) $row->course_id ),
					);
				},
			)
		);
	}
);

add_action(
	'init',
	static function (): void {
		global $wpdb;
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}naive_certs ( id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, user_id BIGINT UNSIGNED NOT NULL, course_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (id) )" );
	}
);
