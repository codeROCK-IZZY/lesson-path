<?php
/**
 * Quizzes graded on the server. The browser receives questions and options, never which ones
 * are correct: not in the HTML, not in data attributes, not in the REST response before
 * submission.
 *
 * A quiz is stored as lesson meta:
 *   { "pass_percent": 70, "max_attempts": 3, "questions": [
 *       { "id": "q1", "text": "...", "type": "single"|"multiple", "options": ["a","b","c"], "correct": [1] } ] }
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

/**
 * Quiz parsing, public view and grading.
 */
final class Quiz {

	/**
	 * Validate and normalise a stored quiz definition.
	 *
	 * @param mixed $raw Decoded JSON.
	 * @return array{pass_percent:int,max_attempts:int,questions:list<array{id:string,text:string,type:string,options:list<string>,correct:list<int>}>}|null
	 */
	public static function parse( mixed $raw ): ?array {
		if ( ! is_array( $raw ) || ! isset( $raw['questions'] ) || ! is_array( $raw['questions'] ) ) {
			return null;
		}
		$questions = array();
		foreach ( $raw['questions'] as $q ) {
			if ( ! is_array( $q ) || ! isset( $q['id'], $q['text'], $q['options'], $q['correct'] ) || ! is_array( $q['options'] ) || ! is_array( $q['correct'] ) ) {
				return null;
			}
			$options = array_values( array_map( 'strval', $q['options'] ) );
			$correct = array_values( array_unique( array_map( 'intval', $q['correct'] ) ) );
			sort( $correct );
			foreach ( $correct as $c ) {
				if ( $c < 0 || $c >= count( $options ) ) {
					return null;
				}
			}
			if ( count( $options ) < 2 || array() === $correct ) {
				return null;
			}
			$type        = ( $q['type'] ?? 'single' ) === 'multiple' ? 'multiple' : 'single';
			$questions[] = array(
				'id'      => (string) $q['id'],
				'text'    => (string) $q['text'],
				'type'    => 'single' === $type && count( $correct ) > 1 ? 'multiple' : $type,
				'options' => $options,
				'correct' => $correct,
			);
		}
		if ( array() === $questions ) {
			return null;
		}
		return array(
			'pass_percent' => max( 0, min( 100, (int) ( $raw['pass_percent'] ?? 70 ) ) ),
			'max_attempts' => max( 0, (int) ( $raw['max_attempts'] ?? 0 ) ),
			'questions'    => $questions,
		);
	}

	/**
	 * What the browser may see.
	 *
	 * @param array{pass_percent:int,max_attempts:int,questions:list<array{id:string,text:string,type:string,options:list<string>,correct:list<int>}>} $quiz Parsed quiz.
	 * @return array{pass_percent:int,max_attempts:int,questions:list<array{id:string,text:string,type:string,options:list<string>}>}
	 */
	public static function public_view( array $quiz ): array {
		return array(
			'pass_percent' => $quiz['pass_percent'],
			'max_attempts' => $quiz['max_attempts'],
			'questions'    => array_map(
				static fn( array $q ): array => array(
					'id'      => $q['id'],
					'text'    => $q['text'],
					'type'    => $q['type'],
					'options' => $q['options'],
				),
				$quiz['questions']
			),
		);
	}

	/**
	 * Grade a submission. A question scores only if exactly the correct options are chosen.
	 * Feedback says which questions were wrong, not what the right answer was, so a failed
	 * attempt does not hand the answers to the next one.
	 *
	 * @param array{pass_percent:int,max_attempts:int,questions:list<array{id:string,text:string,type:string,options:list<string>,correct:list<int>}>} $quiz    Parsed quiz.
	 * @param array<mixed>                                                                                                                             $answers Question id => chosen option index or indexes.
	 * @return array{score:int,total:int,percent:int,passed:bool,wrong:list<string>}
	 */
	public static function grade( array $quiz, array $answers ): array {
		$score = 0;
		$wrong = array();
		foreach ( $quiz['questions'] as $q ) {
			$given = $answers[ $q['id'] ] ?? array();
			$given = is_array( $given ) ? $given : array( $given );
			$given = array_values( array_unique( array_map( 'intval', array_filter( $given, 'is_numeric' ) ) ) );
			sort( $given );
			if ( $given === $q['correct'] ) {
				++$score;
			} else {
				$wrong[] = $q['id'];
			}
		}
		$total   = count( $quiz['questions'] );
		$percent = (int) floor( 100 * $score / $total );
		return array(
			'score'   => $score,
			'total'   => $total,
			'percent' => $percent,
			'passed'  => $percent >= $quiz['pass_percent'],
			'wrong'   => $wrong,
		);
	}
}
