<?php
/**
 * Settings -> Agency Lead Bridge.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the settings page and handles the test lead and clear log actions.
 */
final class Admin_Page {

	private const SLUG          = 'agency-lead-bridge';
	private const GROUP         = 'agency_lead_bridge';
	private const CAPABILITY    = 'manage_options';
	private const TEST_ACTION   = 'agency_lead_bridge_send_test';
	private const CLEAR_ACTION  = 'agency_lead_bridge_clear_log';
	private const NOTICE_PREFIX = 'agency_lead_bridge_notice_';

	/**
	 * Registers the hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( $this, 'send_test_lead' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'clear_log' ) );
	}

	/**
	 * Adds the page to the Settings menu.
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Agency Lead Bridge', 'agency-lead-bridge' ),
			__( 'Agency Lead Bridge', 'agency-lead-bridge' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers the setting and its fields. options.php checks the nonce and manage_options.
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'main', __( 'Settings', 'agency-lead-bridge' ), '__return_null', self::SLUG );
		add_settings_field( 'webhook_url', __( 'Webhook URL', 'agency-lead-bridge' ), array( $this, 'render_webhook_field' ), self::SLUG, 'main' );
		add_settings_field(
			'business_name',
			__( 'Business name', 'agency-lead-bridge' ),
			array( $this, 'render_business_name_field' ),
			self::SLUG,
			'main',
			array( 'label_for' => 'agency-lead-bridge-business-name' )
		);
		add_settings_field( 'services', __( 'Services', 'agency-lead-bridge' ), array( $this, 'render_services_field' ), self::SLUG, 'main' );
	}

	/**
	 * Loads the admin assets on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( 'settings_page_' . self::SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'agency-lead-bridge-admin', plugins_url( 'assets/css/admin.css', PLUGIN_FILE ), array(), VERSION );
		wp_enqueue_script( 'agency-lead-bridge-admin', plugins_url( 'assets/js/admin.js', PLUGIN_FILE ), array(), VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * Sends a test lead through the normal delivery flow. It skips the IP limit only.
	 */
	public function send_test_lead(): void {
		$this->authorize( self::TEST_ACTION );

		$result = Validator::validate(
			array(
				'name'        => 'Test Lead',
				'email'       => 'test.lead@example.com',
				'phone'       => '(303) 555-0142',
				'zipCode'     => '80202',
				'serviceType' => (string) array_key_first( Services::all() ),
				'urgency'     => 'flexible',
				'message'     => '[TEST] Sent from the WordPress admin.',
			)
		);
		if ( array() !== $result['errors'] ) {
			$this->redirect_with_notice( 'error', __( 'The test lead was not sent. Add at least one service first.', 'agency-lead-bridge' ) );
		}

		$wait = Rate_Limiter::consume_global();
		if ( $wait > 0 ) {
			$this->redirect_with_notice( 'error', Rest_Controller::wait_message( $wait ) );
		}

		$delivery = Lead_Processor::process( $result['lead'] );
		$heading  = $delivery['ok'] ? __( 'Test lead processed.', 'agency-lead-bridge' ) : __( 'The test lead could not be delivered.', 'agency-lead-bridge' );
		$details  = sprintf(
			/* translators: 1: delivery mode, 2: HTTP status code, 3: latency in milliseconds. */
			__( 'Mode: %1$s. HTTP code: %2$s. Latency: %3$d ms.', 'agency-lead-bridge' ),
			$this->mode_label( $delivery['mode'], $delivery['reason'] ),
			$delivery['status'] ?? __( 'none', 'agency-lead-bridge' ),
			$delivery['latency_ms']
		);
		$this->redirect_with_notice( $delivery['ok'] ? 'success' : 'error', trim( $heading . ' ' . $details . ' ' . $delivery['error'] ) );
	}

	/**
	 * Deletes the lead history.
	 */
	public function clear_log(): void {
		$this->authorize( self::CLEAR_ACTION );
		Lead_Log::clear();
		$this->redirect_with_notice( 'success', __( 'Log cleared.', 'agency-lead-bridge' ) );
	}

