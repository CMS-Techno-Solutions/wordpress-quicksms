<?php
use PHPUnit\Framework\TestCase;

class SettingsAndFunctionsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['quicksms_test'] = array( 'options' => array(), 'actions' => array(), 'filters' => array() );
	}

	public function test_the_defaults_point_at_quicksms_with_nothing_set() {
		$this->assertSame(
			array( 'url' => 'https://quicksms.lk', 'key' => '', 'signing_secret' => '', 'webhook_secret' => '', 'sender_id' => '' ),
			Quicksms_Settings::get()
		);
		$this->assertFalse( quicksms_is_configured() );
	}

	public function test_saved_settings_are_read_and_make_it_configured() {
		$GLOBALS['quicksms_test']['options'][ Quicksms_Settings::OPTION ] = array( 'key' => 'sk_live_x', 'sender_id' => 'SHOP' );

		$this->assertSame( 'sk_live_x', Quicksms_Settings::get()['key'] );
		$this->assertTrue( quicksms_is_configured() );
	}

	public function test_a_secret_left_blank_keeps_the_saved_one_and_the_clear_box_removes_it() {
		$GLOBALS['quicksms_test']['options'][ Quicksms_Settings::OPTION ] = array( 'key' => 'sk_old', 'signing_secret' => 'ss_old' );

		$kept = Quicksms_Settings::sanitize( array( 'key' => '', 'signing_secret' => 'ss_new', 'sender_id' => ' SHOP ' ) );
		$this->assertSame( 'sk_old', $kept['key'] );
		$this->assertSame( 'ss_new', $kept['signing_secret'] );
		$this->assertSame( 'SHOP', $kept['sender_id'] );

		$cleared = Quicksms_Settings::sanitize( array( 'key' => 'sk_typed', 'clear_secrets' => '1' ) );
		$this->assertSame( '', $cleared['key'] );
		$this->assertSame( '', $cleared['signing_secret'] );
	}

	public function test_the_address_must_be_https_or_a_local_test_server() {
		$this->assertSame( 'https://quicksms.lk', Quicksms_Settings::clean_url( '' ) );
		$this->assertSame( 'https://quicksms.lk', Quicksms_Settings::clean_url( 'http://quicksms.lk' ) );
		$this->assertSame( 'https://quicksms.lk', Quicksms_Settings::clean_url( 'javascript:alert(1)' ) );
		$this->assertSame( 'https://quicksms.lk', Quicksms_Settings::clean_url( 'ftp://example.com' ) );
		$this->assertSame( 'https://example.com', Quicksms_Settings::clean_url( 'https://example.com/path?x=1' ) );
		$this->assertSame( 'http://localhost:8000', Quicksms_Settings::clean_url( 'http://localhost:8000/' ) );
	}

	public function test_quicksms_send_returns_the_message_or_a_wp_error_with_the_code_and_fires_the_failed_action() {
		$http = function ( $reply ) {
			return function ( $url, $args ) use ( $reply ) {
				return array( 'response' => array( 'code' => $reply[0] ), 'body' => json_encode( $reply[1] ) );
			};
		};
		$config = array( 'url' => 'https://quicksms.test', 'key' => 'sk', 'sender_id' => 'SHOP', 'retry_pause_ms' => 0 );

		$GLOBALS['quicksms_test']['filters']['quicksms_client'] = function () use ( $http, $config ) {
			return new Quicksms_Client( $config, $http( array( 201, array( 'data' => array( array( 'id' => '01J', 'status' => 'queued' ) ) ) ) ) );
		};
		$this->assertSame( '01J', quicksms_send( '0771234567', 'Hi' )['id'] );

		$GLOBALS['quicksms_test']['filters']['quicksms_client'] = function () use ( $http, $config ) {
			return new Quicksms_Client( $config, $http( array( 402, array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'Not enough credits.' ) ) ) ) );
		};
		$error = quicksms_send( '0771234567', 'Hi' );

		$this->assertTrue( is_wp_error( $error ) );
		$this->assertSame( 'insufficient_credits', $error->get_error_code() );
		$this->assertSame( 402, $error->get_error_data()['status'] );
		$this->assertSame( 'quicksms_send_failed', $GLOBALS['quicksms_test']['actions'][0][0] );

		$balance = quicksms_balance();
		$this->assertTrue( is_wp_error( $balance ) );
	}
}
