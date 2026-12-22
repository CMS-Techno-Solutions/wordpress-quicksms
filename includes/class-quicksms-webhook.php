<?php
/**
 * Receives delivery reports from QuickSMS.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * QuickSMS calls this address when a message is delivered or fails: POST <site>/wp-json/quicksms/v1/delivery.
 *
 * Every report carries `X-Webhook-Signature: t=<unix time>,v1=<HMAC-SHA256 of "<time>.<body>">`, made with the delivery secret
 * shown in the QuickSMS dashboard under Developers. A report is accepted only with a valid, recent signature; with no secret
 * saved here, none is accepted. The older `X-Signature` header has no time in it, so it is not used.
 */
final class Quicksms_Webhook {

	const REST_NAMESPACE = 'quicksms/v1';
	const ROUTE          = '/delivery';
	const LAST_REPORT    = 'quicksms_last_report';

	/** How old a report may be, in seconds. */
	const TOLERANCE = 300;

	/** The biggest report we read. Real ones are about 250 bytes. */
	const MAX_BODY = 65536;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => array( __CLASS__, 'authorize' ),
			)
		);
	}

	/** The address to give QuickSMS. */
	public static function url() {
		return rest_url( self::REST_NAMESPACE . self::ROUTE );
	}

	/**
	 * Is the report really from QuickSMS?
	 *
	 * @param string $body      The raw request body.
	 * @param string $header    The X-Webhook-Signature header.
	 * @param string $secret    The delivery secret.
	 * @param int    $now       The time to compare with (tests).
	 */
	public static function signature_is_valid( $body, $header, $secret, $now = null ) {
		if ( '' === $secret || '' === $header ) {
			return false;
		}

		$now   = null === $now ? time() : (int) $now;
		$time  = null;
		$sigs  = array();

		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );

			if ( 2 !== count( $pair ) ) {
				continue;
			}

			if ( 't' === $pair[0] && ctype_digit( $pair[1] ) ) {
				$time = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$sigs[] = $pair[1];
			}
		}

		if ( null === $time || abs( $now - $time ) > self::TOLERANCE ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $time . '.' . $body, $secret );

		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The route's permission check: only a correctly signed report gets in.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function authorize( $request ) {
		$secret = Quicksms_Settings::get()['webhook_secret'];

		if ( '' === $secret ) {
			return new WP_Error( 'quicksms_no_secret', 'Delivery reports are not set up on this site.', array( 'status' => 503 ) );
		}

		$body = (string) $request->get_body();

		if ( strlen( $body ) > self::MAX_BODY ) {
			return new WP_Error( 'quicksms_too_big', 'Too big.', array( 'status' => 413 ) );
		}

		if ( ! self::signature_is_valid( $body, (string) $request->get_header( 'X-Webhook-Signature' ), $secret ) ) {
			return new WP_Error( 'quicksms_bad_signature', 'The signature is not valid.', array( 'status' => 401 ) );
		}

		return true;
	}

	/**
	 * A signed report: remember when it came and tell the rest of the site.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array|WP_Error
	 */
	public static function receive( $request ) {
		$data = json_decode( (string) $request->get_body(), true );

		if ( ! is_array( $data ) || empty( $data['id'] ) || empty( $data['status'] ) ) {
			return new WP_Error( 'quicksms_bad_report', 'This is not a delivery report.', array( 'status' => 400 ) );
		}

		$text   = static function ( $key ) use ( $data ) {
			return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? substr( sanitize_text_field( (string) $data[ $key ] ), 0, 120 ) : '';
		};
		$report = array(
			'id'               => $text( 'id' ),
			'to'               => $text( 'to' ),
			'status'           => $text( 'status' ),
			'error_code'       => $text( 'error_code' ),
			'client_reference' => $text( 'client_reference' ),
			'delivered_at'     => $text( 'delivered_at' ),
		);

		update_option( self::LAST_REPORT, array( 'time' => time(), 'status' => $report['status'] ), false );

		/**
		 * A delivery report from QuickSMS arrived (signed and recent).
		 *
		 * @param array $report id, to, status (delivered or failed), error_code, client_reference, delivered_at.
		 */
		do_action( 'quicksms_delivery_report', $report );

		return array( 'ok' => true );
	}
}
