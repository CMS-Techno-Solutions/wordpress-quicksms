<?php
/**
 * Plugin Name:       QuickSMS
 * Plugin URI:        https://github.com/CMS-Techno-Solutions/wordpress-quicksms
 * Description:       Send SMS from WordPress through QuickSMS (quicksms.lk): signed requests, a test-send page and a simple function other plugins and themes can call.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            CMS Techno Solutions
 * Author URI:        https://cmstechnosolutions.com
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       quicksms
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

define( 'QUICKSMS_VERSION', '0.1.0' );
define( 'QUICKSMS_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-quicksms-signature.php';
require_once __DIR__ . '/includes/class-quicksms-exception.php';
require_once __DIR__ . '/includes/class-quicksms-client.php';
require_once __DIR__ . '/includes/class-quicksms-settings.php';
require_once __DIR__ . '/includes/functions.php';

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
