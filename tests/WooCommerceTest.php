<?php
use PHPUnit\Framework\TestCase;

/** A stand-in for WC_Order with the few methods the plugin reads. */
class Fake_Order {
	public $id;
	public $phone;
	public $first = 'Nimal';
	public $last  = 'Perera';
	public $notes = array();
	public $meta  = array();
	public $total = '<span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">Rs</span>&nbsp;1,500.00</bdi></span>';
	public $status = 'processing';

	public function __construct( $id, $phone = '0771234567' ) {
		$this->id    = $id;
		$this->phone = $phone;
	}

	public function get_billing_phone() {
		return $this->phone;
	}

	public function get_billing_first_name() {
		return $this->first;
	}

	public function get_billing_last_name() {
		return $this->last;
	}

	public function get_order_number() {
		return (string) $this->id;
	}

	public function get_formatted_order_total() {
		return $this->total;
	}

	public function get_currency() {
		return 'LKR';
	}

	public function get_total() {
		return '1500.00';
	}

	public function get_status() {
		return $this->status;
	}

	public function get_meta( $key ) {
		return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
	}

	public function update_meta_data( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	public function save() {}

	public function add_order_note( $note ) {
		$this->notes[] = $note;
	}
}

class WooCommerceTest extends TestCase {

	/** @var array Every request the client made. */
	private $requests = array();

	protected function setUp(): void {
		$GLOBALS['quicksms_test'] = array( 'options' => array(), 'actions' => array(), 'filters' => array(), 'scheduled' => array(), 'orders' => array() );
		$this->requests           = array();
	}

	/** Makes the plugin configured, with QuickSMS answering as given: [status, body] per request. */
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

	private function order( $id = 42, $phone = '0771234567' ) {
		$order                                    = new Fake_Order( $id, $phone );
		$GLOBALS['quicksms_test']['orders'][ $id ] = $order;

		return $order;
	}

	private function turn_on( array $statuses, array $extra = array() ) {
		$rows = array();

		foreach ( $statuses as $status ) {
			$rows[ $status ] = array( 'enabled' => '1', 'template' => '' );
		}

		$GLOBALS['quicksms_test']['options'][ Quicksms_Woo_Settings::OPTION ] = Quicksms_Woo_Settings::sanitize( array_merge( array( 'statuses' => $rows ), $extra ) );
	}

	private static function sent( $text = 'queued' ) {
		return array( 201, array( 'data' => array( array( 'id' => '01J', 'status' => $text ) ) ) );
	}

	// ---- the template ----

	public function test_a_template_is_filled_and_an_unknown_word_is_left_as_typed() {
		$this->assertSame(
			'Hi Nimal, order #42 ({typo}).',
			Quicksms_Woo_Template::render( 'Hi {first_name},  order #{order_number} ({typo}).', array( 'first_name' => 'Nimal', 'order_number' => '42' ) )
		);
	}

	public function test_the_values_come_from_the_order_cleaned_and_in_plain_text() {
		$order        = $this->order();
		$order->first = "Nimal\nhttp://evil.example/x " . str_repeat( 'a', 60 );
		$values       = Quicksms_Woo::values( $order );

		$this->assertSame( 'LKR 1,500.00', $values['order_total'] );
		$this->assertSame( '42', $values['order_number'] );
		$this->assertDoesNotMatchRegularExpression( '/[^\x20-\x7E]/', $values['order_total'], 'The total is plain ASCII, so the message stays a basic SMS.' );
		$this->assertSame( 'Lanka Shop', $values['site_name'] );
		$this->assertSame( 'Processing', $values['status'] );
		$this->assertStringNotContainsString( "\n", $values['first_name'] );
		$this->assertLessThanOrEqual( 30, mb_strlen( $values['first_name'] ) );
	}

	public function test_a_shop_can_change_or_add_values_with_the_filter() {
		$order = $this->order();
		$GLOBALS['quicksms_test']['filters']['quicksms_woo_values'] = function ( $values ) {
			$values['my_word'] = 'hello';

			return $values;
		};

		$this->assertSame( 'hello', Quicksms_Woo::values( $order )['my_word'] );
	}

	// ---- the settings ----

	public function test_nothing_is_on_until_the_owner_turns_it_on_and_an_empty_text_gets_the_starting_one() {
		$settings = Quicksms_Woo_Settings::get();

		foreach ( $settings['statuses'] as $row ) {
			$this->assertFalse( $row['enabled'] );
			$this->assertNotSame( '', $row['template'] );
		}

		$clean = Quicksms_Woo_Settings::sanitize(
			array(
				'statuses'    => array( 'completed' => array( 'enabled' => '1', 'template' => '   ' ), 'bogus' => array( 'enabled' => '1' ) ),
				'admin_phone' => ' 0771234567 ',
			)
		);

		$this->assertTrue( $clean['statuses']['completed']['enabled'] );
		$this->assertStringContainsString( '{order_number}', $clean['statuses']['completed']['template'] );
		$this->assertArrayNotHasKey( 'bogus', $clean['statuses'] );
		$this->assertSame( '0771234567', $clean['admin_phone'] );
		$this->assertFalse( $clean['admin_enabled'] );
	}

	public function test_a_long_template_is_cut() {
		$clean = Quicksms_Woo_Settings::sanitize( array( 'statuses' => array( 'completed' => array( 'template' => str_repeat( 'x', 2000 ) ) ) ) );

		$this->assertSame( Quicksms_Woo_Settings::MAX_TEMPLATE, mb_strlen( $clean['statuses']['completed']['template'] ) );
	}

	// ---- a status change ----