	/**
	 * Renders the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap agency-lead-bridge-admin">
			<h1><?php esc_html_e( 'Agency Lead Bridge', 'agency-lead-bridge' ); ?></h1>
			<?php
			$this->render_notice();
			$this->render_status();
			?>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::SLUG );
				submit_button();
				?>
			</form>
			<?php $this->render_log(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the webhook field. The full URL is never printed, not even as the field's value.
	 */
	public function render_webhook_field(): void {
		$source = Settings::webhook_source();
		$locked = 'constant' === $source;
		$masked = Settings::masked_webhook_url();
		?>
		<p>
			<?php if ( '' !== $masked ) : ?>
				<?php esc_html_e( 'Configured:', 'agency-lead-bridge' ); ?> <code><?php echo esc_html( $masked ); ?></code>
			<?php else : ?>
				<?php esc_html_e( 'Not configured.', 'agency-lead-bridge' ); ?>
			<?php endif; ?>
		</p>
		<input type="url" class="regular-text" id="agency-lead-bridge-webhook" name="<?php echo esc_attr( Settings::OPTION ); ?>[webhook_url]" value="" placeholder="https://" autocomplete="off" spellcheck="false" aria-label="<?php esc_attr_e( 'New webhook URL', 'agency-lead-bridge' ); ?>" aria-describedby="agency-lead-bridge-webhook-help" <?php disabled( $locked ); ?>>
		<p class="description" id="agency-lead-bridge-webhook-help">
			<?php
			if ( $locked ) {
				/* translators: %s: PHP constant name. */
				echo esc_html( sprintf( __( 'This value is set by the %s constant, so it cannot be changed here. An empty constant forces simulated mode.', 'agency-lead-bridge' ), Settings::WEBHOOK_CONSTANT ) );
			} else {
				esc_html_e( 'HTTPS only. Leave this field empty to keep the current value. Without a webhook, leads are simulated and nothing is sent.', 'agency-lead-bridge' );
			}
			?>
		</p>
		<?php if ( 'option' === $source ) : ?>
			<p>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[remove_webhook]" value="1">
					<?php esc_html_e( 'Remove the saved webhook URL', 'agency-lead-bridge' ); ?>
				</label>
			</p>
			<?php
		endif;
	}

	/**
	 * Renders the business name field.
	 */
	public function render_business_name_field(): void {
		printf(
			'<input type="text" class="regular-text" id="agency-lead-bridge-business-name" name="%s[business_name]" value="%s" maxlength="%d">',
			esc_attr( Settings::OPTION ),
			esc_attr( Settings::get()['business_name'] ),
			absint( Settings::MAX_NAME_LENGTH )
		);
	}

	/**
	 * Renders the six fixed service rows.
	 */
	public function render_services_field(): void {
		$columns = array(
			/* translators: %d: row number. */
			'name' => __( 'Service %d name', 'agency-lead-bridge' ),
			/* translators: %d: row number. */
			'min'  => __( 'Service %d minimum price', 'agency-lead-bridge' ),
			/* translators: %d: row number. */
			'max'  => __( 'Service %d maximum price', 'agency-lead-bridge' ),
		);
		?>
		<table class="agency-lead-bridge-admin__services">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'agency-lead-bridge' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Minimum ($)', 'agency-lead-bridge' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Maximum ($)', 'agency-lead-bridge' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( Settings::get()['services'] as $index => $row ) : ?>
					<tr>
						<?php foreach ( $columns as $key => $label ) : ?>
							<td>
								<input
									<?php if ( 'name' === $key ) : ?>
										type="text" maxlength="<?php echo esc_attr( (string) Settings::MAX_NAME_LENGTH ); ?>"
									<?php else : ?>
										type="number" min="0" max="999999" step="1"
									<?php endif; ?>
									name="<?php echo esc_attr( Settings::OPTION . '[services][' . $index . '][' . $key . ']' ); ?>"
									value="<?php echo esc_attr( '' !== $row['name'] ? (string) $row[ $key ] : '' ); ?>"
									aria-label="<?php echo esc_attr( sprintf( $label, $index + 1 ) ); ?>"
								>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Rows without a name are ignored. The value sent with each lead comes from the name ("Post-Op Therapy" is sent as post_op_therapy), so renaming a service also changes that value.', 'agency-lead-bridge' ); ?></p>
		<?php
	}

