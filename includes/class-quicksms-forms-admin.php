<?php
/**
 * The form messages part of the QuickSMS settings page.
 *
 * @package QuickSMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings > QuickSMS > "Form messages": per Contact Form 7 form, turn the confirmation on, pick the phone field, write the text.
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

		$forms = class_exists( 'WPCF7_ContactForm' ) ? WPCF7_ContactForm::find( array( 'posts_per_page' => 100 ) ) : array();
		$name  = Quicksms_Forms_Settings::OPTION;
		?>
		<hr />
		<h2><?php esc_html_e( 'Form messages (Contact Form 7)', 'quicksms' ); ?></h2>
		<?php if ( ! quicksms_is_configured() ) : ?>
			<p><strong><?php esc_html_e( 'Add your API key and sender ID above first. Nothing is sent until they are saved.', 'quicksms' ); ?></strong></p>
		<?php endif; ?>
		<p><?php esc_html_e( 'Text the visitor a confirmation when they send a form. Turn it on for a form, say which field holds their phone number, and write the text. It is sent after the form\'s own email goes out, and never twice to the same number within 10 minutes.', 'quicksms' ); ?></p>
		<p class="description">
			<?php esc_html_e( 'In the text, [field-name] is replaced with what the visitor typed in that field (shortened, without links), and you can also use {site_name} and {form_title}.', 'quicksms' ); ?>
		</p>

		<?php if ( empty( $forms ) ) : ?>
			<p><?php esc_html_e( 'No Contact Form 7 forms found.', 'quicksms' ); ?></p>
		<?php else : ?>
			<form action="options.php" method="post">
				<?php settings_fields( 'quicksms_forms' ); ?>
				<table class="form-table" role="presentation">
					<?php
					foreach ( $forms as $form ) :
						$id       = (int) $form->id();
						$settings = Quicksms_Forms_Settings::get( $id );
						$fields   = array();

						foreach ( $form->scan_form_tags() as $tag ) {
							if ( '' !== $tag->name && in_array( $tag->basetype, array( 'tel', 'text' ), true ) ) {
								$fields[ $tag->name ] = $tag->basetype;
							}
						}
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $form->title() ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $name . '[' . $id . '][enabled]' ); ?>" value="1" <?php checked( $settings['enabled'] ); ?> />
									<?php esc_html_e( 'Text the visitor a confirmation', 'quicksms' ); ?>
								</label>
								<p>
									<label>
										<?php esc_html_e( 'Phone field:', 'quicksms' ); ?>
										<select name="<?php echo esc_attr( $name . '[' . $id . '][field]' ); ?>">
											<option value=""><?php esc_html_e( '(choose)', 'quicksms' ); ?></option>
											<?php foreach ( $fields as $field => $type ) : ?>
												<option value="<?php echo esc_attr( $field ); ?>" <?php selected( $settings['field'], $field ); ?>><?php echo esc_html( $field . ' (' . $type . ')' ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
								</p>
								<textarea
									name="<?php echo esc_attr( $name . '[' . $id . '][template]' ); ?>"
									rows="2"
									class="large-text"
									maxlength="<?php echo esc_attr( Quicksms_Forms_Settings::MAX_TEMPLATE ); ?>"
									aria-label="<?php echo esc_attr( $form->title() ); ?>"
								><?php echo esc_textarea( $settings['template'] ); ?></textarea>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button( __( 'Save form messages', 'quicksms' ) ); ?>
			</form>
		<?php endif; ?>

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
						<td><?php echo esc_html( get_the_title( (int) $row['form'] ) ); ?></td>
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
