<?php
/**
 * The WooCommerce part of the QuickSMS settings page.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings > QuickSMS > "WooCommerce order messages": which statuses send a text, and what it says.
 */
final class Quicksms_Woo_Admin {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'quicksms_settings_page_after', array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting(
			'quicksms_woo',
			Quicksms_Woo_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Quicksms_Woo_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = Quicksms_Woo_Settings::get();
		$name     = Quicksms_Woo_Settings::OPTION;
		?>
		<hr />
		<h2><?php esc_html_e( 'WooCommerce order messages', 'quicksms' ); ?></h2>
		<?php if ( ! quicksms_is_configured() ) : ?>
			<p><strong><?php esc_html_e( 'Add your API key and sender ID above first. Nothing is sent until they are saved.', 'quicksms' ); ?></strong></p>
		<?php endif; ?>
		<p>
			<?php esc_html_e( 'Text the customer when an order reaches a status you turn on. Messages go to the billing phone number and are sent in the background, so checkout is never slowed down. Each one is noted on the order.', 'quicksms' ); ?>
		</p>
		<p class="description">
			<?php
			echo esc_html__( 'You can use:', 'quicksms' ) . ' ';
			echo '<code>' . esc_html( implode( '</code> <code>', array_map( static function ( $p ) { return '{' . $p . '}'; }, Quicksms_Woo_Settings::PLACEHOLDERS ) ) ) . '</code>';
			?>
		</p>

		<form action="options.php" method="post">
			<?php settings_fields( 'quicksms_woo' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( Quicksms_Woo_Settings::statuses() as $status => $info ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $info['label'] ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name . '[statuses][' . $status . '][enabled]' ); ?>" value="1" <?php checked( $settings['statuses'][ $status ]['enabled'] ); ?> />
								<?php esc_html_e( 'Send a message', 'quicksms' ); ?>
							</label>
							<textarea
								name="<?php echo esc_attr( $name . '[statuses][' . $status . '][template]' ); ?>"
								rows="2"
								class="large-text"
								maxlength="<?php echo esc_attr( Quicksms_Woo_Settings::MAX_TEMPLATE ); ?>"
								aria-label="<?php echo esc_attr( $info['label'] ); ?>"
							><?php echo esc_textarea( $settings['statuses'][ $status ]['template'] ); ?></textarea>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'New order alert for you', 'quicksms' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name . '[admin_enabled]' ); ?>" value="1" <?php checked( $settings['admin_enabled'] ); ?> />
							<?php esc_html_e( 'Text me when a new order comes in', 'quicksms' ); ?>
						</label>
						<br />
						<input type="text" name="<?php echo esc_attr( $name . '[admin_phone]' ); ?>" value="<?php echo esc_attr( $settings['admin_phone'] ); ?>" class="regular-text" placeholder="0771234567" aria-label="<?php esc_attr_e( 'Your phone number', 'quicksms' ); ?>" />
						<p class="description"><?php esc_html_e( 'Sent once per order, when it is paid or put on hold.', 'quicksms' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save order messages', 'quicksms' ) ); ?>
		</form>
		<?php
	}
}
