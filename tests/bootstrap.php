<?php
/**
 * Stand-ins for the few WordPress functions the plugin's code uses, so its logic is tested without WordPress.
 * The real thing is checked by activating the plugin in WordPress (see README, "Testing").
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'QUICKSMS_FILE', dirname( __DIR__ ) . '/quicksms.php' );

class WP_Error {
	public $code;
	public $message;
	public $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

$GLOBALS['quicksms_test'] = array(
	'options' => array(),
	'actions' => array(),
	'filters' => array(),
);

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['quicksms_test']['options'] ) ? $GLOBALS['quicksms_test']['options'][ $name ] : $default;
}

function apply_filters( $name, $value ) {
	return isset( $GLOBALS['quicksms_test']['filters'][ $name ] ) ? call_user_func( $GLOBALS['quicksms_test']['filters'][ $name ], $value ) : $value;
}

function do_action( $name ) {
	$GLOBALS['quicksms_test']['actions'][] = array_merge( array( $name ), array_slice( func_get_args(), 1 ) );
}

function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}

function esc_url_raw( $url ) {
	return preg_match( '#^https?://#i', $url ) ? filter_var( $url, FILTER_SANITIZE_URL ) : '';
}

function wp_parse_url( $url ) {
	return parse_url( $url );
}

require_once dirname( __DIR__ ) . '/includes/class-quicksms-signature.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-exception.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-client.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-settings.php';
require_once dirname( __DIR__ ) . '/includes/functions.php';
