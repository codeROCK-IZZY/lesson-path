<?php
/**
 * Course outline: progress, each lesson's state (done, open, opens on a date) and an enrol
 * button for logged-in learners who aren't enrolled.
 *
 * @package LessonPath
 *
 * @var array<string,mixed> $attributes
 * @var \WP_Block           $block
 */

declare(strict_types=1);

use LessonPath\Plugin;
use LessonPath\Rest;
use LessonPath\Store;

defined( 'ABSPATH' ) || exit;

$lesson_path_course = (int) ( $block->context['postId'] ?? get_the_ID() );
if ( get_post_type( $lesson_path_course ) === Plugin::LESSON ) {
	$lesson_path_course = (int) get_post_meta( $lesson_path_course, 'lp_course_id', true );
}
$lesson_path_lessons = Plugin::lessons( $lesson_path_course );
$lesson_path_user    = get_current_user_id();
$lesson_path_enrol   = $lesson_path_user ? Store::enrolled_at( $lesson_path_user, $lesson_path_course ) : null;
$lesson_path_done    = null !== $lesson_path_enrol ? Store::completed( $lesson_path_user, $lesson_path_course ) : array();
$lesson_path_count   = count( $lesson_path_lessons );
$lesson_path_pct     = $lesson_path_count ? (int) round( 100 * count( array_intersect( $lesson_path_done, array_map( static fn( $p ) => $p->ID, $lesson_path_lessons ) ) ) / $lesson_path_count ) : 0;
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'lp-outline' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( null !== $lesson_path_enrol ) : ?>
		<p>
			<?php
			printf(
				/* translators: %d: percent of lessons completed */
				esc_html__( '%d%% complete', 'lesson-path' ),
				(int) $lesson_path_pct
			);
			?>
		</p>
		<div class="lp-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $lesson_path_pct; ?>" aria-label="<?php esc_attr_e( 'Course progress', 'lesson-path' ); ?>"><span style="width:<?php echo (int) $lesson_path_pct; ?>%"></span></div>
	<?php elseif ( $lesson_path_user ) : ?>
		<button type="button" class="lp-enrol" data-url="<?php echo esc_url( rest_url( Rest::NS . '/courses/' . $lesson_path_course . '/enroll' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"><?php esc_html_e( 'Enrol in this course', 'lesson-path' ); ?></button>
	<?php else : ?>
		<p><a href="<?php echo esc_url( wp_login_url( (string) get_permalink( $lesson_path_course ) ) ); ?>"><?php esc_html_e( 'Log in to enrol', 'lesson-path' ); ?></a></p>
	<?php endif; ?>
	<ol>
		<?php foreach ( $lesson_path_lessons as $lesson_path_lesson ) : ?>
			<?php
			$lesson_path_opens = null !== $lesson_path_enrol ? Plugin::opens_at( $lesson_path_user, $lesson_path_lesson->ID ) : null;
			if ( in_array( $lesson_path_lesson->ID, $lesson_path_done, true ) ) {
				$lesson_path_state = __( 'Done', 'lesson-path' );
			} elseif ( null !== $lesson_path_opens && time() < $lesson_path_opens ) {
				/* translators: %s: date */
				$lesson_path_state = sprintf( __( 'Opens %s', 'lesson-path' ), wp_date( (string) get_option( 'date_format' ), $lesson_path_opens ) );
			} else {
				$lesson_path_state = '';
			}
			?>
			<li>
				<a href="<?php echo esc_url( (string) get_permalink( $lesson_path_lesson ) ); ?>"><?php echo esc_html( get_the_title( $lesson_path_lesson ) ); ?></a>
				<?php if ( '' !== $lesson_path_state ) : ?>
					<span class="lp-state"><?php echo esc_html( $lesson_path_state ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
</div>
