<?php
use PHPUnit\Framework\TestCase;

class FormMessagesTest extends TestCase {

	/** @var array The bodies of the requests the client made. */
	private $requests = array();

	protected function setUp(): void {
		$GLOBALS['quicksms_test'] = array( 'options' => array(), 'actions' => array(), 'filters' => array(), 'scheduled' => array(), 'orders' => array(), 'transients' => array() );
		$this->requests           = array();
	}

	/** Configures the plugin, with QuickSMS answering as given: [status, body] per request. */
	private function quicksms_answers( array $replies ) {
		$GLOBALS['quicksms_test']['options'][ Quicksms_Settings::OPTION ] = array( 'key' => 'sk', 'sender_id' => 'SHOP' );
		$GLOBALS['quicksms_test']['filters']['quicksms_client']           = function () use ( &$replies ) {
			return new Quicksms_Client(
				array( 'url' => 'https://quicksms.test', 'key' => 'sk', 'sender_id' => 'SHOP', 'retry_pause_ms' => 0, 'retries' => 0 ),
				function ( $url, $args ) use ( &$replies ) {
					$this->requests[] = json_decode( $args['body'], true );
					$reply            = array_shift( $replies );

					return array( 'response' => array( 'code' => $reply[0] ), 'body' => json_encode( $reply[1] ) );
				}
			);
		};
	}

	private static function sent() {
		return array( 201, array( 'data' => array( array( 'id' => '01JFORM', 'status' => 'queued' ) ) ) );
	}

	private function turn_on( $template = '', $field = 'your-phone', $form = 'cf7:7' ) {
		$GLOBALS['quicksms_test']['options'][ Quicksms_Forms_Settings::OPTION ] = Quicksms_Forms_Settings::sanitize( array( $form => array( 'enabled' => '1', 'field' => $field, 'template' => $template ) ) );
	}

	private function submit( array $posted ) {
		$GLOBALS['quicksms_test']['posted'] = $posted;
		Quicksms_Forms_Cf7::mail_sent( new Fake_Form() );
	}

	// ---- cleaning ----

	public function test_phone_numbers_are_tidied_and_rubbish_is_dropped() {
		$this->assertSame( '0771234567', Quicksms_Forms::phone( '077 123 4567' ) );
		$this->assertSame( '+94771234567', Quicksms_Forms::phone( '+94 (77) 123-4567' ) );
		$this->assertSame( '0771234567', Quicksms_Forms::phone( array( '0771234567' ) ) );
		$this->assertSame( '', Quicksms_Forms::phone( '123' ) );
		$this->assertSame( '', Quicksms_Forms::phone( 'call me' ) );
		$this->assertSame( '', Quicksms_Forms::phone( '' ) );
		$this->assertSame( '', Quicksms_Forms::phone( str_repeat( '9', 20 ) ) );
	}

	public function test_a_visitors_words_lose_links_and_line_breaks_and_are_cut_short() {
		$this->assertSame( 'Nimal visit now', Quicksms_Forms::clean_value( "Nimal\r\nvisit http://evil.example/pay?x=1 now" ) );
		$this->assertSame( 'a', Quicksms_Forms::clean_value( 'www.evil.example a' ) );
		$this->assertSame( 'red, blue', Quicksms_Forms::clean_value( array( 'red', 'blue' ) ) );
		$this->assertSame( 40, mb_strlen( Quicksms_Forms::clean_value( str_repeat( 'x', 200 ) ) ) );
	}

	public function test_the_template_gets_the_fields_the_site_name_and_the_form_title() {
		$text = Quicksms_Forms::render( 'Hi [your-name], thanks from {site_name} about {form_title} [unknown].', array( 'your-name' => 'Nimal' ), 'Contact us' );

		$this->assertSame( 'Hi Nimal, thanks from Lanka Shop about Contact us [unknown].', $text );
	}

	// ---- settings ----

