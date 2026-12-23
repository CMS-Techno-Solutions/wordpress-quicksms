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

	/** Written in the owner's own words afterwards; no field names, so it works for any form. */
	const DEFAULT_TEMPLATE = 'Thanks for contacting {site_name}. We received your message and will get back to you soon.';

	/**
	 * @param int $form_id The Contact Form 7 form.
	 * @return array{enabled: bool, field: string, template: string}
	 */
	public static function get( $form_id ) {
		$all = get_option( self::OPTION, array() );
		$row = is_array( $all ) && isset( $all[ (int) $form_id ] ) && is_array( $all[ (int) $form_id ] ) ? $all[ (int) $form_id ] : array();

		return array(
			'enabled'  => ! empty( $row['enabled'] ),
			'field'    => isset( $row['field'] ) && is_string( $row['field'] ) ? $row['field'] : '',
			'template' => isset( $row['template'] ) && is_string( $row['template'] ) && '' !== trim( $row['template'] ) ? $row['template'] : self::DEFAULT_TEMPLATE,
		);
	}

	/**
	 * Cleans what the form sent.
	 *
	 * @param mixed $input The posted values, by form id.
	 * @return array What to save.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$new   = array();

		foreach ( $input as $form_id => $row ) {
			if ( ! is_array( $row ) || (int) $form_id <= 0 ) {
				continue;
			}

			$field    = isset( $row['field'] ) ? trim( sanitize_text_field( (string) $row['field'] ) ) : '';
			$template = isset( $row['template'] ) ? trim( sanitize_textarea_field( (string) $row['template'] ) ) : '';

			$new[ (int) $form_id ] = array(
				'enabled'  => ! empty( $row['enabled'] ),
				// A form field name: letters, digits, dash and underscore.
				'field'    => preg_match( '/^[A-Za-z0-9_-]{1,60}$/', $field ) ? $field : '',
				'template' => '' === $template ? self::DEFAULT_TEMPLATE : mb_substr( $template, 0, self::MAX_TEMPLATE ),
			);
		}

		return $new;
	}
}
