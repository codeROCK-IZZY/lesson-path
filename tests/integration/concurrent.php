<?php
/**
 * Send N identical POSTs at the same moment as one logged-in learner. Prints a JSON array of
 * HTTP status codes.
 *
 * Usage: php concurrent.php <url> <cookie-header> <nonce> <n> [json-body]
 *
 * @package LessonPath
 */

[ , $url, $cookie, $nonce, $n ] = $argv;
$body                          = $argv[5] ?? '{}';
$mh                            = curl_multi_init();
$handles                       = array();
for ( $i = 0; $i < (int) $n; $i++ ) {
	$ch = curl_init( $url );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_POST           => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HTTPHEADER     => array( 'Content-Type: application/json', "X-WP-Nonce: $nonce", "Cookie: $cookie" ),
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_TIMEOUT        => 60,
		)
	);
	curl_multi_add_handle( $mh, $ch );
	$handles[] = $ch;
}
do {
	$status = curl_multi_exec( $mh, $running );
	if ( $running ) {
		curl_multi_select( $mh );
	}
} while ( $running && CURLM_OK === $status );
echo json_encode( array_map( static fn( $h ) => curl_getinfo( $h, CURLINFO_HTTP_CODE ), $handles ) );
