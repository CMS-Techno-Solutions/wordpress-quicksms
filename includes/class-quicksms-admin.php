<?php
/**
 * The QuickSMS settings page: keys, a test send and a balance check.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings > QuickSMS. Only people who may manage options see it, and every action checks a nonce.
 */
final class Quicksms_Admin {

	const PAGE = 'quicksms';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_quicksms_test_send', array( __CLASS__, 'test_send' ) );
		add_action( 'admin_post_quicksms_check_balance', array( __CLASS__, 'check_balance' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( QUICKSMS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		add_options_page( __( 'QuickSMS', 'quicksms' ), __( 'QuickSMS', 'quicksms' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting(
			'quicksms',
			Quicksms_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Quicksms_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * @param string[] $links The plugin's links on the Plugins page.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'quicksms' ) . '</a>' );

		return $links;
	}

	/** Sends the test message from the settings page. */
	public static function test_send() {
		self::guard( 'quicksms_test_send' );

		$to      = isset( $_POST['quicksms_test_to'] ) ? sanitize_text_field( wp_unslash( $_POST['quicksms_test_to'] ) ) : '';
		$message = isset( $_POST['quicksms_test_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['quicksms_test_message'] ) ) : '';

		if ( '' === $to || '' === $message ) {
			self::back( 'error', __( 'Enter a phone number and a message.', 'quicksms' ) );
		}

		$result = quicksms_send( $to, $message );

		if ( is_wp_error( $result ) ) {
			/* translators: 1: QuickSMS's explanation, 2: its error code. */
			self::back( 'error', sprintf( __( 'Not sent: %1$s (%2$s)', 'quicksms' ), $result->get_error_message(), $result->get_error_code() ) );
		}

		/* translators: 1: the message status, 2: the number of SMS parts, 3: the cost in credits. */
		self::back( 'success', sprintf( __( 'Sent. Status: %1$s, %2$d SMS part(s), %3$d credits.', 'quicksms' ), isset( $result['status'] ) ? $result['status'] : '', isset( $result['segments'] ) ? (int) $result['segments'] : 1, isset( $result['cost'] ) ? (int) $result['cost'] : 0 ) );
	}

	/** Reads the balance, to show the key works. */
	public static function check_balance() {
		self::guard( 'quicksms_check_balance' );

		$balance = quicksms_balance();

		if ( is_wp_error( $balance ) ) {
			/* translators: 1: QuickSMS's explanation, 2: its error code. */
			self::back( 'error', sprintf( __( 'Could not read the balance: %1$s (%2$s)', 'quicksms' ), $balance->get_error_message(), $balance->get_error_code() ) );
		}

		/* translators: 1: credits, 2: the same in rupees. */
		self::back( 'success', sprintf( __( 'The key works. Balance: %1$s credits (Rs %2$s).', 'quicksms' ), number_format_i18n( $balance ), number_format_i18n( $balance / 100, 2 ) ) );
	}

	/**
	 * Stops anyone who may not manage options, or who came without the form's nonce.
	 *
	 * @param string $action The nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'quicksms' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $action );
	}

	/**
	 * Goes back to the settings page with a message to show once.
	 *
	 * @param string $type    success or error.
	 * @param string $message The words.
	 */
	private static function back( $type, $message ) {
		set_transient( 'quicksms_notice_' . get_current_user_id(), array( $type, $message ), 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * One input of the settings form. A secret is never printed back: the field stays empty and says one is saved.
	 *
	 * @param string $name   The setting.
	 * @param string $label  The label.
	 * @param string $help   Help under the field.
	 * @param bool   $secret Is it a secret?
	 */
	private static function field( $name, $label, $help, $secret = false ) {
		$settings = Quicksms_Settings::get();
		$fixed    = Quicksms_Settings::is_constant( $name );
		$id       = 'quicksms-' . $name;
		$saved    = '' !== $settings[ $name ];
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( $fixed ) : ?>
					<p><code><?php echo esc_html( Quicksms_Settings::CONSTANTS[ $name ] ); ?></code> <?php esc_html_e( 'is set in wp-config.php, so it is not changed here.', 'quicksms' ); ?></p>
				<?php else : ?>
					<input
						type="<?php echo $secret ? 'password' : 'text'; ?>"
						id="<?php echo esc_attr( $id ); ?>"
						name="<?php echo esc_attr( Quicksms_Settings::OPTION . '[' . $name . ']' ); ?>"
						value="<?php echo $secret ? '' : esc_attr( $settings[ $name ] ); ?>"
						class="regular-text"
						autocomplete="off"
						<?php echo $secret && $saved ? 'placeholder="' . esc_attr__( 'Saved. Leave empty to keep it.', 'quicksms' ) . '"' : ''; ?>
					/>
				<?php endif; ?>
				<p class="description"><?php echo esc_html( $help ); ?></p>
			</td>
		</tr>
		<?php
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$notice = get_transient( 'quicksms_notice_' . get_current_user_id() );
		delete_transient( 'quicksms_notice_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'QuickSMS', 'quicksms' ); ?></h1>

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo 'success' === $notice[0] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>

			<p>
				<?php esc_html_e( 'Send SMS from WordPress through QuickSMS. Create an API key in your QuickSMS dashboard under Developers, and an approved sender ID under Sender IDs.', 'quicksms' ); ?>
			</p>

			<form action="options.php" method="post">
				<?php settings_fields( 'quicksms' ); ?>
				<table class="form-table" role="presentation">
					<?php
					self::field( 'key', __( 'API key', 'quicksms' ), __( 'The key you made in the QuickSMS dashboard. It is shown there only once.', 'quicksms' ), true );
					self::field( 'signing_secret', __( 'Signing secret', 'quicksms' ), __( 'Only for a key made with "Require signed requests". Leave empty otherwise.', 'quicksms' ), true );
					self::field( 'webhook_secret', __( 'Delivery report secret', 'quicksms' ), __( 'Only to receive delivery reports (see below). The signing secret shown in QuickSMS under Developers, Delivery webhook.', 'quicksms' ), true );
					self::field( 'sender_id', __( 'Sender ID', 'quicksms' ), __( 'The name people see the message come from. It must be approved in your QuickSMS account.', 'quicksms' ) );
					self::field( 'url', __( 'QuickSMS address', 'quicksms' ), __( 'Leave as it is unless we told you otherwise.', 'quicksms' ) );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Remove saved keys', 'quicksms' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Quicksms_Settings::OPTION ); ?>[clear_secrets]" value="1" /> <?php esc_html_e( 'Delete the saved API key and secrets when I save', 'quicksms' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php if ( quicksms_is_configured() ) : ?>
				<hr />
				<h2><?php esc_html_e( 'Check the connection', 'quicksms' ); ?></h2>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="quicksms_check_balance" />
					<?php wp_nonce_field( 'quicksms_check_balance' ); ?>
					<?php submit_button( __( 'Check the balance', 'quicksms' ), 'secondary', 'submit', false ); ?>
				</form>

				<h2><?php esc_html_e( 'Send a test message', 'quicksms' ); ?></h2>
				<p><?php esc_html_e( 'This sends a real SMS and uses credits.', 'quicksms' ); ?></p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="quicksms_test_send" />
					<?php wp_nonce_field( 'quicksms_test_send' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="quicksms-test-to"><?php esc_html_e( 'Phone number', 'quicksms' ); ?></label></th>
							<td><input type="text" id="quicksms-test-to" name="quicksms_test_to" class="regular-text" placeholder="0771234567" required /></td>
						</tr>
						<tr>
							<th scope="row"><label for="quicksms-test-message"><?php esc_html_e( 'Message', 'quicksms' ); ?></label></th>
							<td><textarea id="quicksms-test-message" name="quicksms_test_message" rows="3" class="large-text" required></textarea></td>
						</tr>
					</table>
					<?php submit_button( __( 'Send the test message', 'quicksms' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>

			<hr />
			<h2><?php esc_html_e( 'Delivery reports', 'quicksms' ); ?></h2>
			<?php $last = get_option( Quicksms_Webhook::LAST_REPORT ); ?>
			<p><?php esc_html_e( 'QuickSMS can tell this site when a message is delivered or fails. With WooCommerce, the result is written on the order.', 'quicksms' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'In QuickSMS, open Developers, Delivery webhook, and paste this address. Our team approves a new address, usually within a working day. It needs a site with https.', 'quicksms' ); ?></li>
				<li><?php esc_html_e( 'Copy the signing secret shown there into "Delivery report secret" above and save.', 'quicksms' ); ?></li>
			</ol>
			<p><input type="text" readonly class="large-text code" value="<?php echo esc_attr( Quicksms_Webhook::url() ); ?>" onfocus="this.select()" aria-label="<?php esc_attr_e( 'Delivery report address', 'quicksms' ); ?>" /></p>
			<p class="description"><?php esc_html_e( 'An account has one delivery address. If another app already uses it, do not replace it; this site would then get that app\'s reports and the other app would stop getting its own.', 'quicksms' ); ?></p>
			<p>
				<?php
				if ( is_array( $last ) && ! empty( $last['time'] ) ) {
					/* translators: 1: how long ago, 2: the status. */
					printf( esc_html__( 'Last report received: %1$s ago (%2$s).', 'quicksms' ), esc_html( human_time_diff( (int) $last['time'] ) ), esc_html( isset( $last['status'] ) ? $last['status'] : '' ) );
				} else {
					esc_html_e( 'No report received yet.', 'quicksms' );
				}
				?>
			</p>

			<?php
			/**
			 * Other parts of the plugin (WooCommerce) add their settings here.
			 */
			do_action( 'quicksms_settings_page_after' );
			?>

			<hr />
			<h2><?php esc_html_e( 'For developers', 'quicksms' ); ?></h2>
			<p><?php esc_html_e( 'Other plugins and themes can send a message with:', 'quicksms' ); ?></p>
			<pre><code>$result = quicksms_send( '0771234567', 'Your booking is confirmed.', array( 'reference' => 'booking-' . $id ) );
if ( is_wp_error( $result ) ) {
	error_log( $result->get_error_code() );
}</code></pre>
			<p>
				<?php
				printf(
					/* translators: %s: the action's name. */
					esc_html__( 'Or fire the action %s.', 'quicksms' ),
					'<code>do_action( \'quicksms_send_sms\', $to, $message )</code>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
