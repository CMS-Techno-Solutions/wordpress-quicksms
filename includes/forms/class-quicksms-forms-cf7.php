<?php
/**
 * Contact Form 7.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * A form plugin for form messages: Contact Form 7. Fields are named by their tag name, like [your-phone].
 */
final class Quicksms_Forms_Cf7 {

	const SLUG = 'cf7';

	public static function label() {
		return 'Contact Form 7';
	}

	public static function active() {
		return defined( 'WPCF7_VERSION' );
	}

	public static function init() {
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'mail_sent' ) );
	}

	/**
	 * Contact Form 7 sent a form's mail (after its spam checks).
	 *
	 * @param WPCF7_ContactForm $form The form.
	 */
	public static function mail_sent( $form ) {
		if ( ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}

		$submission = WPCF7_Submission::get_instance();

		Quicksms_Forms::handle( self::SLUG, (int) $form->id(), $form->title(), $submission ? $submission->get_posted_data() : array() );
	}

	/**
	 * The forms and their fields, for the settings page.
	 *
	 * @return array<int, array{id: int, title: string, fields: array<string, array{label: string, type: string}>}>
	 */
	public static function forms() {
		$out = array();

		if ( ! class_exists( 'WPCF7_ContactForm' ) ) {
			return $out;
		}

		foreach ( WPCF7_ContactForm::find( array( 'posts_per_page' => 100 ) ) as $form ) {
			$fields = array();

			foreach ( $form->scan_form_tags() as $tag ) {
				if ( '' !== $tag->name && in_array( $tag->basetype, array( 'tel', 'text' ), true ) ) {
					$fields[ $tag->name ] = array( 'label' => $tag->name, 'type' => $tag->basetype );
				}
			}

			$out[] = array( 'id' => (int) $form->id(), 'title' => $form->title(), 'fields' => $fields );
		}

		return $out;
	}

	/** What the owner can put in a message, as a hint on the settings page. */
	public static function placeholder_hint() {
		return __( 'In the text, [field-name] is replaced with what the visitor typed in that field (shortened, without links), and you can also use {site_name} and {form_title}.', 'quicksms' );
	}
}
