<?php
use PHPUnit\Framework\TestCase;

class DeliveryReportTest extends TestCase {

	const SECRET = 'whsec_test_secret';

	protected function setUp(): void {
		$GLOBALS['quicksms_test'] = array( 'options' => array(), 'actions' => array(), 'filters' => array(), 'scheduled' => array(), 'orders' => array() );
	}

	/** The header the gateway sends, built the way NotifyCustomerJob::signature() builds it. */
	private function header( $body, $time = null, $secret = self::SECRET ) {
		$time = null === $time ? time() : $time;

		return 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $body, $secret );
	}

	private function body( array $over = array() ) {
		return json_encode( array_merge( array( 'id' => '01JABC', 'to' => '94771234567', 'status' => 'delivered', 'error_code' => null, 'client_reference' => 'wc-42-c-completed', 'delivered_at' => '2026-12-23T10:00:00+05:30' ), $over ) );
	}

	private function configure() {
		$GLOBALS['quicksms_test']['options'][ Quicksms_Settings::OPTION ] = array( 'webhook_secret' => self::SECRET );
	}

	private function request( $body, $header ) {
		return new WP_REST_Request( $body, array( 'X-Webhook-Signature' => $header ) );
	}

	// ---- the signature ----

	public function test_a_signature_made_the_gateways_way_is_accepted() {
		$body = $this->body();

		$this->assertTrue( Quicksms_Webhook::signature_is_valid( $body, $this->header( $body, 1765000000 ), self::SECRET, 1765000100 ) );
	}

	public function test_a_wrong_secret_a_changed_body_an_old_time_and_a_missing_header_are_refused() {
		$body = $this->body();
		$now  = 1765000000;

		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body, $this->header( $body, $now, 'other' ), self::SECRET, $now ) );
		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body . ' ', $this->header( $body, $now ), self::SECRET, $now ) );
		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body, $this->header( $body, $now - 301 ), self::SECRET, $now ), 'Older than 5 minutes.' );
		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body, $this->header( $body, $now + 301 ), self::SECRET, $now ), 'From the future.' );
		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body, '', self::SECRET, $now ) );
		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body, 'garbage', self::SECRET, $now ) );
		$this->assertFalse( Quicksms_Webhook::signature_is_valid( $body, $this->header( $body, $now ), '', $now ), 'No secret saved: nothing is valid.' );
	}

	public function test_the_older_signature_header_without_a_time_is_not_enough() {
		$body = $this->body();
		$req  = new WP_REST_Request( $body, array( 'X-Signature' => hash_hmac( 'sha256', $body, self::SECRET ) ) );
		$this->configure();

		$this->assertInstanceOf( WP_Error::class, Quicksms_Webhook::authorize( $req ) );
	}

	public function test_a_later_signature_version_next_to_v1_does_not_break_it() {
		$body = $this->body();
		$time = time();
		$good = $this->header( $body, $time );

		$this->assertTrue( Quicksms_Webhook::signature_is_valid( $body, $good . ',v2=abcdef', self::SECRET ) );
	}

	// ---- the route's check ----

	public function test_with_no_secret_saved_every_report_is_refused_with_503() {
		$body   = $this->body();
		$result = Quicksms_Webhook::authorize( $this->request( $body, $this->header( $body ) ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 503, $result->get_error_data()['status'] );
	}

	public function test_a_bad_signature_gets_401_and_a_good_one_gets_in() {
		$this->configure();
		$body = $this->body();

		$bad = Quicksms_Webhook::authorize( $this->request( $body, $this->header( $body, null, 'wrong' ) ) );
		$this->assertSame( 401, $bad->get_error_data()['status'] );

		$this->assertTrue( Quicksms_Webhook::authorize( $this->request( $body, $this->header( $body ) ) ) );
	}

	public function test_a_huge_body_is_refused_before_it_is_checked() {
		$this->configure();
		$body = str_repeat( 'x', Quicksms_Webhook::MAX_BODY + 1 );

		$this->assertSame( 413, Quicksms_Webhook::authorize( $this->request( $body, $this->header( $body ) ) )->get_error_data()['status'] );
	}

	// ---- receiving ----

	public function test_a_report_is_cleaned_remembered_and_announced() {
		$body   = $this->body( array( 'to' => "<b>94771234567</b>" ) );
		$result = Quicksms_Webhook::receive( $this->request( $body, '' ) );

		$this->assertSame( array( 'ok' => true ), $result );
		$this->assertSame( 'delivered', $GLOBALS['quicksms_test']['options'][ Quicksms_Webhook::LAST_REPORT ]['status'] );

		$action = $GLOBALS['quicksms_test']['actions'][0];
		$this->assertSame( 'quicksms_delivery_report', $action[0] );
		$this->assertSame( '94771234567', $action[1]['to'] );
		$this->assertSame( 'wc-42-c-completed', $action[1]['client_reference'] );
	}

	public function test_something_that_is_not_a_report_gets_400() {
		foreach ( array( 'not json', '[]', '{"id":"x"}', '{"status":"delivered"}' ) as $body ) {
			$result = Quicksms_Webhook::receive( $this->request( $body, '' ) );

			$this->assertInstanceOf( WP_Error::class, $result, $body );
			$this->assertSame( 400, $result->get_error_data()['status'] );
		}
	}

	// ---- the note on the order ----

	private function order( $sent = '01JABC' ) {
		$order = new Fake_Order( 42 );

		if ( null !== $sent ) {
			$order->meta['_quicksms_sent_customer_completed'] = $sent;
		}

		$GLOBALS['quicksms_test']['orders'][42] = $order;

		return $order;
	}

	private function report( array $over = array() ) {
		return array_merge( array( 'id' => '01JABC', 'to' => '94771234567', 'status' => 'delivered', 'error_code' => '', 'client_reference' => 'wc-42-c-completed', 'delivered_at' => '' ), $over );
	}

	public function test_a_delivered_report_is_written_on_the_order() {
		$order = $this->order();

		Quicksms_Woo_Reports::on_report( $this->report() );

		$this->assertSame( array( 'QuickSMS: the message to 94771234567 was delivered.' ), $order->notes );
		$this->assertSame( 'delivered', $order->get_meta( '_quicksms_report_customer_completed' ) );
	}

	public function test_a_failed_report_says_why() {
		$order = $this->order();

		Quicksms_Woo_Reports::on_report( $this->report( array( 'status' => 'failed', 'error_code' => 'handset_unreachable' ) ) );

		$this->assertSame( array( 'QuickSMS: the message to 94771234567 was NOT delivered (handset_unreachable).' ), $order->notes );
	}

	public function test_a_repeated_report_is_noted_once() {
		$order = $this->order();

		Quicksms_Woo_Reports::on_report( $this->report() );
		Quicksms_Woo_Reports::on_report( $this->report() );

		$this->assertCount( 1, $order->notes );
	}

	public function test_reports_that_do_not_belong_to_an_order_message_are_ignored() {
		$order = $this->order();

		Quicksms_Woo_Reports::on_report( $this->report( array( 'client_reference' => '' ) ) );
		Quicksms_Woo_Reports::on_report( $this->report( array( 'client_reference' => 'booking-7' ) ) );
		Quicksms_Woo_Reports::on_report( $this->report( array( 'client_reference' => 'wc-99-c-completed' ) ) );
		Quicksms_Woo_Reports::on_report( $this->report( array( 'id' => '01JOTHER' ) ) );
		Quicksms_Woo_Reports::on_report( $this->report( array( 'status' => 'sent' ) ) );

		$this->assertSame( array(), $order->notes );
	}

	public function test_an_owner_alert_report_is_noted_under_its_own_flag() {
		$order                                    = $this->order( null );
		$order->meta['_quicksms_sent_admin_new'] = '01JABC';

		Quicksms_Woo_Reports::on_report( $this->report( array( 'client_reference' => 'wc-42-a-new' ) ) );

		$this->assertCount( 1, $order->notes );
		$this->assertSame( 'delivered', $order->get_meta( '_quicksms_report_admin_new' ) );
	}

	public function test_a_report_that_beats_the_orders_own_bookkeeping_is_still_noted() {
		$order = $this->order( null );

		Quicksms_Woo_Reports::on_report( $this->report() );

		$this->assertCount( 1, $order->notes );
	}
}
