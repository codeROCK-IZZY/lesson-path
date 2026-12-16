<?php
/**
 * Unit test bootstrap: no WordPress; WordPress functions are stubbed per test with Brain Monkey.
 *
 * @package LessonPath
 */

declare(strict_types=1);

require dirname( __DIR__ ) . '/vendor/autoload.php';

spl_autoload_register(
	static function ( string $class_name ): void {
		if ( str_starts_with( $class_name, 'LessonPath\\' ) ) {
			$path = dirname( __DIR__ ) . '/src/' . substr( $class_name, 11 ) . '.php';
			if ( is_readable( $path ) ) {
				require $path;
			}
		}
	}
);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
date_default_timezone_set( 'UTC' ); // The server clock, like most hosts.
