<?php
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase {

	/** @var array[] Every request the client made: url and args. */
	private $requests = array();

	private function client( array $replies, array $config = array() ) {
		$this->requests = array();
		$replies        = array_values( $replies );
		$config         = array_merge(
			array(
				'url'            => 'https://quicksms.test',
				'key'            => 'sk_live_abc',
				'signing_secret' => '',
				'sender_id'      => 'CMSTECH',
				'retry_pause_ms' => 0,
			),
			$config
		);

		return new Quicksms_Client(
			$config,
			function ( $url, $args ) use ( &$replies ) {
				$this->requests[] = array( 'url' => $url, 'args' => $args );
				$reply            = array_shift( $replies );

				return null === $reply ? new WP_Error( 'http_request_failed', 'no more replies' ) : $reply;
			}
		);
	}

	private static function reply( $status, $body ) {
		return array( 'response' => array( 'code' => $status ), 'body' => is_string( $body ) ? $body : json_encode( $body ) );
	}

	private static function message( array $over = array() ) {
		return array_merge( array( 'id' => '01J', 'to' => '+94771234567', 'status' => 'queued', 'segments' => 1, 'cost' => 40 ), $over );
	}

	public function test_a_send_posts_the_message_with_the_key_and_a_reference() {
		$client  = $this->client( array( self::reply( 201, array( 'data' => array( self::message() ) ) ) ) );
		$message = $client->send( '0771234567', 'Hello', null, 'booking-9' );

		$this->assertSame( '01J', $message['id'] );
		$this->assertSame( 'https://quicksms.test/api/v1/messages', $this->requests[0]['url'] );

		$args = $this->requests[0]['args'];
		$this->assertSame( 'POST', $args['method'] );
		$this->assertSame( 'Bearer sk_live_abc', $args['headers']['Authorization'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertArrayNotHasKey( 'X-Request-Signature', $args['headers'] );
		$this->assertSame(
			array( 'to' => '0771234567', 'body' => 'Hello', 'sender_id' => 'CMSTECH', 'client_reference' => 'booking-9' ),
			json_decode( $args['body'], true )
		);
	}

	public function test_a_send_without_a_reference_gets_one_and_other_text_is_kept_as_it_is() {
		$client = $this->client( array( self::reply( 201, array( 'data' => array( self::message() ) ) ) ) );
		$client->send( '0771234567', 'ආයුබෝවන් / ok', 'OtherBrand' );

		$sent = $this->requests[0]['args']['body'];
		$data = json_decode( $sent, true );

		$this->assertMatchesRegularExpression( '/^wp-[0-9a-f]{32}$/', $data['client_reference'] );
		$this->assertSame( 'OtherBrand', $data['sender_id'] );
		$this->assertStringContainsString( 'ආයුබෝවන් / ok', $sent, 'Sinhala and slashes are sent as they are, not escaped.' );
	}

	public function test_a_signed_key_sends_the_signature_of_the_exact_body() {
		$client = $this->client( array( self::reply( 201, array( 'data' => array( self::message() ) ) ) ), array( 'signing_secret' => 'ss_secret' ) );
		$client->send( '0771234567', 'Hello' );

		$args   = $this->requests[0]['args'];
		$header = $args['headers']['X-Request-Signature'];

		$this->assertMatchesRegularExpression( '/^t=(\d+),v1=([0-9a-f]{64})$/', $header );
		preg_match( '/^t=(\d+),/', $header, $found );
		$this->assertSame( Quicksms_Signature::for_request( 'ss_secret', (int) $found[1], 'POST', '/api/v1/messages', $args['body'] ), $header );
	}

	public function test_a_refusal_becomes_an_exception_with_quicksms_own_code() {
		$client = $this->client( array( self::reply( 402, array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'Not enough credits.' ) ) ) ) );

		try {
			$client->send( '0771234567', 'Hello' );
			$this->fail( 'Expected an exception.' );
		} catch ( Quicksms_Exception $e ) {
			$this->assertSame( 'insufficient_credits', $e->error_code );
			$this->assertSame( 'Not enough credits.', $e->getMessage() );
			$this->assertSame( 402, $e->status );
			$this->assertFalse( $e->is_temporary() );
		}
	}

	public function test_an_answer_without_a_code_gets_one_from_the_status() {
		foreach ( array( 404 => 'not_found', 422 => 'invalid_request', 429 => 'too_many_requests', 418 => 'http_error' ) as $status => $code ) {
			try {
				$this->client( array( self::reply( $status, '' ) ) )->balance();
				$this->fail( 'Expected an exception.' );
			} catch ( Quicksms_Exception $e ) {
				$this->assertSame( $code, $e->error_code );
			}
		}
	}

	public function test_a_server_error_is_tried_again_once_with_a_fresh_signature_and_the_same_reference() {
		$client = $this->client(
			array( self::reply( 503, '' ), self::reply( 201, array( 'data' => array( self::message() ) ) ) ),
			array( 'signing_secret' => 'ss_secret' )
		);

		$message = $client->send( '0771234567', 'Hello' );

		$this->assertSame( '01J', $message['id'] );
		$this->assertCount( 2, $this->requests );
		$this->assertSame( $this->requests[0]['args']['body'], $this->requests[1]['args']['body'], 'Same body, so the same reference: no double send.' );
		$this->assertArrayHasKey( 'X-Request-Signature', $this->requests[1]['args']['headers'] );
	}

	public function test_a_server_error_that_stays_is_a_temporary_gateway_error() {
		try {
			$this->client( array( self::reply( 500, '' ), self::reply( 500, '' ) ) )->send( '0771234567', 'Hello' );
			$this->fail( 'Expected an exception.' );
		} catch ( Quicksms_Exception $e ) {
			$this->assertSame( 'gateway_error', $e->error_code );
			$this->assertTrue( $e->is_temporary() );
		}
	}

	public function test_a_connection_that_fails_is_a_temporary_error_after_the_retry() {
		try {
			$this->client( array() )->send( '0771234567', 'Hello' );
			$this->fail( 'Expected an exception.' );
		} catch ( Quicksms_Exception $e ) {
			$this->assertSame( 'connection_failed', $e->error_code );
			$this->assertTrue( $e->is_temporary() );
			$this->assertCount( 2, $this->requests );
		}
	}

	public function test_it_will_not_send_without_a_key_or_a_sender_id_and_makes_no_request() {
		foreach ( array( array( 'key' => '' ), array( 'sender_id' => '' ) ) as $config ) {
			try {
				$client = $this->client( array(), $config );
				$client->send( '0771234567', 'Hello' );
				$this->fail( 'Expected an exception.' );
			} catch ( Quicksms_Exception $e ) {
				$this->assertSame( 'not_configured', $e->error_code );
				$this->assertSame( array(), $this->requests );
			}
		}
	}

	public function test_send_many_lists_what_was_taken_and_what_was_refused() {
		$client = $this->client(
			array(
				self::reply(
					201,
					array(
						'data'     => array( self::message() ),
						'rejected' => array( array( 'to' => '123', 'error' => array( 'code' => 'invalid_number', 'message' => 'Not a number.' ) ) ),
					)
				),
			)
		);

		$result = $client->send_many( array( '0771234567', '123' ), 'Hello' );

		$this->assertCount( 1, $result['sent'] );
		$this->assertSame( array( array( 'to' => '123', 'code' => 'invalid_number', 'message' => 'Not a number.' ) ), $result['rejected'] );
		$this->assertSame( array( '0771234567', '123' ), json_decode( $this->requests[0]['args']['body'], true )['to'] );
	}

	public function test_balance_and_message_lookups_are_gets_with_no_body() {
		$client = $this->client( array( self::reply( 200, array( 'data' => array( 'balance' => 6050 ) ) ), self::reply( 200, array( 'data' => self::message( array( 'status' => 'delivered' ) ) ) ) ) );

		$this->assertSame( 6050, $client->balance() );
		$this->assertSame( 'delivered', $client->message( '01J/x' )['status'] );
		$this->assertSame( 'https://quicksms.test/api/v1/balance', $this->requests[0]['url'] );
		$this->assertSame( 'https://quicksms.test/api/v1/messages/01J%2Fx', $this->requests[1]['url'] );
		$this->assertNull( $this->requests[0]['args']['body'] );
		$this->assertArrayNotHasKey( 'Content-Type', $this->requests[0]['args']['headers'] );
	}
}
