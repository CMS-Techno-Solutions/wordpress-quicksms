<?php
/**
 * Text messages for form submissions, whichever form plugin the site uses.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * When a visitor sends a form the owner turned on, text the visitor a confirmation at the phone number they typed.
 * A form plugin is a "provider" (a small class in includes/forms/) that tells this class about each submission and lists
 * its forms for the settings page.
 *
 * A public form that sends SMS can be abused to spend credits or to text strangers, so it has limits: one message per number
 * and form every 10 minutes, and a cap on all form messages per hour (30, change it with the `quicksms_form_hourly_limit`
 * filter). Links typed into a field are removed from the text. The form plugins only report a submission as done after
 * their own spam checks (Akismet, reCAPTCHA, honeypot) have passed, and this runs only then.
 */
final class Quicksms_Forms {

	/** @var string[] The form plugins found on this site, as class names (see includes/forms/). */
	private static $providers = array();

	/** The background job's hook. */
	const HOOK = 'quicksms_form_send';

	const MAX_TRIES = 3;

	/** Seconds before the same number can get a message from the same form again. */
	const PER_NUMBER_PAUSE = 600;

	const DEFAULT_HOURLY_LIMIT = 30;

	const LOG = 'quicksms_form_log';

	/** How many recent messages the settings page remembers. */
	const LOG_SIZE = 20;

	/**
	 * Starts the given form plugin providers.
	 *
	 * @param string[] $providers Provider class names.
	 */
	public static function init( array $providers ) {
		self::$providers = $providers;

		foreach ( $providers as $provider ) {
			$provider::init();
		}

		add_action( self::HOOK, array( __CLASS__, 'send_queued' ), 10, 5 );
		add_action( 'quicksms_delivery_report', array( __CLASS__, 'on_report' ) );
	}

	/** @return string[] The provider class names. */
	public static function providers() {
		return self::$providers;
	}

	/**
	 * A form was sent (and the form plugin's own checks passed). Called by a provider.
	 *
	 * @param string $slug    The provider (cf7, wpf).
	 * @param int    $form_id The form.
	 * @param string $title   The form's title.
	 * @param array  $posted  What the visitor typed, by field key.
	 */
	public static function handle( $slug, $form_id, $title, array $posted ) {
		if ( ! quicksms_is_configured() ) {
			return;
		}

		$key      = Quicksms_Forms_Settings::key( $slug, $form_id );
		$settings = Quicksms_Forms_Settings::get( $key );

		if ( ! $settings['enabled'] || '' === $settings['field'] ) {
			return;
		}

		$phone = self::phone( isset( $posted[ $settings['field'] ] ) ? $posted[ $settings['field'] ] : '' );

		if ( '' === $phone || ! self::allowed( $key, $phone ) ) {
			return;
		}

		$text = self::render( $settings['template'], $posted, $title );
		$ref  = $slug . '-' . (int) $form_id . '-' . bin2hex( random_bytes( 6 ) );

		self::queue( $key, $phone, $text, $ref, 1, 0 );
	}

	/**
	 * The phone number from a field, or '' when it does not look like one. QuickSMS checks it properly; this only
	 * saves a call for an empty or obviously wrong value.
	 *
	 * @param mixed $value The posted value.
	 */
	public static function phone( $value ) {
		$value  = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		$value  = trim( preg_replace( '/[^\d+]/', '', $value ) );
		$digits = strlen( preg_replace( '/\D/', '', $value ) );

		return ( $digits >= 9 && $digits <= 15 ) ? $value : '';
	}

	/**
	 * Fills the template: [field-name] from the form, {site_name} and {form_title}.
	 *
	 * @param string $template The owner's text.
	 * @param array  $posted   The form's posted values.
	 * @param string $title    The form's title.
	 */
	public static function render( $template, array $posted, $title ) {
		$text = preg_replace_callback(
			'/\[([A-Za-z0-9_-]+)\]/',
			static function ( $match ) use ( $posted ) {
				return array_key_exists( $match[1], $posted ) ? Quicksms_Forms::clean_value( $posted[ $match[1] ] ) : $match[0];
			},
			(string) $template
		);

		return Quicksms_Woo_Template::render(
			$text,
			array(
				'site_name'  => self::clean_value( get_bloginfo( 'name' ) ),
				'form_title' => self::clean_value( $title ),
			)
		);
	}

