<?php
/**
 * Public REST endpoint for the lead form.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Handles POST /wp-json/agency-lead-bridge/v1/submit.
 */
final class Rest_Controller {

	private const API_NAMESPACE = 'agency-lead-bridge/v1';
	private const ROUTE         = '/submit';

	/**
	 * Registers the hooks.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'finish_response' ), 10, 3 );
	}

	/**
	 * Returns the endpoint URL.
	 */
	public static function url(): string {
		return rest_url( self::API_NAMESPACE . self::ROUTE );
	}

	/**
	 * Registers the route.
	 *
	 * The endpoint is public and has no nonce on purpose. The form is anonymous, so a nonce would not
	 * protect anyone, and a cached page would serve expired ones. The origin check, the honeypot,
	 * strict validation and the rate limits protect it instead.
	 */
	public function register_route(): void {
		register_rest_route(
			self::API_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Processes a submission.
	 *
	 * @param \WP_REST_Request $request Current request.
	 */
	public function submit( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! Origin_Guard::allows( $request ) ) {
			return self::failure( 403, 'forbidden_origin', __( 'This form can only be submitted from this website.', 'agency-lead-bridge' ) );
		}

		$input = $request->get_json_params();
		if ( ! is_array( $input ) ) {
			return self::failure( 400, 'invalid_request', __( 'The request must be a JSON object.', 'agency-lead-bridge' ) );
		}

		// Honeypot: people never see this field. Bots get a normal answer and nothing else happens.
		if ( ! empty( $input['companyWebsite'] ) ) {
			return self::success( 'simulated', null, wp_generate_uuid4(), null );
		}

		$result = Validator::validate( $input );
		if ( array() !== $result['errors'] ) {
			return self::failure(
				400,
				'invalid_fields',
				__( 'Please check the highlighted fields.', 'agency-lead-bridge' ),
				array( 'errors' => $result['errors'] )
			);
		}

		$wait = Rate_Limiter::consume_visitor();
		if ( $wait > 0 ) {
			$response = self::failure( 429, 'rate_limited', self::wait_message( $wait ) );
			$response->header( 'Retry-After', (string) $wait );
			return $response;
		}

		$delivery = Lead_Processor::process( $result['lead'] );
		if ( ! $delivery['ok'] ) {
			return self::failure(
				502,
				'delivery_failed',
				__( 'We could not deliver your request. Your details are still in the form, so please try again in a moment.', 'agency-lead-bridge' ),
				array( 'mode' => 'live' )
			);
		}

		return self::success(
			$delivery['mode'],
			$delivery['reason'],
			$delivery['payload']['id'],
			$delivery['payload']['estimatedRange']
		);
	}

	/**
	 * Adds no-store to every response from this route, and gives errors raised by WordPress itself
	 * (such as malformed JSON) the same shape as ours.
	 *
	 * @param mixed            $response Response.
	 * @param \WP_REST_Server  $server   REST server.
	 * @param \WP_REST_Request $request  Current request.
	 */
	public function finish_response( mixed $response, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		if ( ! $response instanceof \WP_REST_Response || '/' . self::API_NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $response;
		}

		$data = $response->get_data();
		if ( $response->get_status() >= 400 && is_array( $data ) && ! isset( $data['success'] ) ) {
			$response->set_data(
				array(
					'success' => false,
					'code'    => $data['code'] ?? 'invalid_request',
					'message' => $data['message'] ?? __( 'The request could not be processed.', 'agency-lead-bridge' ),
				)
			);
		}

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		return $response;
	}

	/**
	 * Builds a success response.
	 *
	 * @param string                         $mode   "live" or "simulated".
	 * @param string|null                    $reason Why a lead was simulated, if it applies.
	 * @param string                         $id     Lead ID.
	 * @param array{min: int, max: int}|null $range  Estimated range.
	 */
	private static function success( string $mode, ?string $reason, string $id, ?array $range ): \WP_REST_Response {
		$message = match ( true ) {
			'live' === $mode             => __( 'Thank you! Your request was sent to our team.', 'agency-lead-bridge' ),
			'daily_live_cap' === $reason => __( 'Your request was processed as a simulation because this demo reached its daily limit. It was not sent to our team.', 'agency-lead-bridge' ),
			default                      => __( 'Your request was processed as a simulation. It was not sent to our team.', 'agency-lead-bridge' ),
		};

		$data = array(
			'success' => true,
			'mode'    => $mode,
		);
		if ( null !== $reason ) {
			$data['reason'] = $reason;
		}

		return new \WP_REST_Response(
			$data + array(
				'id'             => $id,
				'estimatedRange' => $range,
				'message'        => $message,
			),
			200
		);
	}

	/**
	 * Builds an error response.
	 *
	 * @param int                  $status  HTTP status.
	 * @param string               $code    Error code.
	 * @param string               $message Message for the visitor.
	 * @param array<string, mixed> $extra   More response fields.
	 */
	private static function failure( int $status, string $code, string $message, array $extra = array() ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => false,
				'code'    => $code,
				'message' => $message,
			) + $extra,
			$status
		);
	}

	/**
	 * Returns the message for a full rate limit window.
	 *
	 * @param int $seconds Seconds to wait.
	 */
	public static function wait_message( int $seconds ): string {
		$minutes = (int) ceil( $seconds / MINUTE_IN_SECONDS );
		return sprintf(
			/* translators: %d: number of minutes. */
			_n( 'Too many requests. Please try again in %d minute.', 'Too many requests. Please try again in %d minutes.', $minutes, 'agency-lead-bridge' ),
			$minutes
		);
	}
}
