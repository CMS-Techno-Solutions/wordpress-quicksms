<?php
/**
 * The WooCommerce message settings.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Which order statuses send a message to the customer, and what it says; plus an optional alert to the shop owner.
 */
final class Quicksms_Woo_Settings {

	const OPTION = 'quicksms_woo';

	/** Longest template we keep (about three SMS parts of Latin text). */
	const MAX_TEMPLATE = 480;

	/** The words people can put in a message, each written like {first_name}. */
	const PLACEHOLDERS = array( 'order_number', 'order_total', 'first_name', 'last_name', 'status', 'site_name' );

	/**
	 * The order statuses that can send a message, with a starting text for each. Nothing is on until the shop owner turns it on.
	 *
	 * @return array<string, array{label: string, template: string}>
	 */
	public static function statuses() {
		/* translators: The starting texts of the text messages to customers. Keep the words in {curly braces} as they are. */
		return array(
			'processing' => array(
				'label'    => __( 'Order received (processing)', 'quicksms' ),
				'template' => __( 'Hi {first_name}, we received your order #{order_number} ({order_total}). Thank you! - {site_name}', 'quicksms' ),
			),
			'on-hold'    => array(
				'label'    => __( 'On hold (waiting for payment)', 'quicksms' ),
				'template' => __( 'Hi {first_name}, your order #{order_number} is on hold until we receive your payment. - {site_name}', 'quicksms' ),
			),
			'completed'  => array(
				'label'    => __( 'Completed', 'quicksms' ),
				'template' => __( 'Hi {first_name}, your order #{order_number} is complete. Thank you for shopping with {site_name}.', 'quicksms' ),
			),
			'cancelled'  => array(
				'label'    => __( 'Cancelled', 'quicksms' ),
				'template' => __( 'Hi {first_name}, your order #{order_number} was cancelled. - {site_name}', 'quicksms' ),
			),
			'refunded'   => array(
				'label'    => __( 'Refunded', 'quicksms' ),
				'template' => __( 'Hi {first_name}, your order #{order_number} was refunded. - {site_name}', 'quicksms' ),
			),
			'failed'     => array(
				'label'    => __( 'Payment failed', 'quicksms' ),
				'template' => __( 'Hi {first_name}, the payment for order #{order_number} did not go through. Please try again. - {site_name}', 'quicksms' ),
			),
		);
	}

	/**
	 * What the shop owner gets for a new order.
	 *
	 * @return string
	 */
	public static function admin_template() {
		/* translators: A text message to the shop owner. Keep the words in {curly braces} as they are. */
		return __( 'New order #{order_number} ({order_total}) from {first_name} {last_name}.', 'quicksms' );
	}

	/**
	 * The saved settings with the defaults filled in.
	 *
	 * @return array{statuses: array<string, array{enabled: bool, template: string}>, admin_enabled: bool, admin_phone: string}
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array(
			'statuses'      => array(),
			'admin_enabled' => ! empty( $saved['admin_enabled'] ),
			'admin_phone'   => isset( $saved['admin_phone'] ) && is_string( $saved['admin_phone'] ) ? $saved['admin_phone'] : '',
		);

		foreach ( self::statuses() as $status => $info ) {
			$row                       = isset( $saved['statuses'][ $status ] ) && is_array( $saved['statuses'][ $status ] ) ? $saved['statuses'][ $status ] : array();
			$out['statuses'][ $status ] = array(
				'enabled'  => ! empty( $row['enabled'] ),
				'template' => isset( $row['template'] ) && is_string( $row['template'] ) && '' !== trim( $row['template'] ) ? $row['template'] : $info['template'],
			);
		}

		return $out;
	}

	/**
	 * Cleans what the form sent.
	 *
	 * @param mixed $input The posted values.
	 * @return array What to save.
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$new   = array(
			'statuses'      => array(),
			'admin_enabled' => ! empty( $input['admin_enabled'] ),
			'admin_phone'   => isset( $input['admin_phone'] ) ? substr( trim( sanitize_text_field( (string) $input['admin_phone'] ) ), 0, 20 ) : '',
		);

		foreach ( self::statuses() as $status => $info ) {
			$row      = isset( $input['statuses'][ $status ] ) && is_array( $input['statuses'][ $status ] ) ? $input['statuses'][ $status ] : array();
			$template = isset( $row['template'] ) ? trim( sanitize_textarea_field( (string) $row['template'] ) ) : '';

			$new['statuses'][ $status ] = array(
				'enabled'  => ! empty( $row['enabled'] ),
				'template' => '' === $template ? $info['template'] : mb_substr( $template, 0, self::MAX_TEMPLATE ),
			);
		}

		return $new;
	}
}
