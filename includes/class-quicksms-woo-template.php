<?php
/**
 * Fills a message template.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * "Hi {first_name}, order #{order_number} is complete." with the values put in. A word between braces that is not a known
 * placeholder is left as typed, so a mistake is visible in the test message and not silently dropped.
 */
final class Quicksms_Woo_Template {

	/**
	 * @param string               $template The text with {placeholders}.
	 * @param array<string,string> $values   The values, by placeholder name.
	 * @return string The finished text, with runs of spaces closed up.
	 */
	public static function render( $template, array $values ) {
		$text = preg_replace_callback(
			'/\{([a-z_]+)\}/',
			static function ( $match ) use ( $values ) {
				return array_key_exists( $match[1], $values ) ? (string) $values[ $match[1] ] : $match[0];
			},
			(string) $template
		);

		return trim( preg_replace( '/[ \t]{2,}/', ' ', $text ) );
	}
}
