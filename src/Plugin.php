<?php
/**
 * Content types, access rules and the site secret.
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

/**
 * Content types, access rules and the site secret.
 */
final class Plugin {

	public const COURSE = 'lp_course';
	public const LESSON = 'lp_lesson';

	/**
	 * Register courses and lessons. Quiz definitions are lesson meta that is never exposed to
	 * the REST API, so the block editor's REST calls can't leak answers to a learner.
	 */
	public static function register(): void {
		register_post_type(
			self::COURSE,
			array(
				'label'        => __( 'Courses', 'lesson-path' ),
				'public'       => true,
				'has_archive'  => true,
				'show_in_rest' => true,
				'rewrite'      => array( 'slug' => 'courses' ),
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'menu_icon'    => 'dashicons-welcome-learn-more',
			)
		);
		register_post_type(
			self::LESSON,
			array(
				'label'        => __( 'Lessons', 'lesson-path' ),
				'public'       => true,
				'show_in_rest' => true,
				'rewrite'      => array( 'slug' => 'lessons' ),
				'supports'     => array( 'title', 'editor', 'page-attributes' ),
			)
		);
		foreach ( array( 'lp_course_id', 'lp_drip_days' ) as $key ) {
			register_post_meta(
				self::LESSON,
				$key,
				array(
					'type'          => 'integer',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
				)
			);
		}
		register_post_meta(
			self::LESSON,
			'lp_quiz',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => false,
				'auth_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Site secret for certificate codes, created once.
	 */
	public static function secret(): string {
		$key = get_option( 'lp_secret' );
		if ( ! is_string( $key ) || strlen( $key ) < 32 ) {
			$key = wp_generate_password( 64, true, true );
			add_option( 'lp_secret', $key, '', false );
			$key = (string) get_option( 'lp_secret' );
		}
		return $key;
	}

	/**
	 * Lessons of a course, in order.
	 *
	 * @param int $course_id Course.
	 * @return list<\WP_Post>
	 */
	public static function lessons( int $course_id ): array {
		$posts = get_posts(
			array(
				'post_type'      => self::LESSON,
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- a course's full lesson list, bounded by authoring.
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
				'meta_query'     => array(
					array(
						'key'   => 'lp_course_id',
						'value' => $course_id,
					),
				),
			)
		);
		return array_values( $posts );
	}

	/**
	 * Parsed quiz of a lesson, or null.
	 *
	 * @param int $lesson_id Lesson.
	 * @return array{pass_percent:int,max_attempts:int,questions:list<array{id:string,text:string,type:string,options:list<string>,correct:list<int>}>}|null
	 */
	public static function quiz( int $lesson_id ): ?array {
		$raw = get_post_meta( $lesson_id, 'lp_quiz', true );
		return is_string( $raw ) && '' !== $raw ? Quiz::parse( json_decode( $raw, true ) ) : null;
	}

	/**
	 * Unix time the lesson opens for this learner, or null if not enrolled.
	 *
	 * @param int $user_id   Learner.
	 * @param int $lesson_id Lesson.
	 */
	public static function opens_at( int $user_id, int $lesson_id ): ?int {
		$course   = (int) get_post_meta( $lesson_id, 'lp_course_id', true );
		$enrolled = $user_id ? Store::enrolled_at( $user_id, $course ) : null;
		if ( null === $enrolled ) {
			return null;
		}
		return Drip::unlocks_at( $enrolled, (int) get_post_meta( $lesson_id, 'lp_drip_days', true ), wp_timezone_string() );
	}

	/**
	 * Hide a lesson's content from learners who aren't enrolled or for whom it hasn't opened.
	 *
	 * @param string $content Post content.
	 */
	public static function gate_content( string $content ): string {
		if ( get_post_type() !== self::LESSON || current_user_can( 'edit_posts' ) ) {
			return $content;
		}
		$opens = self::opens_at( get_current_user_id(), (int) get_the_ID() );
		if ( null === $opens ) {
			$course = (int) get_post_meta( (int) get_the_ID(), 'lp_course_id', true );
			return '<p class="lp-locked">' . sprintf(
				/* translators: %s: link to the course page */
				esc_html__( 'Enrol in %s to open this lesson.', 'lesson-path' ),
				'<a href="' . esc_url( (string) get_permalink( $course ) ) . '">' . esc_html( get_the_title( $course ) ) . '</a>'
			) . '</p>';
		}
		if ( time() < $opens ) {
			return '<p class="lp-locked">' . esc_html(
				sprintf(
					/* translators: %s: date the lesson opens */
					__( 'This lesson opens on %s.', 'lesson-path' ),
					wp_date( (string) get_option( 'date_format' ), $opens )
				)
			) . '</p>';
		}
		return $content;
	}
}
