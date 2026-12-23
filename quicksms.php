<?php
/**
 * Plugin Name:       QuickSMS
 * Plugin URI:        https://github.com/CMS-Techno-Solutions/wordpress-quicksms
 * Description:       Send SMS from WordPress through QuickSMS (quicksms.lk): WooCommerce order messages, Contact Form 7 and WPForms confirmations, delivery reports, signed requests, a test-send page and a simple function other plugins and themes can call.
 * Version:           0.6.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            CMS Techno Solutions
 * Author URI:        https://cmstechnosolutions.com
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       quicksms
 * Domain Path:       /languages
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

define( 'QUICKSMS_VERSION', '0.6.1' );
define( 'QUICKSMS_FILE', __FILE__ );

// Sinhala and Tamil (and any other language put in /languages).
add_action(
	'init',
	static function () {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the Sinhala and Tamil files in /languages are not on translate.wordpress.org yet, so they are loaded from here.
		load_plugin_textdomain( 'quicksms', false, dirname( plugin_basename( QUICKSMS_FILE ) ) . '/languages' );
	}
);

require_once __DIR__ . '/includes/class-quicksms-signature.php';
require_once __DIR__ . '/includes/class-quicksms-exception.php';
require_once __DIR__ . '/includes/class-quicksms-client.php';
require_once __DIR__ . '/includes/class-quicksms-settings.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/class-quicksms-woo-template.php';
require_once __DIR__ . '/includes/class-quicksms-webhook.php';
Quicksms_Webhook::init();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-quicksms-admin.php';
	Quicksms_Admin::init();
}

add_action(
	'quicksms_send_sms',
	static function ( $to, $message, $args = array() ) {
		quicksms_send( $to, $message, is_array( $args ) ? $args : array() );
	},
	10,
	3
);

// WooCommerce order messages, only when WooCommerce is there.
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		require_once __DIR__ . '/includes/class-quicksms-woo-settings.php';
		require_once __DIR__ . '/includes/class-quicksms-woo-template.php';
		require_once __DIR__ . '/includes/class-quicksms-woo.php';
		Quicksms_Woo::init();

		require_once __DIR__ . '/includes/class-quicksms-woo-reports.php';
		Quicksms_Woo_Reports::init();

		if ( is_admin() ) {
			require_once __DIR__ . '/includes/class-quicksms-woo-admin.php';
			Quicksms_Woo_Admin::init();
		}
	},
	20
);

// Form messages, for each supported form plugin that is there (Contact Form 7, WPForms).
add_action(
	'plugins_loaded',
	static function () {
		require_once __DIR__ . '/includes/forms/class-quicksms-forms-cf7.php';
		require_once __DIR__ . '/includes/forms/class-quicksms-forms-wpforms.php';

		$providers = array_values( array_filter( array( 'Quicksms_Forms_Cf7', 'Quicksms_Forms_Wpforms' ), static function ( $class ) {
			return $class::active();
		} ) );

		if ( array() === $providers ) {
			return;
		}

		require_once __DIR__ . '/includes/class-quicksms-forms-settings.php';
		require_once __DIR__ . '/includes/class-quicksms-forms.php';
		Quicksms_Forms::init( $providers );

		if ( is_admin() ) {
			require_once __DIR__ . '/includes/class-quicksms-forms-admin.php';
			Quicksms_Forms_Admin::init();
		}
	},
	20
);

// Tell WooCommerce the plugin works with its high-performance order storage: it reads orders only through WooCommerce.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', QUICKSMS_FILE, true );
		}
	}
);
