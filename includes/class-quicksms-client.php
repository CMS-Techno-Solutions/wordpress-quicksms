<?php
/**
 * Talks to the QuickSMS API.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends signed JSON requests to QuickSMS. Every send carries a reference, so a try that is repeated never sends
 * or charges twice.
 */
class Quicksms_Client {

	const USER_AGENT = 'quicksms-wordpress/1';

	/** @var array */
	private $config;

	/** @var callable */
	private $http;

	/**
	 * @param array         $config url, key, signing_secret, sender_id, timeout, retries, retry_pause_ms.
	 * @param callable|null $http   Like wp_remote_request( $url, $args ); replaced in tests.
	 */
	public function __construct( array $config, $http = null ) {
		$this->config = $config;
		$this->http   = $http ? $http : 'wp_remote_request';
	}

	/**
	 * Send one message.
	 *
	 * @param string      $to        One phone number.
	 * @param string      $body      The text.
	 * @param string|null $sender_id Another approved sender ID than the one in the settings.
	 * @param string|null $reference Your own id (at most 64 characters). The same reference again returns the first message.
	 * @return array The message as QuickSMS describes it (id, to, status, segments, cost, ...).
	 * @throws Quicksms_Exception When QuickSMS refuses the message or cannot be reached.
	 */
	public function send( $to, $body, $sender_id = null, $reference = null ) {
		$response = $this->request( 'POST', '/api/v1/messages', $this->payload( $to, $body, $sender_id, $reference ) );

		if ( empty( $response['data'][0] ) || ! is_array( $response['data'][0] ) ) {
			throw new Quicksms_Exception( 'unexpected_response', 'QuickSMS answered without a message.' );
		}

		return $response['data'][0];
	}

	/**
	 * Send the same text to up to 100 numbers in one request. Nothing is thrown for a number that is refused.
	 *
	 * @param string[]    $to        Phone numbers.
	 * @param string      $body      The text.
	 * @param string|null $sender_id Another approved sender ID.
	 * @param string|null $reference QuickSMS adds -1, -2, ... to it.
	 * @return array {sent: array[], rejected: array[]} rejected rows hold to, code, message.
	 */
	public function send_many( array $to, $body, $sender_id = null, $reference = null ) {
		$response = $this->request( 'POST', '/api/v1/messages', $this->payload( array_values( $to ), $body, $sender_id, $reference ) );
		$rejected = array();

		foreach ( isset( $response['rejected'] ) && is_array( $response['rejected'] ) ? $response['rejected'] : array() as $row ) {
			if ( is_array( $row ) ) {
				$rejected[] = array(
					'to'      => isset( $row['to'] ) ? (string) $row['to'] : '',
					'code'    => isset( $row['error']['code'] ) ? (string) $row['error']['code'] : 'rejected',
					'message' => isset( $row['error']['message'] ) ? (string) $row['error']['message'] : '',
				);
			}
		}

		return array(
			'sent'     => isset( $response['data'] ) && is_array( $response['data'] ) ? array_values( array_filter( $response['data'], 'is_array' ) ) : array(),
			'rejected' => $rejected,
		);
	}

	/**
	 * Look a message up by its id.
	 *
	 * @param string $id The id QuickSMS gave it.
	 * @return array
	 * @throws Quicksms_Exception When it cannot be read.
	 */
	public function message( $id ) {
		$response = $this->request( 'GET', '/api/v1/messages/' . rawurlencode( $id ) );

		return isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();
	}

	/**
	 * The account's credits (one credit is Rs 0.01).
	 *
	 * @return int
	 * @throws Quicksms_Exception When it cannot be read.
	 */
	public function balance() {
		$response = $this->request( 'GET', '/api/v1/balance' );

		return isset( $response['data']['balance'] ) ? (int) $response['data']['balance'] : 0;
	}

	/** A new reference for a send that came without one. */
	public static function new_reference() {
		return 'wp-' . bin2hex( random_bytes( 16 ) );
	}

	/**
	 * @param string|string[] $to
	 * @throws Quicksms_Exception When there is no sender ID.
	 */
	private function payload( $to, $body, $sender_id, $reference ) {
		$sender_id = null !== $sender_id && '' !== $sender_id ? $sender_id : ( isset( $this->config['sender_id'] ) ? $this->config['sender_id'] : '' );

		if ( ! is_string( $sender_id ) || '' === $sender_id ) {
			throw new Quicksms_Exception( 'not_configured', 'No sender ID: choose one in the QuickSMS settings.' );
		}

		return array(
			'to'               => $to,
			'body'             => (string) $body,
			'sender_id'        => $sender_id,
			'client_reference' => null !== $reference && '' !== $reference ? substr( (string) $reference, 0, 64 ) : self::new_reference(),
		);
	}

