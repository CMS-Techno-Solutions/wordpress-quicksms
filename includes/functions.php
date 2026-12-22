<?php
/**
 * The functions other plugins and themes call.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/** Is there an API key and a sender ID to send with? */
function quicksms_is_configured() {
	$settings = Quicksms_Settings::get();

	return '' !== $settings['key'] && '' !== $settings['sender_id'];
}

/** The client, made from the settings. */
function quicksms_client() {
	$client = new Quicksms_Client( Quicksms_Settings::get() );

	/**
	 * Replace the client, for example in tests.
	 *
	 * @param Quicksms_Client $client The client.
	 */
	return apply_filters( 'quicksms_client', $client );
}

/**
 * Send an SMS.
 *
 *     $result = quicksms_send( '0771234567', 'Your booking is confirmed.', array( 'reference' => 'booking-' . $id ) );
 *     if ( is_wp_error( $result ) ) { error_log( $result->get_error_code() ); }
 *
 * @param string|string[] $to      One phone number, or a list of up to 100. Sri Lankan numbers can be written 0771234567.
 * @param string          $message The text.
 * @param array           $args    Optional: sender_id (another approved sender ID), reference (your own id, at most 64
 *                                 characters; sending the same one twice never sends or charges twice).
 * @return array|WP_Error For one number, the message (id, to, status, segments, cost, ...). For a list, an array with
 *                        'sent' and 'rejected'. A WP_Error holds QuickSMS's error code, e.g. insufficient_credits.
 */
function quicksms_send( $to, $message, $args = array() ) {
	$sender_id = isset( $args['sender_id'] ) ? (string) $args['sender_id'] : null;
	$reference = isset( $args['reference'] ) ? (string) $args['reference'] : null;

	try {
		if ( is_array( $to ) ) {
			return quicksms_client()->send_many( array_map( 'strval', $to ), (string) $message, $sender_id, $reference );
		}

		return quicksms_client()->send( (string) $to, (string) $message, $sender_id, $reference );
	} catch ( Quicksms_Exception $e ) {
		$error = new WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status, 'temporary' => $e->is_temporary() ) );

		/**
		 * A send failed.
		 *
		 * @param WP_Error        $error   The error; its code is QuickSMS's error code.
		 * @param string|string[] $to      The number or numbers.
		 * @param string          $message The text.
		 */
		do_action( 'quicksms_send_failed', $error, $to, $message );

		return $error;
	}
}

/**
 * The credits left (one credit is Rs 0.01).
 *
 * @return int|WP_Error
 */
function quicksms_balance() {
	try {
		return quicksms_client()->balance();
	} catch ( Quicksms_Exception $e ) {
		return new WP_Error( $e->error_code, $e->getMessage(), array( 'status' => $e->status ) );
	}
}
