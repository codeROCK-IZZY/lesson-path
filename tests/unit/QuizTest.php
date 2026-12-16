<?php
/**
 * Quiz grading and what the browser may see.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath\Tests;

use LessonPath\Quiz;
use PHPUnit\Framework\TestCase;

final class QuizTest extends TestCase {

	/**
	 * A two-question quiz.
	 *
	 * @return array<string,mixed>
	 */
	private function quiz(): array {
		$q = Quiz::parse(
			array(
				'pass_percent' => 50,
				'questions'    => array(
					array(
						'id'      => 'q1',
						'text'    => 'Capital of France?',
						'options' => array( 'Lyon', 'Paris', 'Nice' ),
						'correct' => array( 1 ),
					),
					array(
						'id'      => 'q2',
						'text'    => 'Prime numbers?',
						'type'    => 'multiple',
						'options' => array( '2', '4', '7', '9' ),
						'correct' => array( 2, 0 ),
					),
				),
			)
		);
		$this->assertNotNull( $q );
		return $q;
	}

	public function test_public_view_contains_no_answers(): void {
		$view = Quiz::public_view( $this->quiz() );
		$json = (string) json_encode( $view );
		$this->assertStringNotContainsString( 'correct', $json );
		$this->assertSame( array( 'Lyon', 'Paris', 'Nice' ), $view['questions'][0]['options'] );
	}

	public function test_exact_match_scores_and_partial_does_not(): void {
		$q = $this->quiz();
		$this->assertSame( 2, Quiz::grade( $q, array( 'q1' => 1, 'q2' => array( 2, 0 ) ) )['score'] );
		$partial = Quiz::grade( $q, array( 'q1' => '1', 'q2' => array( 0 ) ) );
		$this->assertSame( 1, $partial['score'] );
		$this->assertSame( array( 'q2' ), $partial['wrong'] );
		$this->assertTrue( $partial['passed'] ); // 50% pass mark.
	}

	public function test_choosing_everything_does_not_pass_a_multiple_choice(): void {
		$this->assertSame( 0, Quiz::grade( $this->quiz(), array( 'q2' => array( 0, 1, 2, 3 ) ) )['score'] );
	}

	public function test_garbage_answers_score_zero_without_errors(): void {
		$r = Quiz::grade( $this->quiz(), array( 'q1' => 'Paris', 'q2' => array( 'x' => array( 1 ) ), 'q9' => 1 ) );
		$this->assertSame( 0, $r['score'] );
		$this->assertFalse( $r['passed'] );
	}

	public function test_invalid_definitions_are_rejected(): void {
		$this->assertNull( Quiz::parse( 'nope' ) );
		$this->assertNull(
			Quiz::parse(
				array(
					'questions' => array(
						array(
							'id'      => 'q',
							'text'    => 't',
							'options' => array( 'a', 'b' ),
							'correct' => array( 5 ),
						),
					),
				)
			)
		);
	}
}
