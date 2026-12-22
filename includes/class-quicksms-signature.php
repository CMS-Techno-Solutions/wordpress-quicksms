<?php
/**
 * The signature QuickSMS wants on a request from a key that "requires signed requests".
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * "t=<unix time>,v1=<HMAC-SHA256>" over "<time>.<METHOD>.<path>.<raw body>", made with the key's signing secret.
 */
final class Quicksms_Signature {

	const REQUEST_HEADER = 'X-Request-Signature';

	/**
	 * The header value for a request.
	 *
	 * @param string $secret The key's signing secret.
	 * @param int    $time   Unix time.
	 * @param string $method GET or POST.
	 * @param string $path   The address without host or query, e.g. /api/v1/messages.
	 * @param string $body   The exact body that is sent ('' for a GET).
	 */
	public static function for_request( $secret, $time, $method, $path, $body ) {
		return 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . strtoupper( $method ) . '.' . $path . '.' . $body, $secret );
	}
}