	/**
	 * A visitor's words made safe for a text message: one line, no links, short.
	 *
	 * @param mixed $value The posted value.
	 */
	public static function clean_value( $value ) {
		$value = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
		$value = preg_replace( '~(?:https?://|ftp://|www\.)\S+~i', '', $value );
		$value = preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', $value );

		return mb_substr( trim( $value ), 0, 40 );
	}

	/**
	 * The limits. Counts the message when it passes.
	 *
	 * @param string $form_key The form (cf7:7).
	 * @param string $phone    The number.
	 */
	private static function allowed( $form_key, $phone ) {
		$key = 'quicksms_form_' . md5( $form_key . '|' . preg_replace( '/\D/', '', $phone ) );

		if ( get_transient( $key ) ) {
			return false;
		}

		$limit = (int) apply_filters( 'quicksms_form_hourly_limit', self::DEFAULT_HOURLY_LIMIT );
		$count = (int) get_transient( 'quicksms_form_hour' );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, 1, self::PER_NUMBER_PAUSE );
		set_transient( 'quicksms_form_hour', $count + 1, 3600 );

		return true;
	}

	/**
	 * Runs the send later, outside the visitor's page.
	 *
	 * @param string $form_key The form (cf7:7).
	 * @param string $phone    The number.
	 * @param string $text     The finished message.
	 * @param string $ref      The reference (the same on every try, so a retry can never send twice).
	 * @param int    $attempt  Which try this is.
	 * @param int    $delay    Seconds to wait.
	 */
	public static function queue( $form_key, $phone, $text, $ref, $attempt, $delay ) {
		$args = array( (string) $form_key, (string) $phone, (string) $text, (string) $ref, (int) $attempt );
		$when = time() + (int) $delay;

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $when, self::HOOK, $args, 'quicksms' );
		} else {
			wp_schedule_single_event( $when, self::HOOK, $args );
		}
	}

	/**
	 * The background job.
	 *
	 * @param string|int $form_key The form (cf7:7; a plain number is a Contact Form 7 job queued by version 0.4).
	 * @param string     $phone    The number.
	 * @param string     $text     The message.
	 * @param string     $ref      The reference.
	 * @param int        $attempt  Which try this is.
	 */
	public static function send_queued( $form_key, $phone, $text, $ref, $attempt = 1 ) {
		$form_key = is_numeric( $form_key ) ? 'cf7:' . (int) $form_key : (string) $form_key;

		$result = quicksms_send( $phone, $text, array( 'reference' => $ref ) );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();

			if ( is_array( $data ) && ! empty( $data['temporary'] ) && $attempt < self::MAX_TRIES ) {
				self::queue( $form_key, $phone, $text, $ref, $attempt + 1, 120 * $attempt );

				return;
			}

			self::log( $ref, $form_key, $phone, 'not sent', $result->get_error_code() );

			return;
		}

		self::log( $ref, $form_key, $phone, 'sent', '' );
	}

	/**
	 * A delivery report for a form message: update its line in the recent list.
	 *
	 * @param array $report The report.
	 */
	public static function on_report( $report ) {
		if ( ! is_array( $report ) || ! preg_match( '/^[a-z0-9]{2,10}-\d+-[a-f0-9]{12}$/', $report['client_reference'] ) || ! in_array( $report['status'], array( 'delivered', 'failed' ), true ) ) {
			return;
		}

		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();

		foreach ( $log as $i => $row ) {
			if ( isset( $row['ref'] ) && $row['ref'] === $report['client_reference'] ) {
				$log[ $i ]['status'] = 'delivered' === $report['status'] ? 'delivered' : 'not delivered';
				$log[ $i ]['code']   = 'failed' === $report['status'] ? $report['error_code'] : '';
				update_option( self::LOG, $log, false );

				return;
			}
		}
	}

	/**
	 * Adds a line to the recent list, newest first. The number is kept only as its last 3 digits.
	 *
	 * @param string $ref      The reference.
	 * @param string $form_key The form (cf7:7).
	 * @param string $phone    The number.
	 * @param string $status   sent or not sent.
	 * @param string $code     QuickSMS's error code, if any.
	 */
	private static function log( $ref, $form_key, $phone, $status, $code ) {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();

		array_unshift(
			$log,
			array(
				'ref'    => $ref,
				'time'   => time(),
				'form'   => (string) $form_key,
				'phone'  => '***' . substr( preg_replace( '/\D/', '', $phone ), -3 ),
				'status' => $status,
				'code'   => $code,
			)
		);

		update_option( self::LOG, array_slice( $log, 0, self::LOG_SIZE ), false );
	}
}