	public function test_a_status_the_owner_turned_on_queues_one_message_and_others_queue_nothing() {
		$this->quicksms_answers( array() );
		$this->turn_on( array( 'completed' ) );

		Quicksms_Woo::status_changed( 42, 'processing', 'cancelled', $this->order() );
		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );

		Quicksms_Woo::status_changed( 42, 'processing', 'completed', $this->order() );
		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$this->assertSame( array( 'quicksms_woo_send', array( 42, 'customer', 'completed', 1 ) ), array( $GLOBALS['quicksms_test']['scheduled'][0]['hook'], $GLOBALS['quicksms_test']['scheduled'][0]['args'] ) );
	}

	public function test_nothing_is_queued_when_the_plugin_has_no_key() {
		$this->turn_on( array( 'completed' ) );

		Quicksms_Woo::status_changed( 42, 'processing', 'completed', $this->order() );

		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );
	}

	public function test_the_owner_alert_is_queued_for_a_paid_or_held_order_only() {
		$this->quicksms_answers( array() );
		$this->turn_on( array(), array( 'admin_enabled' => '1', 'admin_phone' => '0711111111' ) );

		Quicksms_Woo::status_changed( 42, 'pending', 'processing', $this->order() );
		Quicksms_Woo::status_changed( 43, 'pending', 'cancelled', $this->order( 43 ) );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$this->assertSame( array( 42, 'admin', 'new', 1 ), $GLOBALS['quicksms_test']['scheduled'][0]['args'] );
	}

	// ---- the background send ----

	public function test_the_message_is_sent_with_the_filled_text_a_stable_reference_and_noted_on_the_order() {
		$this->quicksms_answers( array( self::sent() ) );
		$this->turn_on( array( 'completed' ) );
		$order = $this->order();

		Quicksms_Woo::send_queued( 42, 'customer', 'completed', 1 );

		$this->assertCount( 1, $this->requests );
		$this->assertSame( '0771234567', $this->requests[0]['to'] );
		$this->assertSame( 'Hi Nimal, your order #42 is complete. Thank you for shopping with Lanka Shop.', $this->requests[0]['body'] );
		$this->assertSame( 'wc-42-c-completed', $this->requests[0]['client_reference'] );
		$this->assertSame( '01J', $order->get_meta( '_quicksms_sent_customer_completed' ) );
		$this->assertStringContainsString( 'message sent to 0771234567', $order->notes[0] );
	}

	public function test_the_same_message_is_never_sent_twice_for_an_order() {
		$this->quicksms_answers( array( self::sent(), self::sent() ) );
		$this->turn_on( array( 'completed' ) );
		$this->order();

		Quicksms_Woo::send_queued( 42, 'customer', 'completed', 1 );
		Quicksms_Woo::send_queued( 42, 'customer', 'completed', 1 );

		$this->assertCount( 1, $this->requests );
	}

	public function test_an_order_without_a_phone_or_a_status_turned_off_sends_nothing() {
		$this->quicksms_answers( array( self::sent() ) );
		$this->turn_on( array( 'completed' ) );
		$this->order( 42, '  ' );
		$this->order( 43 );

		Quicksms_Woo::send_queued( 42, 'customer', 'completed', 1 );
		Quicksms_Woo::send_queued( 43, 'customer', 'cancelled', 1 );
		Quicksms_Woo::send_queued( 99, 'customer', 'completed', 1 );

		$this->assertSame( array(), $this->requests );
	}

	public function test_a_refusal_is_noted_on_the_order_and_not_tried_again() {
		$this->quicksms_answers( array( array( 402, array( 'error' => array( 'code' => 'insufficient_credits', 'message' => 'Not enough credits.' ) ) ) ) );
		$this->turn_on( array( 'completed' ) );
		$order = $this->order();

		Quicksms_Woo::send_queued( 42, 'customer', 'completed', 1 );

		$this->assertStringContainsString( 'was not sent: Not enough credits. (insufficient_credits)', $order->notes[0] );
		$this->assertSame( '', $order->get_meta( '_quicksms_sent_customer_completed' ) );
		$this->assertSame( array(), $GLOBALS['quicksms_test']['scheduled'] );
	}

	public function test_a_temporary_failure_is_tried_again_later_but_only_so_many_times() {
		$this->quicksms_answers( array( array( 503, array() ), array( 503, array() ) ) );
		$this->turn_on( array( 'completed' ) );
		$this->order();

		Quicksms_Woo::send_queued( 42, 'customer', 'completed', 1 );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'] );
		$this->assertSame( array( 42, 'customer', 'completed', 2 ), $GLOBALS['quicksms_test']['scheduled'][0]['args'] );

		Quicksms_Woo::send_queued( 42, 'customer', 'completed', Quicksms_Woo::MAX_TRIES );

		$this->assertCount( 1, $GLOBALS['quicksms_test']['scheduled'], 'The last try does not queue another.' );
	}

	public function test_the_owner_alert_goes_to_the_owner_number_with_its_own_text() {
		$this->quicksms_answers( array( self::sent() ) );
		$this->turn_on( array(), array( 'admin_enabled' => '1', 'admin_phone' => '0711111111' ) );
		$this->order();

		Quicksms_Woo::send_queued( 42, 'admin', 'new', 1 );

		$this->assertSame( '0711111111', $this->requests[0]['to'] );
		$this->assertSame( 'New order #42 (LKR 1,500.00) from Nimal Perera.', $this->requests[0]['body'] );
		$this->assertSame( 'wc-42-a-new', $this->requests[0]['client_reference'] );
	}
}