	public function test_the_settings_keep_only_a_real_field_name_and_fall_back_to_the_starting_text() {
		$clean = Quicksms_Forms_Settings::sanitize(
			array(
				'cf7:7'  => array( 'enabled' => '1', 'field' => 'your phone!', 'template' => '  ' ),
				'wpf:8'  => array( 'field' => 'field-1', 'template' => str_repeat( 'x', 2000 ) ),
				'cf7:0'  => array( 'enabled' => '1' ),
				'7'      => array( 'enabled' => '1' ),
				'bad key:3' => array( 'enabled' => '1' ),
				'cf7:9'  => 'x',
			)
		);

		$this->assertSame( array( 'cf7:7', 'wpf:8' ), array_keys( $clean ) );
		$this->assertSame( '', $clean['cf7:7']['field'] );
		$this->assertSame( Quicksms_Forms_Settings::default_template(), $clean['cf7:7']['template'] );
		$this->assertFalse( $clean['wpf:8']['enabled'] );
		$this->assertSame( 'field-1', $clean['wpf:8']['field'] );
		$this->assertSame( Quicksms_Forms_Settings::MAX_TEMPLATE, mb_strlen( $clean['wpf:8']['template'] ) );
	}

	public function test_a_form_nobody_set_up_is_off() {
		$this->assertSame( array( 'enabled' => false, 'field' => '', 'template' => Quicksms_Forms_Settings::default_template() ), Quicksms_Forms_Settings::get( 'cf7:99' ) );
	}

	// ---- a submission ----

	public function test_a_submission_queues_one_confirmation_with_the_visitors_number_and_words() {
		$this->quicksms_answers( array() );
		$this->turn_on( 'Hi [your-name], we got your message. - {site_name}' );

		$this->submit( array( 'your-name' => 'Nimal', 'your-phone' => '077 123 4567' ) );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$job = $GLOBALS['quicksms_test']['scheduled'][0];
		$this->assertSame( 'quicksms_form_send', $job['hook'] );
		$this->assertSame( array( 'cf7:7', '0771234567', 'Hi Nimal, we got your message. - Lanka Shop' ), array_slice( $job['args'], 0, 3 ) );
		$this->assertMatchesRegularExpression( '/^cf7-7-[a-f0-9]{12}$/', $job['args'][3] );
		$this->assertSame( 1, $job['args'][4] );
	}

	public function test_nothing_is_queued_for_a_form_that_is_off_has_no_field_or_a_bad_number_or_no_key() {
		$posted = array( 'your-phone' => '0771234567' );

		$this->quicksms_answers( array() );
		$this->submit( $posted );
		$this->turn_on( '', '' );
		$this->submit( $posted );
		$this->turn_on();
		$this->submit( array( 'your-phone' => '12' ) );
		$this->submit( array( 'something-else' => '0771234567' ) );

		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );

