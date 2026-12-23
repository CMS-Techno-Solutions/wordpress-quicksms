<?php
/**
 * Removes the saved settings when the plugin is deleted.
 *
 * @package QuickSMS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'quicksms_settings' );
delete_option( 'quicksms_woo' );
delete_option( 'quicksms_last_report' );
delete_option( 'quicksms_forms' );
delete_option( 'quicksms_form_log' );
