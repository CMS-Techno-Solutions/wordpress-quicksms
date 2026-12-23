<?php
/**
 * The form messages part of the QuickSMS settings page.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings > QuickSMS > "Form messages": per form (of each form plugin found), turn the confirmation on, pick the phone field, write the text.
 */
final class Quicksms_Forms_Admin {

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'quicksms_settings_page_after', array( __CLASS__, 'render' ) );
	}

	public static function register() {
		register_setting(
			'quicksms_forms',
			Quicksms_Forms_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Quicksms_Forms_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$name = Quicksms_Forms_Settings::OPTION;
		?>
		<hr />
		<h2><?php esc_html_e( 'Form messages', 'quicksms' ); ?></h2>
		<?php if ( ! quicksms_is_configured() ) : ?>
			<p><strong><?php esc_html_e( 'Add your API key and sender ID above first. Nothing is sent until they are saved.', 'quicksms' ); ?></strong></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Text the visitor a confirmation when they send a form. Turn it on for a form, say which field holds their phone number, and write the text. It is sent after the form plugin accepts the form, and never twice to the same number within 10 minutes.', 'quicksms' ); ?></p>

		<form action="options.php" method="post">
			<?php settings_fields( 'quicksms_forms' ); ?>
			<?php foreach ( Quicksms_Forms::providers() as $provider ) : ?>
				<h3><?php echo esc_html( $provider::label() ); ?></h3>
				<p class="description"><?php echo esc_html( $provider::placeholder_hint() ); ?></p>
				<?php $forms = $provider::forms(); ?>
				<?php if ( empty( $forms ) ) : ?>
					<p><?php esc_html_e( 'No forms found.', 'quicksms' ); ?></p>
				<?php else : ?>
					<table class="form-table" role="presentation">
						<?php
						foreach ( $forms as $form ) :
							$key      = Quicksms_Forms_Settings::key( $provider::SLUG, $form['id'] );
							$settings = Quicksms_Forms_Settings::get( $key );
							?>
							<tr>
								<th scope="row"><?php echo esc_html( $form['title'] ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $name . '[' . $key . '][enabled]' ); ?>" value="1" <?php checked( $settings['enabled'] ); ?> />
										<?php esc_html_e( 'Text the visitor a confirmation', 'quicksms' ); ?>
									</label>
									<p>
										<label>
											<?php esc_html_e( 'Phone field:', 'quicksms' ); ?>
											<select name="<?php echo esc_attr( $name . '[' . $key . '][field]' ); ?>">
												<option value=""><?php esc_html_e( '(choose)', 'quicksms' ); ?></option>
												<?php foreach ( $form['fields'] as $field => $info ) : ?>
													<option value="<?php echo esc_attr( $field ); ?>" <?php selected( $settings['field'], $field ); ?>>
														<?php echo esc_html( ( $info['label'] === $field ? $field : $info['label'] . ' [' . $field . ']' ) . ' (' . $info['type'] . ')' ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										</label>
									</p>
									<textarea
										name="<?php echo esc_attr( $name . '[' . $key . '][template]' ); ?>"
										rows="2"
										class="large-text"
										maxlength="<?php echo esc_attr( Quicksms_Forms_Settings::MAX_TEMPLATE ); ?>"
										aria-label="<?php echo esc_attr( $form['title'] ); ?>"
									><?php echo esc_textarea( $settings['template'] ); ?></textarea>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php submit_button( __( 'Save form messages', 'quicksms' ) ); ?>
		</form>

		<?php
		$log = get_option( Quicksms_Forms::LOG, array() );

		if ( is_array( $log ) && ! empty( $log ) ) :
			?>
			<h3><?php esc_html_e( 'Recent form messages', 'quicksms' ); ?></h3>
			<table class="widefat striped" style="max-width:700px">
				<thead><tr>
					<th><?php esc_html_e( 'When', 'quicksms' ); ?></th>
					<th><?php esc_html_e( 'Form', 'quicksms' ); ?></th>
					<th><?php esc_html_e( 'Number', 'quicksms' ); ?></th>
					<th><?php esc_html_e( 'Result', 'quicksms' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $log as $row ) : ?>
					<tr>
						<td>
						<?php
						/* translators: %s: how long ago, like "5 minutes". */
						echo esc_html( sprintf( __( '%s ago', 'quicksms' ), human_time_diff( (int) $row['time'] ) ) );
						?>
						</td>
						<td><?php echo esc_html( get_the_title( (int) preg_replace( '/^.*:/', '', (string) $row['form'] ) ) ); ?></td>
						<td><?php echo esc_html( $row['phone'] ); ?></td>
						<td><?php echo esc_html( $row['status'] . ( '' !== $row['code'] ? ' (' . $row['code'] . ')' : '' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}
}