	/**
	 * Renders the current status and the test lead button.
	 */
	private function render_status(): void {
		$is_live = '' !== Settings::webhook_url();
		$capped  = $is_live && Daily_Cap::used() >= Daily_Cap::limit();
		$sources = array(
			/* translators: %s: PHP constant name. */
			'constant' => sprintf( __( '%s constant', 'agency-lead-bridge' ), Settings::WEBHOOK_CONSTANT ),
			'option'   => __( 'Saved on this page', 'agency-lead-bridge' ),
			'none'     => __( 'None', 'agency-lead-bridge' ),
		);
		?>
		<h2><?php esc_html_e( 'Status', 'agency-lead-bridge' ); ?></h2>
		<dl class="agency-lead-bridge-admin__status">
			<div>
				<dt><?php esc_html_e( 'Current mode', 'agency-lead-bridge' ); ?></dt>
				<dd><?php echo esc_html( $this->mode_label( $is_live && ! $capped ? 'live' : 'simulated', $capped ? 'daily_live_cap' : null ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Webhook source', 'agency-lead-bridge' ); ?></dt>
				<dd><?php echo esc_html( $sources[ Settings::webhook_source() ] ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Live attempts today (UTC)', 'agency-lead-bridge' ); ?></dt>
				<dd><?php echo esc_html( Daily_Cap::used() . '/' . Daily_Cap::limit() ); ?></dd>
			</div>
		</dl>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::TEST_ACTION ); ?>">
			<?php
			wp_nonce_field( self::TEST_ACTION );
			submit_button( __( 'Send Test Lead', 'agency-lead-bridge' ), 'secondary', 'submit', false );
			?>
			<p class="description"><?php esc_html_e( 'In live mode, each test uses Make.com quota and one of today\'s live attempts.', 'agency-lead-bridge' ); ?></p>
		</form>
		<?php
	}

	/**
	 * Renders the lead history.
	 */
	private function render_log(): void {
		$entries = Lead_Log::all();
		?>
		<h2><?php esc_html_e( 'Recent leads', 'agency-lead-bridge' ); ?></h2>
		<?php if ( array() === $entries ) : ?>
			<p><?php esc_html_e( 'No leads yet.', 'agency-lead-bridge' ); ?></p>
			<?php
			return;
		endif;
		?>
		<div class="agency-lead-bridge-admin__log">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Date', 'agency-lead-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Mode', 'agency-lead-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'HTTP code', 'agency-lead-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Latency', 'agency-lead-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Error', 'agency-lead-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Payload', 'agency-lead-bridge' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $entries as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( $this->local_date( (string) ( $entry['recorded_at'] ?? '' ) ) ); ?></td>
							<td><?php echo esc_html( $this->mode_label( (string) ( $entry['mode'] ?? '' ), $entry['reason'] ?? null ) ); ?></td>
							<td><?php echo esc_html( (string) ( $entry['status'] ?? '—' ) ); ?></td>
							<td><?php echo esc_html( (int) ( $entry['latency_ms'] ?? 0 ) . ' ms' ); ?></td>
							<td><?php echo esc_html( (string) ( $entry['error'] ?? '—' ) ); ?></td>
							<td>
								<details>
									<summary><?php esc_html_e( 'View JSON', 'agency-lead-bridge' ); ?></summary>
									<pre><?php echo esc_html( (string) wp_json_encode( $entry['payload'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></pre>
								</details>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-confirm="<?php esc_attr_e( 'Delete every lead in the log? This cannot be undone.', 'agency-lead-bridge' ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_ACTION ); ?>">
			<?php
			wp_nonce_field( self::CLEAR_ACTION );
			submit_button( __( 'Clear log', 'agency-lead-bridge' ), 'delete', 'submit', false );
			?>
		</form>
		<?php
	}

	/**
	 * Shows the result of the last action once.
	 */
	private function render_notice(): void {
		$key    = self::NOTICE_PREFIX . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || ! isset( $notice['type'], $notice['message'] ) ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Stops the request unless the user may manage options and the nonce is valid.
	 *
	 * @param string $action Nonce action.
	 */
	private function authorize( string $action ): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'agency-lead-bridge' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Saves a notice for the current user and returns to the page.
	 *
	 * @param string $type    "success" or "error".
	 * @param string $message Notice text.
	 */
	private function redirect_with_notice( string $type, string $message ): never {
		set_transient(
			self::NOTICE_PREFIX . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Returns a readable delivery mode.
	 *
	 * @param string      $mode   "live" or "simulated".
	 * @param string|null $reason Why it was simulated.
	 */
	private function mode_label( string $mode, ?string $reason ): string {
		if ( 'daily_live_cap' === $reason ) {
			return __( 'Simulated (daily live cap reached)', 'agency-lead-bridge' );
		}
		return 'live' === $mode ? __( 'Live', 'agency-lead-bridge' ) : __( 'Simulated', 'agency-lead-bridge' );
	}

	/**
	 * Formats a UTC date in the site's time zone.
	 *
	 * @param string $utc ISO 8601 date.
	 */
	private function local_date( string $utc ): string {
		$timestamp = strtotime( $utc );
		if ( false === $timestamp ) {
			return '—';
		}
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) . ' T', $timestamp );
	}
}
