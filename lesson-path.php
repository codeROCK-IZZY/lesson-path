<?php
/**
 * Plugin Name:       Lesson Path
 * Description:       Courses, lessons and quizzes for WordPress, built so quiz answers never reach the browser, certificates can't be forged or guessed, progress is counted exactly once, and dripped lessons open at local midnight across daylight-saving changes.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Israel Rocklyn
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lesson-path
 *
 * @package LessonPath
 */

declare(strict_types=1);

namespace LessonPath;

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( str_starts_with( $class_name, __NAMESPACE__ . '\\' ) ) {
			$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( __NAMESPACE__ ) + 1 ) ) . '.php';
			if ( is_readable( $path ) ) {
				require $path;
			}
		}
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		Store::install();
		Plugin::register();
		Plugin::secret();
		flush_rewrite_rules();
	}
);

add_action(
	'init',
	static function (): void {
		Plugin::register();
		foreach ( array( 'quiz', 'outline', 'verify' ) as $block ) {
			register_block_type( __DIR__ . '/blocks/' . $block );
		}
		if ( get_option( 'lp_db_version' ) !== Store::DB_VERSION ) {
			Store::install();
		}
	}
);
add_action( 'rest_api_init', array( Rest::class, 'register' ) );
add_filter( 'the_content', array( Plugin::class, 'gate_content' ), 5 );
