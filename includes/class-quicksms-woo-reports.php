<?php
/**
 * Delivery reports on WooCommerce orders.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes "delivered" or "not delivered" on the order a message was sent for.
 *
 * Order messages are sent with the reference `wc-<order id>-<c for customer or a for you>-<status>`, and the order remembers
 * the message id (see Quicksms_Woo), so a report finds its order without any guessing.
 */
final class Quicksms_Woo_Reports {

	public static function init() {
		add_action( 'quicksms_delivery_report', array( __CLASS__, 'on_report' ) );
	}

	/**
	 * @param array $report The report (see Quicksms_Webhook::receive).
	 */
	public static function on_report( $report ) {
		if ( ! is_array( $report ) || ! in_array( $report['status'], array( 'delivered', 'failed' ), true ) ) {
			return;
		}

		if ( ! preg_match( '/^wc-(\d+)-([ca])-([a-z0-9-]+)$/', $report['client_reference'], $match ) ) {
			return;
		}

		$order = wc_get_order( (int) $match[1] );

		if ( ! $order ) {
			return;
		}

		$kind   = 'a' === $match[2] ? 'admin' : 'customer';
		$status = $match[3];
		$sent   = (string) $order->get_meta( '_quicksms_sent_' . $kind . '_' . $status );

		// A report for some other message than the one this order sent is not ours to note.
		if ( '' !== $sent && '1' !== $sent && $sent !== $report['id'] ) {
			return;
		}

		$flag = '_quicksms_report_' . $kind . '_' . $status;

		// QuickSMS repeats a report until it gets an answer; note each result once.
		if ( $report['status'] === (string) $order->get_meta( $flag ) ) {
			return;
		}

		$order->update_meta_data( $flag, $report['status'] );
		$order->save();

		if ( 'delivered' === $report['status'] ) {
			/* translators: %s: phone number. */
			$order->add_order_note( sprintf( __( 'QuickSMS: the message to %s was delivered.', 'quicksms' ), $report['to'] ) );
		} else {
			/* translators: 1: phone number, 2: QuickSMS's error code. */
			$order->add_order_note( sprintf( __( 'QuickSMS: the message to %1$s was NOT delivered (%2$s).', 'quicksms' ), $report['to'], '' !== $report['error_code'] ? $report['error_code'] : 'unknown' ) );
		}

		/**
		 * A delivery report was noted on an order.
		 *
		 * @param WC_Order $order  The order.
		 * @param array    $report The report.
		 * @param string   $kind   customer or admin.
		 * @param string   $status The order status the message was sent for.
		 */
		do_action( 'quicksms_woo_delivery_report', $order, $report, $kind, $status );
	}
}
