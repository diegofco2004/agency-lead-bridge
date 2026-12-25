<?php
/**
 * The delivery flow shared by the public endpoint and the admin test.
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

/**
 * Completes a validated lead, delivers or simulates it, and records the result.
 */
final class Lead_Processor {

	/**
	 * Processes a validated lead.
	 *
	 * @param array<string, string|null> $lead Lead from Validator::validate().
	 * @return array{ok: bool, mode: string, reason: string|null, status: int|null, latency_ms: int, error: string|null, payload: array<string, mixed>}
	 */
	public static function process( array $lead ): array {
		$payload  = self::build_payload( $lead );
		$delivery = self::deliver( $payload );
		Lead_Log::add( $payload, $delivery );

		return $delivery + array( 'payload' => $payload );
	}

	/**
	 * Builds the payload. Apex Climate Systems sends leads to the same webhook, so the keys, their
	 * order and their formats must match that app.
	 *
	 * @param array<string, string|null> $lead Validated lead.
	 * @return array<string, mixed>
	 */
	private static function build_payload( array $lead ): array {
		$now = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );

		return array(
			'id'                => wp_generate_uuid4(),
			'createdAt'         => $now->format( 'Y-m-d\TH:i:s.v\Z' ),
			'source'            => 'wordpress_plugin',
			'name'              => $lead['name'],
			'email'             => $lead['email'],
			'phone'             => $lead['phone'],
			'zipCode'           => $lead['zipCode'],
			'serviceType'       => $lead['serviceType'],
			'urgency'           => $lead['urgency'],
			'homeSize'          => null,
			'message'           => $lead['message'],
			'preferredLanguage' => 'en',
			'estimatedRange'    => Estimator::estimate( (string) $lead['serviceType'], (string) $lead['urgency'] ),
		);
	}

	/**
	 * Sends the payload, or simulates it when there is no webhook or the daily cap was reached.
	 *
	 * @param array<string, mixed> $payload Lead payload.
	 * @return array{ok: bool, mode: string, reason: string|null, status: int|null, latency_ms: int, error: string|null}
	 */
	private static function deliver( array $payload ): array {
		$url = Settings::webhook_url();
		if ( '' === $url ) {
			return self::simulated( null );
		}
		if ( ! Daily_Cap::consume() ) {
			return self::simulated( 'daily_live_cap' );
		}

		return array(
			'mode'   => 'live',
			'reason' => null,
		) + Webhook_Client::send( $url, $payload );
	}

	/**
	 * Returns the result of a lead that was not sent anywhere.
	 *
	 * @param string|null $reason Why it was simulated, when it isn't just a missing webhook.
	 * @return array{ok: bool, mode: string, reason: string|null, status: int|null, latency_ms: int, error: string|null}
	 */
	private static function simulated( ?string $reason ): array {
		return array(
			'ok'         => true,
			'mode'       => 'simulated',
			'reason'     => $reason,
			'status'     => null,
			'latency_ms' => 0,
			'error'      => null,
		);
	}
}