	/**
	 * @param string     $method  GET or POST.
	 * @param string     $path    e.g. /api/v1/messages.
	 * @param array|null $payload The JSON body.
	 * @return array The decoded answer.
	 * @throws Quicksms_Exception On a refusal or when QuickSMS cannot be reached.
	 */
	private function request( $method, $path, $payload = null ) {
		$key  = isset( $this->config['key'] ) ? (string) $this->config['key'] : '';
		$base = isset( $this->config['url'] ) ? rtrim( (string) $this->config['url'], '/' ) : '';

		if ( '' === $key || '' === $base ) {
			throw new Quicksms_Exception( 'not_configured', 'QuickSMS is not set up: add the API key in the QuickSMS settings.' );
		}

		// The body is made once and sent byte for byte, because the signature is of these exact bytes.
		$body   = null === $payload ? '' : json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$tries  = 1 + max( 0, isset( $this->config['retries'] ) ? (int) $this->config['retries'] : 1 );
		$secret = isset( $this->config['signing_secret'] ) ? (string) $this->config['signing_secret'] : '';
		$url    = $base . $path;

		for ( $try = 1; ; $try++ ) {
			$headers = array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
				'User-Agent'    => self::USER_AGENT,
			);

			if ( '' !== $body ) {
				$headers['Content-Type'] = 'application/json';
			}

			if ( '' !== $secret ) {
				// Signed afresh on every try: the time is part of the signature, and QuickSMS takes each one once.
				$headers[ Quicksms_Signature::REQUEST_HEADER ] = Quicksms_Signature::for_request( $secret, time(), $method, $path, $body );
			}

			$reply = call_user_func(
				$this->http,
				$url,
				array(
					'method'      => $method,
					'headers'     => $headers,
					'body'        => '' !== $body ? $body : null,
					'timeout'     => isset( $this->config['timeout'] ) ? (int) $this->config['timeout'] : 15,
					'redirection' => 0,
					'sslverify'   => true,
				)
			);

			if ( is_wp_error( $reply ) ) {
				if ( $try < $tries ) {
					$this->pause();
					continue;
				}

				throw new Quicksms_Exception( 'connection_failed', 'QuickSMS could not be reached.' );
			}

			$status = isset( $reply['response']['code'] ) ? (int) $reply['response']['code'] : 0;

			if ( $status >= 500 && $try < $tries ) {
				$this->pause();
				continue;
			}

			break;
		}

		$decoded = json_decode( isset( $reply['body'] ) ? (string) $reply['body'] : '', true );
		$decoded = is_array( $decoded ) ? $decoded : array();

		if ( $status < 200 || $status >= 300 ) {
			// The message is plain text (error_from() strips tags and cuts it short) and every place that shows it escapes it.
			throw self::error_from( $status, $decoded ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return $decoded;
	}

	/**
	 * @param int   $status  The HTTP status.
	 * @param array $decoded The decoded body.
	 */
	private static function error_from( $status, array $decoded ) {
		$code    = isset( $decoded['error']['code'] ) ? $decoded['error']['code'] : null;
		$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : ( isset( $decoded['message'] ) ? $decoded['message'] : null );

		if ( ! is_string( $code ) || '' === $code ) {
			if ( 404 === $status ) {
				$code = 'not_found';
			} elseif ( 422 === $status ) {
				$code = 'invalid_request';
			} elseif ( 429 === $status ) {
				$code = 'too_many_requests';
			} elseif ( $status >= 500 ) {
				$code = 'gateway_error';
			} else {
				$code = 'http_error';
			}
		}

		// What QuickSMS said comes from outside: keep it as short plain text.
		$message = is_string( $message ) ? substr( sanitize_text_field( $message ), 0, 300 ) : '';

		return new Quicksms_Exception( $code, '' !== $message ? $message : 'HTTP ' . $status . ' from QuickSMS.', $status );
	}

	private function pause() {
		$ms = isset( $this->config['retry_pause_ms'] ) ? (int) $this->config['retry_pause_ms'] : 1100;

		if ( $ms > 0 ) {
			usleep( $ms * 1000 );
		}
	}
}
