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

class WP_REST_Request {
	public $body;
	public $headers;

	public function __construct( $body = '', $headers = array() ) {
		$this->body    = $body;
		$this->headers = $headers;
	}

	public function get_body() {
		return $this->body;
	}

	public function get_header( $name ) {
		foreach ( $this->headers as $key => $value ) {
			if ( strtolower( $key ) === strtolower( $name ) ) {
				return $value;
			}
		}

		return null;
	}
}

function get_transient( $key ) {
	return isset( $GLOBALS['quicksms_test']['transients'][ $key ] ) ? $GLOBALS['quicksms_test']['transients'][ $key ] : false;
}

function set_transient( $key, $value, $expiry = 0 ) {
	$GLOBALS['quicksms_test']['transients'][ $key ] = $value;

	return true;
}

/** A stand-in for Contact Form 7's submission: the test sets $GLOBALS['quicksms_test']['posted']. */
class WPCF7_Submission {
	public static function get_instance() {
		return isset( $GLOBALS['quicksms_test']['posted'] ) ? new self() : null;
	}

	public function get_posted_data() {
		return $GLOBALS['quicksms_test']['posted'];
	}
}

/** A stand-in for WPCF7_ContactForm. */
class Fake_Form {
	public $form_id;
	public $form_title;

	public function __construct( $id = 7, $title = 'Contact us' ) {
		$this->form_id    = $id;
		$this->form_title = $title;
	}

	public function id() {
		return $this->form_id;
	}

	public function title() {
		return $this->form_title;
	}
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['quicksms_test']['options'][ $name ] = $value;

	return true;
}

$GLOBALS['quicksms_test'] = array(
	'options'   => array(),
	'actions'   => array(),
	'filters'   => array(),
	'scheduled' => array(),
	'orders'    => array(),
);

function __( $text, $domain = '' ) {
	return $text;
}

function sanitize_textarea_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}

function wp_strip_all_tags( $value ) {
	return trim( strip_tags( (string) $value ) );
}

function get_bloginfo( $what = '' ) {
	return 'Lanka Shop';
}

function wp_schedule_single_event( $time, $hook, $args = array() ) {
	$GLOBALS['quicksms_test']['scheduled'][] = array( 'time' => $time, 'hook' => $hook, 'args' => $args );

	return true;
}

function wc_get_order( $id ) {
	return isset( $GLOBALS['quicksms_test']['orders'][ $id ] ) ? $GLOBALS['quicksms_test']['orders'][ $id ] : false;
}

function wc_get_order_status_name( $status ) {
	return ucfirst( $status );
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['quicksms_test']['options'] ) ? $GLOBALS['quicksms_test']['options'][ $name ] : $default;
}

function apply_filters( $name, $value ) {
	return isset( $GLOBALS['quicksms_test']['filters'][ $name ] ) ? call_user_func_array( $GLOBALS['quicksms_test']['filters'][ $name ], array_slice( func_get_args(), 1 ) ) : $value;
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
require_once dirname( __DIR__ ) . '/includes/class-quicksms-woo-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-woo-template.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-woo.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-webhook.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-woo-reports.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-forms-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-quicksms-forms.php';
require_once dirname( __DIR__ ) . '/includes/forms/class-quicksms-forms-cf7.php';
require_once dirname( __DIR__ ) . '/includes/forms/class-quicksms-forms-wpforms.php';
require_once __DIR__ . '/fake-order.php';
