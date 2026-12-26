<?php
/**
 * The [agency_lead_form] shortcode.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the lead form and loads its assets only where it is used.
 *
 * The page may be cached, so the markup must never contain dates, tokens or anything about the visitor.
 */
final class Shortcode {

	private const TAG    = 'agency_lead_form';
	private const HANDLE = 'agency-lead-bridge-form';

	/**
	 * Registers the hooks.
	 */
	public function register_hooks(): void {
		add_action(
			'init',
			function (): void {
				add_shortcode( self::TAG, array( $this, 'render' ) );
			}
		);
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Registers the assets, and loads them early when the current post contains the shortcode so the
	 * styles are printed in the head.
	 */
	public function register_assets(): void {
		wp_register_style( self::HANDLE, plugins_url( 'assets/css/form.css', PLUGIN_FILE ), array(), VERSION );
		wp_register_script(
			self::HANDLE,
			plugins_url( 'assets/js/form.js', PLUGIN_FILE ),
			array(),
			VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$post = is_singular() ? get_post() : null;
		if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, self::TAG ) ) {
			$this->enqueue_assets();
		}
	}

	/**
	 * Renders the form.
	 */
	public function render(): string {
		$services = Services::all();
		if ( array() === $services ) {
			return '<p>' . esc_html__( 'The estimate form is not available right now.', 'agency-lead-bridge' ) . '</p>';
		}

		$this->enqueue_assets();

		$id       = wp_unique_id( 'agency-lead-bridge-' );
		$business = Settings::get()['business_name'];
		$limits   = Validator::LIMITS;

		ob_start();
		?>
		<div class="agency-lead-bridge">
			<form class="agency-lead-bridge__form" method="post" novalidate data-state="empty" aria-labelledby="<?php echo esc_attr( $id ); ?>-title" data-config="<?php echo esc_attr( (string) wp_json_encode( $this->script_config() ) ); ?>">
				<h2 class="agency-lead-bridge__title" id="<?php echo esc_attr( $id ); ?>-title"><?php esc_html_e( 'Get your self-pay estimate', 'agency-lead-bridge' ); ?></h2>
				<p class="agency-lead-bridge__notice">
					<?php
					/* translators: %s: business name. */
					echo esc_html( sprintf( __( 'This is a demo site. %s is a fictional clinic, so please use sample details.', 'agency-lead-bridge' ), $business ) );
					?>
				</p>
				<noscript><p class="agency-lead-bridge__noscript"><?php esc_html_e( 'This form needs JavaScript. Please turn it on in your browser and reload the page.', 'agency-lead-bridge' ); ?></p></noscript>

				<?php // The buttons stay disabled until the script is ready. ?>
				<button type="button" class="agency-lead-bridge__button agency-lead-bridge__button--secondary" data-role="sample" disabled><?php esc_html_e( 'Fill sample lead', 'agency-lead-bridge' ); ?></button>

				<div class="agency-lead-bridge__grid">
					<div class="agency-lead-bridge__field">
						<label class="agency-lead-bridge__label" for="<?php echo esc_attr( $id ); ?>-serviceType"><?php esc_html_e( 'Service', 'agency-lead-bridge' ); ?></label>
						<select class="agency-lead-bridge__input" id="<?php echo esc_attr( $id ); ?>-serviceType" name="serviceType" required aria-describedby="<?php echo esc_attr( $id ); ?>-serviceType-error">
							<option value=""><?php esc_html_e( 'Choose a service', 'agency-lead-bridge' ); ?></option>
							<?php foreach ( $services as $slug => $service ) : ?>
								<option value="<?php echo esc_attr( (string) $slug ); ?>" data-min="<?php echo esc_attr( (string) $service['min'] ); ?>" data-max="<?php echo esc_attr( (string) $service['max'] ); ?>"><?php echo esc_html( $service['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php $this->error_slot( $id, 'serviceType' ); ?>
					</div>
					<div class="agency-lead-bridge__field">
						<label class="agency-lead-bridge__label" for="<?php echo esc_attr( $id ); ?>-urgency"><?php esc_html_e( 'How soon?', 'agency-lead-bridge' ); ?></label>
						<select class="agency-lead-bridge__input" id="<?php echo esc_attr( $id ); ?>-urgency" name="urgency" required aria-describedby="<?php echo esc_attr( $id ); ?>-urgency-error">
							<option value=""><?php esc_html_e( 'Choose a time frame', 'agency-lead-bridge' ); ?></option>
							<?php foreach ( Services::urgencies() as $slug => $urgency ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" data-percent="<?php echo esc_attr( (string) $urgency['percent'] ); ?>"><?php echo esc_html( $urgency['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php $this->error_slot( $id, 'urgency' ); ?>
					</div>
				</div>

				<?php // The visible price can count up or down, so screen readers get their own copy with the final value only. ?>
				<div class="agency-lead-bridge__estimate" role="status">
					<span class="agency-lead-bridge__estimate-label"><?php esc_html_e( 'Your self-pay estimate', 'agency-lead-bridge' ); ?></span>
					<span class="agency-lead-bridge__estimate-value" data-role="estimate" aria-hidden="true"><?php esc_html_e( 'Choose a service and a time frame', 'agency-lead-bridge' ); ?></span>
					<span class="agency-lead-bridge__sr" data-role="estimate-final"><?php esc_html_e( 'Choose a service and a time frame', 'agency-lead-bridge' ); ?></span>
				</div>

				<div class="agency-lead-bridge__grid">
					<?php
					$this->input( $id, 'name', __( 'Name', 'agency-lead-bridge' ), 'text', 'name', $limits['name'] );
					$this->input( $id, 'email', __( 'Email', 'agency-lead-bridge' ), 'email', 'email', $limits['email'] );
					$this->input( $id, 'phone', __( 'Phone', 'agency-lead-bridge' ), 'tel', 'tel-national', $limits['phone'] );
					$this->input( $id, 'zipCode', __( 'ZIP code', 'agency-lead-bridge' ), 'text', 'postal-code', $limits['zipCode'] );
					?>
				</div>

				<div class="agency-lead-bridge__field">
					<label class="agency-lead-bridge__label" for="<?php echo esc_attr( $id ); ?>-message"><?php esc_html_e( 'Message (optional)', 'agency-lead-bridge' ); ?></label>
					<p class="agency-lead-bridge__hint" id="<?php echo esc_attr( $id ); ?>-message-hint"><?php esc_html_e( 'Please do not include medical details or health records.', 'agency-lead-bridge' ); ?></p>
					<textarea class="agency-lead-bridge__input" id="<?php echo esc_attr( $id ); ?>-message" name="message" rows="4" maxlength="<?php echo esc_attr( (string) $limits['message'] ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-message-hint <?php echo esc_attr( $id ); ?>-message-error"></textarea>
					<?php $this->error_slot( $id, 'message' ); ?>
				</div>

				<?php // Honeypot. Hidden from people, including keyboard and screen reader users. ?>
				<div class="agency-lead-bridge__trap" aria-hidden="true">
					<label for="<?php echo esc_attr( $id ); ?>-companyWebsite"><?php esc_html_e( 'Leave this field empty', 'agency-lead-bridge' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-companyWebsite" name="companyWebsite" tabindex="-1" autocomplete="off">
				</div>

				<button type="submit" class="agency-lead-bridge__button" data-role="submit" disabled><?php esc_html_e( 'Send request', 'agency-lead-bridge' ); ?></button>

				<div class="agency-lead-bridge__result" data-role="result" aria-live="polite" aria-atomic="true"></div>
			</form>
		</div>
		<?php
		return trim( (string) ob_get_clean() );
	}

	/**
	 * Loads the form assets.
	 */
	private function enqueue_assets(): void {
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Prints a required text input with its label and error slot.
	 *
	 * @param string $id           Form ID prefix.
	 * @param string $name         Field name.
	 * @param string $label        Visible label.
	 * @param string $type         Input type.
	 * @param string $autocomplete Autocomplete token.
	 * @param int    $max_length   Maximum length.
	 */
	private function input( string $id, string $name, string $label, string $type, string $autocomplete, int $max_length ): void {
		$field_id = $id . '-' . $name;
		?>
		<div class="agency-lead-bridge__field">
			<label class="agency-lead-bridge__label" for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input class="agency-lead-bridge__input" type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $name ); ?>" autocomplete="<?php echo esc_attr( $autocomplete ); ?>" maxlength="<?php echo esc_attr( (string) $max_length ); ?>" required aria-describedby="<?php echo esc_attr( $field_id ); ?>-error">
			<?php $this->error_slot( $id, $name ); ?>
		</div>
		<?php
	}

	/**
	 * Prints the empty element that will hold a field's error.
	 *
	 * @param string $id   Form ID prefix.
	 * @param string $name Field name.
	 */
	private function error_slot( string $id, string $name ): void {
		printf( '<p class="agency-lead-bridge__error" id="%s" hidden></p>', esc_attr( $id . '-' . $name . '-error' ) );
	}

	/**
	 * Returns the settings and texts the script needs.
	 *
	 * @return array<string, mixed>
	 */
	private function script_config(): array {
		return array(
			'endpoint' => Rest_Controller::url(),
			'errors'   => Validator::messages(),
			'text'     => array(
				/* translators: 1: lowest price, 2: highest price. */
				'range'     => __( '%1$s to %2$s', 'agency-lead-bridge' ),
				'choose'    => __( 'Choose a service and a time frame', 'agency-lead-bridge' ),
				'service'   => __( 'Now choose a service', 'agency-lead-bridge' ),
				'urgency'   => __( 'Now choose a time frame', 'agency-lead-bridge' ),
				'send'      => __( 'Send request', 'agency-lead-bridge' ),
				'sending'   => __( 'Sending…', 'agency-lead-bridge' ),
				'live'      => __( 'Live', 'agency-lead-bridge' ),
				'simulated' => __( 'Simulated', 'agency-lead-bridge' ),
				/* translators: %s: price range. */
				'estimate'  => __( 'Self-pay estimate: %s', 'agency-lead-bridge' ),
				'check'     => __( 'Please check the highlighted fields.', 'agency-lead-bridge' ),
				'network'   => __( 'We could not reach the server. Your details are still in the form, so please check your connection and try again.', 'agency-lead-bridge' ),
				'failed'    => __( 'Something went wrong and we could not confirm your request. Your details are still in the form, so please try again.', 'agency-lead-bridge' ),
				'sample'    => __( 'This is a sample request from the demo form.', 'agency-lead-bridge' ),
			),
		);
	}
}
