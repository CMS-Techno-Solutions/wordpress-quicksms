<?php
/**
 * Settings for form messages (Contact Form 7).
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * For each form the shop owner turns on: which field holds the visitor's phone number, and what the text says.
 * Nothing is on until the owner turns a form on.
 */
final class Quicksms_Forms_Settings {

	const OPTION       = 'quicksms_forms';
	const MAX_TEMPLATE = 480;

	/**
	 * The starting text: no field names, so it works for any form. The owner writes their own afterwards.
	 *
	 * @return string
	 */
	public static function default_template() {
		/* translators: The starting text of a confirmation text message to a visitor. Keep the words in {curly braces} as they are. */
		return __( 'Thanks for contacting {site_name}. We received your message and will get back to you soon.', 'quicksms' );
	}

	/**
	 * The settings key of a form: the form plugin and the form's number, like cf7:7 or wpf:12.
	 *
	 * @param string $slug    The provider.
	 * @param int    $form_id The form.
	 */
	public static function key( $slug, $form_id ) {
		return $slug . ':' . (int) $form_id;
	}

	/**
	 * @param string $key The form's key (see key()).
	 * @return array{enabled: bool, field: string, template: string}
	 */
	public static function get( $key ) {
		$all = get_option( self::OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		$row = isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : array();

		// Version 0.4 saved Contact Form 7 forms under the plain form number.
		if ( array() === $row && 0 === strpos( $key, 'cf7:' ) ) {
			$old = (int) substr( $key, 4 );
			$row = isset( $all[ $old ] ) && is_array( $all[ $old ] ) ? $all[ $old ] : array();
		}

		return array(
			'enabled'  => ! empty( $row['enabled'] ),
			'field'    => isset( $row['field'] ) && is_string( $row['field'] ) ? $row['field'] : '',
			'template' => isset( $row['template'] ) && is_string( $row['template'] ) && '' !== trim( $row['template'] ) ? $row['template'] : self::default_template(),
		);
	}

	/**
	 * Cleans what the form sent.
	 *
	 * @param mixed $input The posted values, by form key.
	 * @return array What to save.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$new   = array();

		foreach ( $input as $key => $row ) {
			if ( ! is_array( $row ) || ! preg_match( '/^[a-z0-9]{2,10}:[1-9]\d*$/', (string) $key ) ) {
				continue;
			}

			$field    = isset( $row['field'] ) ? trim( sanitize_text_field( (string) $row['field'] ) ) : '';
			$template = isset( $row['template'] ) ? trim( sanitize_textarea_field( (string) $row['template'] ) ) : '';

			$new[ $key ] = array(
				'enabled'  => ! empty( $row['enabled'] ),
				// A form field key: letters, digits, dash and underscore.
				'field'    => preg_match( '/^[A-Za-z0-9_-]{1,60}$/', $field ) ? $field : '',
				'template' => '' === $template ? self::default_template() : mb_substr( $template, 0, self::MAX_TEMPLATE ),
			);
		}

		return $new;
	}
}
