<?php
/**
 * Messages for WooCommerce orders.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends the customer a text when an order reaches a status the shop owner turned on, and the owner a text for a new order.
 *
 * The send happens in the background (Action Scheduler when WooCommerce has it, WP-Cron otherwise), so checkout never waits
 * for the SMS. Every message has its own reference, so a repeat is never sent or charged twice.
 */
final class Quicksms_Woo {

	/** The background job's hook. */
	const HOOK = 'quicksms_woo_send';

	/** Most tries for one message when QuickSMS is busy or down. */
	const MAX_TRIES = 3;

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 20, 4 );
		add_action( self::HOOK, array( __CLASS__, 'send_queued' ), 10, 4 );
	}

	/**
	 * A status changed: queue what should be sent for it.
	 *
	 * @param int           $order_id The order.
	 * @param string        $from     The old status, without "wc-".
	 * @param string        $to       The new status, without "wc-".
	 * @param WC_Order|null $order    The order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		if ( ! quicksms_is_configured() ) {
			return;
		}

		$settings = Quicksms_Woo_Settings::get();

		if ( ! empty( $settings['statuses'][ $to ]['enabled'] ) ) {
			self::queue( $order_id, 'customer', $to );
		}

		if ( $settings['admin_enabled'] && '' !== $settings['admin_phone'] && in_array( $to, array( 'processing', 'on-hold' ), true ) ) {
			self::queue( $order_id, 'admin', 'new' );
		}
	}

	/**
	 * Runs the send later, outside the page that changed the order.
	 *
	 * @param int    $order_id The order.
	 * @param string $kind     customer or admin.
	 * @param string $status   The status that caused it (new for the owner's alert).
	 * @param int    $attempt  Which try this is.
	 * @param int    $delay    Seconds to wait.
	 */
	public static function queue( $order_id, $kind, $status, $attempt = 1, $delay = 0 ) {
		$args = array( (int) $order_id, (string) $kind, (string) $status, (int) $attempt );
		$when = time() + (int) $delay;

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $when, self::HOOK, $args, 'quicksms' );
		} else {
			wp_schedule_single_event( $when, self::HOOK, $args );
		}
	}

	/**
	 * The background job: builds the text and sends it, once.
	 *
	 * @param int    $order_id The order.
	 * @param string $kind     customer or admin.
	 * @param string $status   The status that caused it.
	 * @param int    $attempt  Which try this is.
	 */
	public static function send_queued( $order_id, $kind, $status, $attempt = 1 ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$flag = '_quicksms_sent_' . $kind . '_' . $status;

		if ( $order->get_meta( $flag ) ) {
			return;
		}

		$settings = Quicksms_Woo_Settings::get();

		if ( 'admin' === $kind ) {
			$phone    = $settings['admin_phone'];
			$template = Quicksms_Woo_Settings::admin_template();
			$enabled  = $settings['admin_enabled'] && '' !== $phone;
		} else {
			$phone    = (string) $order->get_billing_phone();
			$template = isset( $settings['statuses'][ $status ]['template'] ) ? $settings['statuses'][ $status ]['template'] : '';
			$enabled  = ! empty( $settings['statuses'][ $status ]['enabled'] ) && '' !== trim( $phone );
		}

		if ( ! $enabled || '' === $template ) {
			return;
		}

		$text   = Quicksms_Woo_Template::render( $template, self::values( $order ) );
		$result = quicksms_send( $phone, $text, array( 'reference' => 'wc-' . $order_id . '-' . substr( $kind, 0, 1 ) . '-' . $status ) );

		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				/* translators: 1: phone number, 2: QuickSMS's explanation, 3: its error code. */
				sprintf( __( 'QuickSMS: the message to %1$s was not sent: %2$s (%3$s)', 'quicksms' ), $phone, $result->get_error_message(), $result->get_error_code() )
			);

			$data = $result->get_error_data();

			if ( is_array( $data ) && ! empty( $data['temporary'] ) && $attempt < self::MAX_TRIES ) {
				self::queue( $order_id, $kind, $status, $attempt + 1, 120 * $attempt );
			}

			return;
		}

		$order->update_meta_data( $flag, isset( $result['id'] ) ? (string) $result['id'] : '1' );
		$order->save();
		$order->add_order_note(
			/* translators: 1: phone number, 2: the text that was sent. */
			sprintf( __( 'QuickSMS: message sent to %1$s: %2$s', 'quicksms' ), $phone, $text )
		);
	}

	/**
	 * The values a template can use, from an order. Names are cut and cleaned: they are typed by the customer.
	 *
	 * @param WC_Order $order The order.
	 * @return array<string, string>
	 */
	public static function values( $order ) {
		$clean = static function ( $text ) {
			return mb_substr( trim( preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', (string) $text ) ), 0, 30 );
		};

		$values = array(
			'order_number' => (string) $order->get_order_number(),
			'order_total'  => self::total_text( $order ),
			'first_name'   => $clean( $order->get_billing_first_name() ),
			'last_name'    => $clean( $order->get_billing_last_name() ),
			'status'       => (string) wc_get_order_status_name( $order->get_status() ),
			'site_name'    => $clean( get_bloginfo( 'name' ) ),
		);

		/**
		 * Change the values a message can use, or add your own ({my_word}) for the shop's templates.
		 *
		 * @param array<string,string> $values The values by placeholder name.
		 * @param WC_Order             $order  The order.
		 */
		return apply_filters( 'quicksms_woo_values', $values, $order );
	}

	/**
	 * The order total as plain text with the currency CODE ("LKR 1,500.00"), not WooCommerce's symbol. Some symbols (the Sri
	 * Lankan rupee's Sinhala "රු") are not in the basic SMS alphabet, and one such letter makes the whole message a Unicode
	 * message: 70 characters to a part instead of 160, so it costs more.
	 *
	 * @param WC_Order $order The order.
	 */
	private static function total_text( $order ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;

		return trim( $order->get_currency() . ' ' . number_format( (float) $order->get_total(), $decimals, '.', ',' ) );
	}
}
