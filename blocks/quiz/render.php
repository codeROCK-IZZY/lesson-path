<?php
/**
 * Quiz block. Renders only Quiz::public_view(): questions and options, never the answers.
 *
 * @package LessonPath
 *
 * @var array<string,mixed> $attributes
 * @var \WP_Block           $block
 */

declare(strict_types=1);

use LessonPath\Plugin;
use LessonPath\Quiz;
use LessonPath\Rest;

defined( 'ABSPATH' ) || exit;

$lesson_path_lesson = (int) ( $block->context['postId'] ?? get_the_ID() );
$lesson_path_quiz   = Plugin::quiz( $lesson_path_lesson );
if ( null === $lesson_path_quiz ) {
	return;
}
$lesson_path_view = Quiz::public_view( $lesson_path_quiz );
$lesson_path_cfg  = array(
	'url'   => rest_url( Rest::NS . '/lessons/' . $lesson_path_lesson . '/quiz' ),
	'nonce' => wp_create_nonce( 'wp_rest' ),
);
?>
<form <?php echo get_block_wrapper_attributes( array( 'class' => 'lp-quiz' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-lp="<?php echo esc_attr( (string) wp_json_encode( $lesson_path_cfg ) ); ?>">
	<?php foreach ( $lesson_path_view['questions'] as $lesson_path_q ) : ?>
		<fieldset data-question="<?php echo esc_attr( $lesson_path_q['id'] ); ?>">
			<legend><?php echo esc_html( $lesson_path_q['text'] ); ?></legend>
			<?php foreach ( $lesson_path_q['options'] as $lesson_path_i => $lesson_path_option ) : ?>
				<label>
					<input type="<?php echo 'multiple' === $lesson_path_q['type'] ? 'checkbox' : 'radio'; ?>" name="<?php echo esc_attr( $lesson_path_q['id'] ); ?>" value="<?php echo (int) $lesson_path_i; ?>">
					<?php echo esc_html( $lesson_path_option ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>
	<p>
		<?php
		printf(
			/* translators: %d: pass mark in percent */
			esc_html__( 'Pass mark: %d%%.', 'lesson-path' ),
			(int) $lesson_path_view['pass_percent']
		);
		?>
	</p>
	<button type="submit"><?php esc_html_e( 'Submit answers', 'lesson-path' ); ?></button>
	<p class="lp-message" role="status" aria-live="polite"></p>
</form>