		$GLOBALS['quicksms_test']['options'][ Quicksms_Settings::OPTION ] = array();
		$this->submit( $posted );
		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'], 'No key saved.' );
	}

	public function test_the_same_number_gets_one_message_per_ten_minutes_but_another_number_is_fine() {
		$this->quicksms_answers( array() );
		$this->turn_on();

		$this->submit( array( 'your-phone' => '0771234567' ) );
		$this->submit( array( 'your-phone' => '077-123-4567' ) );
		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );

		$this->submit( array( 'your-phone' => '0779999999' ) );
		$this->assertCount( 2, $GLOBALS['quicksms_test']['scheduled'] );
	}

	public function test_there_is_a_cap_on_form_messages_per_hour() {
		$this->quicksms_answers( array() );
		$this->turn_on();
		$GLOBALS['quicksms_test']['filters']['quicksms_form_hourly_limit'] = function () {
			return 2;
		};

		foreach ( array( '0771000001', '0771000002', '0771000003' ) as $number ) {
			$this->submit( array( 'your-phone' => $number ) );
		}

		$this->assertCount( 2, $GLOBALS['quicksms_test']['scheduled'] );
	}

	// ---- the background send and the recent list ----

	public function test_a_sent_message_goes_to_quicksms_with_its_reference_and_is_listed_with_a_hidden_number() {
		$this->quicksms_answers( array( self::sent() ) );

		Quicksms_Forms::send_queued( 'cf7:7', '0771234567', 'Thanks!', 'cf7-7-abc123abc123', 1 );

		$this->assertSame( '0771234567', $this->requests[0]['to'] );
		$this->assertSame( 'Thanks!', $this->requests[0]['body'] );
		$this->assertSame( 'cf7-7-abc123abc123', $this->requests[0]['client_reference'] );

		$log = $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ];
		$this->assertSame( '***567', $log[0]['phone'] );
		$this->assertSame( 'sent', $log[0]['status'] );
	}

	public function test_a_refusal_is_listed_and_not_tried_again() {
		$this->quicksms_answers( array( array( 402, array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'Not enough credits.' ) ) ) ) );

		Quicksms_Forms::send_queued( 'cf7:7', '0771234567', 'Thanks!', 'cf7-7-abc123abc123', 1 );

		$log = $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ];
		$this->assertSame( 'not sent', $log[0]['status'] );
		$this->assertSame( 'insufficient_credits', $log[0]['code'] );
		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );
	}

	public function test_a_temporary_failure_is_tried_again_with_the_same_reference_and_then_given_up() {
		$this->quicksms_answers( array( array( 503, array() ), array( 503, array() ) ) );

		Quicksms_Forms::send_queued( 'cf7:7', '0771234567', 'Thanks!', 'cf7-7-abc123abc123', 1 );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$this->assertSame( array( 'cf7:7', '0771234567', 'Thanks!', 'cf7-7-abc123abc123', 2 ), $GLOBALS['quicksms_test']['scheduled'][0]['args'] );
		$this->assertArrayNotHasKey( Quicksms_Forms::LOG, $GLOBALS['quicksms_test']['options'], 'Not listed while it can still be tried again.' );

		Quicksms_Forms::send_queued( 'cf7:7', '0771234567', 'Thanks!', 'cf7-7-abc123abc123', Quicksms_Forms::MAX_TRIES );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$this->assertSame( 'not sent', $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ][0]['status'] );
	}

	public function test_a_delivery_report_updates_the_line_for_its_message_and_other_reports_are_ignored() {
		$this->quicksms_answers( array( self::sent(), self::sent() ) );
		Quicksms_Forms::send_queued( 'cf7:7', '0771234567', 'Thanks!', 'cf7-7-aaaaaaaaaaaa', 1 );
		Quicksms_Forms::send_queued( 'cf7:7', '0779999999', 'Thanks!', 'cf7-7-bbbbbbbbbbbb', 1 );

		Quicksms_Forms::on_report( array( 'id' => 'x', 'status' => 'delivered', 'error_code' => '', 'client_reference' => 'cf7-7-aaaaaaaaaaaa' ) );
		Quicksms_Forms::on_report( array( 'id' => 'x', 'status' => 'failed', 'error_code' => 'handset_unreachable', 'client_reference' => 'cf7-7-bbbbbbbbbbbb' ) );
		Quicksms_Forms::on_report( array( 'id' => 'x', 'status' => 'delivered', 'error_code' => '', 'client_reference' => 'wc-1-c-completed' ) );

		$log = $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ];
		$this->assertSame( 'not delivered', $log[0]['status'] );
		$this->assertSame( 'handset_unreachable', $log[0]['code'] );
		$this->assertSame( 'delivered', $log[1]['status'] );
	}

	public function test_the_recent_list_keeps_only_the_newest_twenty() {
		$replies = array_fill( 0, 25, self::sent() );
		$this->quicksms_answers( $replies );

		for ( $i = 0; $i < 25; $i++ ) {
			Quicksms_Forms::send_queued( 'cf7:7', '07712345' . sprintf( '%02d', $i ), 'Hi', 'cf7-7-' . sprintf( '%012d', $i ), 1 );
		}

		$this->assertCount( Quicksms_Forms::LOG_SIZE, $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ] );
	}

	// ---- more than one form plugin ----

	public function test_a_form_saved_by_version_0_4_under_its_plain_number_is_still_found() {
		$GLOBALS['quicksms_test']['options'][ Quicksms_Forms_Settings::OPTION ] = array( 7 => array( 'enabled' => true, 'field' => 'your-phone', 'template' => 'Old text' ) );

		$this->assertTrue( Quicksms_Forms_Settings::get( 'cf7:7' )['enabled'] );
		$this->assertSame( 'Old text', Quicksms_Forms_Settings::get( 'cf7:7' )['template'] );
		$this->assertFalse( Quicksms_Forms_Settings::get( 'wpf:7' )['enabled'], 'Only Contact Form 7 had the old keys.' );
	}

	public function test_a_job_queued_by_version_0_4_with_a_plain_form_number_still_runs() {
		$this->quicksms_answers( array( self::sent() ) );

		Quicksms_Forms::send_queued( 7, '0771234567', 'Thanks!', 'cf7-7-abc123abc123', 1 );

		$this->assertSame( 'cf7:7', $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ][0]['form'] );
	}

	private function wpforms_submit( array $fields, $form_id = 12 ) {
		Quicksms_Forms_Wpforms::process_complete( $fields, array(), array( 'id' => $form_id, 'settings' => array( 'form_title' => 'Enquiry' ) ) );
	}

	public function test_a_wpforms_submission_queues_a_confirmation_using_field_numbers() {
		$this->quicksms_answers( array() );
		$this->turn_on( 'Hi [field-1], thanks for your enquiry. - {site_name}', 'field-2', 'wpf:12' );

		$this->wpforms_submit( array(
			1 => array( 'name' => 'Name', 'value' => 'Nimal Perera', 'id' => 1, 'type' => 'name' ),
			2 => array( 'name' => 'Phone', 'value' => '077 123 4567', 'id' => 2, 'type' => 'phone' ),
		) );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$job = $GLOBALS['quicksms_test']['scheduled'][0];
		$this->assertSame( array( 'wpf:12', '0771234567', 'Hi Nimal Perera, thanks for your enquiry. - Lanka Shop' ), array_slice( $job['args'], 0, 3 ) );
		$this->assertMatchesRegularExpression( '/^wpf-12-[a-f0-9]{12}$/', $job['args'][3] );
	}

	public function test_wpforms_forms_are_set_up_separately_from_contact_form_7_forms_with_the_same_number() {
		$this->quicksms_answers( array() );
		$this->turn_on( '', 'field-2', 'cf7:12' );

		$this->wpforms_submit( array( 2 => array( 'value' => '0771234567', 'id' => 2, 'type' => 'phone' ) ) );

		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );
	}

	public function test_a_wpforms_report_reaches_the_recent_list() {
		$this->quicksms_answers( array( self::sent() ) );
		Quicksms_Forms::send_queued( 'wpf:12', '0771234567', 'Thanks!', 'wpf-12-aaaaaaaaaaaa', 1 );

		Quicksms_Forms::on_report( array( 'id' => 'x', 'status' => 'delivered', 'error_code' => '', 'client_reference' => 'wpf-12-aaaaaaaaaaaa' ) );

		$this->assertSame( 'delivered', $GLOBALS['quicksms_test']['options'][ Quicksms_Forms::LOG ][0]['status'] );
	}

	public function test_a_wpforms_call_with_odd_data_does_nothing() {
		$this->quicksms_answers( array() );
		$this->turn_on( '', 'field-2', 'wpf:12' );

		Quicksms_Forms_Wpforms::process_complete( 'nope', array(), array() );
		Quicksms_Forms_Wpforms::process_complete( array(), array(), array( 'id' => 12 ) );

		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );
	}
}
