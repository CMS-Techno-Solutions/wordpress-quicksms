<?php
/**
 * The saved settings, and the constants that can replace them.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings live in one option. A value can instead be fixed in wp-config.php with a constant, which is the safer place for
 * the key: QUICKSMS_API_KEY, QUICKSMS_SIGNING_SECRET, QUICKSMS_WEBHOOK_SECRET, QUICKSMS_SENDER_ID, QUICKSMS_URL. A constant wins over the option.
 */
final class Quicksms_Settings {

	const OPTION      = 'quicksms_settings';
	const DEFAULT_URL = 'https://quicksms.lk';

	/** The setting name and the constant that can replace it. */
	const CONSTANTS = array(
		'key'            => 'QUICKSMS_API_KEY',
		'signing_secret' => 'QUICKSMS_SIGNING_SECRET',
		'sender_id'      => 'QUICKSMS_SENDER_ID',
		'url'            => 'QUICKSMS_URL',
		'webhook_secret' => 'QUICKSMS_WEBHOOK_SECRET',
	);

	/** Is this setting fixed in wp-config.php? */
	public static function is_constant( $name ) {
		return isset( self::CONSTANTS[ $name ] ) && defined( self::CONSTANTS[ $name ] ) && '' !== (string) constant( self::CONSTANTS[ $name ] );
	}

	/**
	 * Every setting, with the constants applied.
	 *
	 * @return array{url: string, key: string, signing_secret: string, webhook_secret: string, sender_id: string}
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$settings = array(
			'url'            => self::DEFAULT_URL,
			'key'            => '',
			'signing_secret' => '',
			'webhook_secret' => '',
			'sender_id'      => '',
		);

		foreach ( $settings as $name => $default ) {
			if ( self::is_constant( $name ) ) {
				$settings[ $name ] = (string) constant( self::CONSTANTS[ $name ] );
			} elseif ( isset( $saved[ $name ] ) && is_string( $saved[ $name ] ) && '' !== $saved[ $name ] ) {
				$settings[ $name ] = $saved[ $name ];
			}
		}

		return $settings;
	}

	/**
	 * Cleans what the settings form sent. A secret left blank keeps the one that is saved.
	 *
	 * @param mixed $input The posted values.
	 * @return array What to save.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = get_option( self::OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$clear = ! empty( $input['clear_secrets'] );
		$new   = array();

		foreach ( array( 'key', 'signing_secret', 'webhook_secret' ) as $name ) {
			$typed        = isset( $input[ $name ] ) ? trim( sanitize_text_field( (string) $input[ $name ] ) ) : '';
			$new[ $name ] = $clear ? '' : ( '' !== $typed ? $typed : ( isset( $old[ $name ] ) ? (string) $old[ $name ] : '' ) );
		}

		$new['sender_id'] = isset( $input['sender_id'] ) ? substr( trim( sanitize_text_field( (string) $input['sender_id'] ) ), 0, 20 ) : '';
		$new['url']       = self::clean_url( isset( $input['url'] ) ? (string) $input['url'] : '' );

		return $new;
	}

	/**
	 * The address of QuickSMS. Only https is accepted (http only for a local test server); anything else becomes the default.
	 *
	 * @param string $url The typed address.
	 */
	public static function clean_url( $url ) {
		$url   = esc_url_raw( trim( $url ) );
		$parts = '' === $url ? false : wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return self::DEFAULT_URL;
		}

		$local = in_array( $parts['host'], array( 'localhost', '127.0.0.1', '[::1]' ), true );

		if ( 'https' !== $parts['scheme'] && ! ( 'http' === $parts['scheme'] && $local ) ) {
			return self::DEFAULT_URL;
		}

		return rtrim( $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ), '/' );
	}
}
