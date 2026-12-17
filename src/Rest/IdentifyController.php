<?php
/**
 * Receives identify events from the browser tracker and forwards them
 * server-side to the GA Connector tracking API with the Bearer key attached.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Rest;

use GA_Connector\Api\TrackingApiClient;
use GA_Connector\Support\Options;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the /events/identify beacon and forwards it to the tracking API.
 */
final class IdentifyController {


	/**
	 * Validates and forwards an identify event.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Options::is_connected() ) {
			return new WP_REST_Response( null, 200 );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid request body' ), 400 );
		}

		$visitor_id = isset( $params['visitor_id'] ) ? (string) $params['visitor_id'] : '';
		$identifier = isset( $params['identifier'] ) && is_array( $params['identifier'] )
		? $params['identifier']
		: array();

		$name  = isset( $identifier['name'] ) ? (string) $identifier['name'] : '';
		$value = isset( $identifier['value'] ) ? (string) $identifier['value'] : '';

		if ( '' === $visitor_id || '' === $value || '' === $name ) {
			return new WP_REST_Response( array( 'error' => 'missing required fields' ), 400 );
		}

		$body = array(
			'visitor_id' => $visitor_id,
			'identifier' => array(
				'name'  => $name,
				'value' => $value,
			),
		);

		$ga = self::ga_identifiers( $params['ga'] ?? null );
		if ( ! empty( $ga ) ) {
			$body['ga'] = $ga;
		}

		$result = ( new TrackingApiClient() )->post_identify( $body );

		return self::proxy_response( $result );
	}

	/**
	 * Picks the GA identifiers the tracking API accepts from the browser's
	 * `ga` object, so they are stored on the visitor and reach the CRM.
	 *
	 * The API rejects the whole identify call when `ga` has an unknown key
	 * or a value over its length limit, so only known non-empty strings
	 * within those limits are kept.
	 *
	 * @param mixed $ga The `ga` value from the request body.
	 * @return array<string,string> Identifiers to forward; empty when none.
	 */
	private static function ga_identifiers( $ga ): array {
		if ( ! is_array( $ga ) ) {
			return array();
		}

		$limits = array(
			'measurement_id' => 64,
			'client_id'      => 128,
			'session_id'     => 64,
		);

		$identifiers = array();
		foreach ( $limits as $key => $max_length ) {
			if ( ! isset( $ga[ $key ] ) || ! is_string( $ga[ $key ] ) ) {
				continue;
			}
			$value = $ga[ $key ];
			if ( '' === $value || strlen( $value ) > $max_length ) {
				continue;
			}
			$identifiers[ $key ] = $value;
		}

		return $identifiers;
	}

	/**
	 * Translate the client result envelope into a REST response.
	 *
	 * Outside debug mode the request is fire-and-forget (`proxied` is false),
	 * so there is no upstream response and we simply acknowledge with 200. In
	 * debug mode the upstream status and body are forwarded verbatim, with a
	 * transport error (status 0) surfaced as a 502.
	 *
	 * @param array{status:int, body:array<string,mixed>|null, error:string, proxied:bool} $result Client envelope.
	 */
	private static function proxy_response( array $result ): WP_REST_Response {
		if ( empty( $result['proxied'] ) ) {
			return new WP_REST_Response( null, 200 );
		}

		if ( 0 === (int) $result['status'] ) {
			return new WP_REST_Response(
				array( 'error' => '' !== $result['error'] ? $result['error'] : 'upstream request failed' ),
				502
			);
		}

		return new WP_REST_Response( $result['body'], (int) $result['status'] );
	}
}
