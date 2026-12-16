<?php
/**
 * Seed a course for the integration test. Run with `wp eval-file`; prints the ids as JSON.
 *
 * @package LessonPath
 */


use LessonPath\Store;

$lesson_path_course = wp_insert_post(
	array(
		'post_type'    => 'lp_course',
		'post_status'  => 'publish',
		'post_title'   => 'Spreadsheets for small businesses',
		'post_name'    => 'spreadsheets',
		'post_excerpt' => 'Three short lessons, from a cash-flow sheet to a stock count.',
		'post_content' => '<!-- wp:paragraph --><p>Three short lessons, about twenty minutes each.</p><!-- /wp:paragraph --><!-- wp:lesson-path/outline /-->',
	)
);

$lesson_path_quiz = static fn( array $qs ): string => (string) wp_json_encode(
	array(
		'pass_percent' => 100,
		'max_attempts' => 0,
		'questions'    => $qs,
	)
);

$lesson_path_lessons = array();
foreach ( array(
	array( 'Your first cash-flow sheet', 0, null ),
	array(
		'Formulas that add up',
		0,
		$lesson_path_quiz(
			array(
				array(
					'id'      => 'sum',
					'text'    => 'Which formula adds up B2 to B10?',
					'options' => array( '=ADD(B2:B10)', '=SUM(B2:B10)', '=B2+B10' ),
					'correct' => array( 1 ),
				),
				array(
					'id'      => 'abs',
					'text'    => 'Which references stay fixed when a formula is copied?',
					'type'    => 'multiple',
					'options' => array( '$A$1', 'A1', '$B$2', 'B$2' ),
					'correct' => array( 0, 2 ),
				),
			)
		),
	),
	array(
		'Counting stock',
		0,
		$lesson_path_quiz(
			array(
				array(
					'id'      => 'countif',
					'text'    => 'Which function counts cells that match a condition?',
					'options' => array( 'COUNT', 'COUNTIF', 'MATCH' ),
					'correct' => array( 1 ),
				),
			)
		),
	),
) as $lesson_path_i => [ $lesson_path_title, $lesson_path_drip, $lesson_path_q ] ) {
	$lesson_path_id = wp_insert_post(
		array(
			'post_type'    => 'lp_lesson',
			'post_status'  => 'publish',
			'post_title'   => $lesson_path_title,
			'menu_order'   => $lesson_path_i,
			'post_content' => '<!-- wp:paragraph --><p>Lesson text.</p><!-- /wp:paragraph -->' . ( $lesson_path_q ? '<!-- wp:lesson-path/quiz /-->' : '' ),
		)
	);
	update_post_meta( $lesson_path_id, 'lp_course_id', $lesson_path_course );
	update_post_meta( $lesson_path_id, 'lp_drip_days', $lesson_path_drip );
	if ( $lesson_path_q ) {
		update_post_meta( $lesson_path_id, 'lp_quiz', wp_slash( $lesson_path_q ) );
	}
	$lesson_path_lessons[] = $lesson_path_id;
}

// A lesson that opens a week after enrolment, in another course, to test the lock.
$lesson_path_later_course = wp_insert_post(
	array(
		'post_type'   => 'lp_course',
		'post_status' => 'publish',
		'post_title'  => 'Bookkeeping basics',
	)
);
$lesson_path_later        = wp_insert_post(
	array(
		'post_type'   => 'lp_lesson',
		'post_status' => 'publish',
		'post_title'  => 'Week two: reconciliation',
	)
);
update_post_meta( $lesson_path_later, 'lp_course_id', $lesson_path_later_course );
update_post_meta( $lesson_path_later, 'lp_drip_days', 7 );

$lesson_path_verify = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Check a certificate',
		'post_name'    => 'verify',
		'post_content' => '<!-- wp:lesson-path/verify /-->',
	)
);

$lesson_path_ada = wp_insert_user(
	array(
		'user_login'   => 'ada',
		'user_pass'    => 'ada-test-password',
		'display_name' => 'Ada Okafor',
		'role'         => 'subscriber',
	)
);
$lesson_path_bob = wp_insert_user(
	array(
		'user_login'   => 'bob',
		'user_pass'    => 'bob-test-password',
		'display_name' => 'Bob Mensah',
		'role'         => 'subscriber',
	)
);
Store::enroll( (int) $lesson_path_ada, (int) $lesson_path_later_course );

echo wp_json_encode(
	array(
		'course'  => $lesson_path_course,
		'lessons' => $lesson_path_lessons,
		'later'   => $lesson_path_later,
		'verify'  => $lesson_path_verify,
		'ada'     => $lesson_path_ada,
		'bob'     => $lesson_path_bob,
	)
);
