<?php
/**
 * An error from QuickSMS, or from reaching it.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * The code is QuickSMS's own where it gave one (insufficient_credits, invalid_number, sender_not_approved, opted_out,
 * destination_not_allowed, promotional_unavailable, account_suspended, unauthenticated, bad_signature,
 * too_many_requests, invalid_recipients), otherwise one of this plugin's: not_configured, connection_failed,
 * invalid_request, not_found, gateway_error, http_error, unexpected_response.
 */
class Quicksms_Exception extends RuntimeException {

	/** @var string */
	public $error_code;

	/** @var int */
	public $status;

	/**
	 * @param string $error_code The code.
	 * @param string $message    What went wrong, in words.
	 * @param int    $status     The HTTP status, or 0.
	 */
	public function __construct( $error_code, $message, $status = 0 ) {
		parent::__construct( $message );
		$this->error_code = $error_code;
		$this->status     = (int) $status;
	}

	/** Could the same send work if tried again later? */
	public function is_temporary() {
		return in_array( $this->error_code, array( 'connection_failed', 'gateway_error', 'too_many_requests' ), true );
	}
}
