<?php
/**
 * WPForms.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * A form plugin for form messages: WPForms (Lite or Pro). WPForms fields have numbers, not names, so a field is written
 * [field-3] for field number 3; the settings page shows each form's fields with their numbers.
 */
final class Quicksms_Forms_Wpforms {

	const SLUG = 'wpf';

	public static function label() {
		return 'WPForms';
	}

	public static function active() {
		return defined( 'WPFORMS_VERSION' );
	}

	public static function init() {
		add_action( 'wpforms_process_complete', array( __CLASS__, 'process_complete' ), 10, 4 );
	}

	/**
	 * WPForms accepted a form (after its spam checks).
	 *
	 * @param array $fields    The submitted fields, by field number.
	 * @param array $entry     The raw entry.
	 * @param array $form_data The form's definition.
	 */
	public static function process_complete( $fields, $entry, $form_data ) {
		if ( ! is_array( $fields ) || ! is_array( $form_data ) || empty( $form_data['id'] ) ) {
			return;
		}

		$posted = array();

		foreach ( $fields as $id => $field ) {
			if ( isset( $field['value'] ) && ( is_scalar( $field['value'] ) || is_array( $field['value'] ) ) ) {
				$posted[ 'field-' . (int) $id ] = $field['value'];
			}
		}

		$title = isset( $form_data['settings']['form_title'] ) ? (string) $form_data['settings']['form_title'] : '';

		Quicksms_Forms::handle( self::SLUG, (int) $form_data['id'], $title, $posted );
	}

	/**
	 * The forms and their fields, for the settings page.
	 *
	 * @return array<int, array{id: int, title: string, fields: array<string, array{label: string, type: string}>}>
	 */
	public static function forms() {
		$out   = array();
		$posts = get_posts( array( 'post_type' => 'wpforms', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'ID', 'order' => 'ASC' ) );

		foreach ( $posts as $post ) {
			$data   = function_exists( 'wpforms_decode' ) ? wpforms_decode( $post->post_content ) : json_decode( $post->post_content, true );
			$fields = array();

			if ( is_array( $data ) && ! empty( $data['fields'] ) && is_array( $data['fields'] ) ) {
				foreach ( $data['fields'] as $id => $field ) {
					$type = isset( $field['type'] ) ? (string) $field['type'] : '';

					if ( in_array( $type, array( 'phone', 'text', 'number' ), true ) ) {
						$label = isset( $field['label'] ) && '' !== $field['label'] ? (string) $field['label'] : __( '(no label)', 'quicksms' );

						$fields[ 'field-' . (int) $id ] = array( 'label' => $label, 'type' => $type );
					}
				}
			}

			$out[] = array( 'id' => (int) $post->ID, 'title' => get_the_title( $post ), 'fields' => $fields );
		}

		return $out;
	}

	/** What the owner can put in a message, as a hint on the settings page. */
	public static function placeholder_hint() {
		return __( 'In the text, [field-3] is replaced with what the visitor typed in field number 3 of the form (shortened, without links), and you can also use {site_name} and {form_title}. A form\'s field numbers are shown in the form builder.', 'quicksms' );
	}
}
