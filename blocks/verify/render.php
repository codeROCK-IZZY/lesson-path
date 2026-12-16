<?php
/**
 * Certificate check: a plain GET form, so it works without JavaScript and the result can be
 * linked (?lp_code=XXXXX-XXXXX-XXXXX-XXXXX).
 *
 * @package LessonPath
 *
 * @var array<string,mixed> $attributes
 */

declare(strict_types=1);

use LessonPath\Certificate;
use LessonPath\Store;

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a public, read-only lookup.
$lesson_path_input = isset( $_GET['lp_code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lp_code'] ) ) : '';
$lesson_path_code  = '' === $lesson_path_input ? null : Certificate::normalise( $lesson_path_input );
$lesson_path_cert  = null === $lesson_path_code ? null : Store::certificate( $lesson_path_code );
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'lp-verify' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<form method="get">
		<label for="lp-code"><?php esc_html_e( 'Certificate code', 'lesson-path' ); ?></label>
		<input id="lp-code" name="lp_code" value="<?php echo esc_attr( $lesson_path_input ); ?>" placeholder="XXXXX-XXXXX-XXXXX-XXXXX" autocomplete="off" spellcheck="false">
		<button type="submit"><?php esc_html_e( 'Check', 'lesson-path' ); ?></button>
	</form>
	<?php if ( null !== $lesson_path_cert ) : ?>
		<?php $lesson_path_learner = get_userdata( $lesson_path_cert['user_id'] ); ?>
		<p class="lp-cert" role="status">
			<?php
			printf(
				/* translators: 1: learner name, 2: course title, 3: date */
				esc_html__( 'Genuine: %1$s completed %2$s on %3$s.', 'lesson-path' ),
				esc_html( $lesson_path_learner ? $lesson_path_learner->display_name : '' ),
				esc_html( get_the_title( $lesson_path_cert['course_id'] ) ),
				esc_html( wp_date( (string) get_option( 'date_format' ), $lesson_path_cert['issued_at'] ) )
			);
			?>
		</p>
	<?php elseif ( '' !== $lesson_path_input ) : ?>
		<p class="lp-locked" role="status"><?php esc_html_e( 'No genuine certificate has this code. Check it for typos.', 'lesson-path' ); ?></p>
	<?php endif; ?>
</div>
