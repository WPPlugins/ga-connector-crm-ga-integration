<?php
/**
 * Receives pageview events from the browser tracker and forwards them server-side
 * to the GA Connector tracking API with the Bearer key attached.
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
 * Handles the /events/pageview beacon and forwards it to the tracking API.
 */
final class PageviewController {


	/**
	 * Validates and forwards a pageview event.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		if ( ! Options::is_connected() ) {
			return new WP_REST_Response( null, 200 );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$body = array(
			'visitor_id' => isset( $params['visitor_id'] ) ? (string) $params['visitor_id'] : '',
			'page_url'   => isset( $params['page_url'] ) ? (string) $params['page_url'] : '',
			'referrer'   => isset( $params['referrer'] ) ? (string) $params['referrer'] : '',
			'user_agent' => isset( $params['user_agent'] ) ? (string) $params['user_agent'] : '',
			'ip'         => self::resolve_client_ip(),
			'timestamp'  => isset( $params['timestamp'] ) ? (string) $params['timestamp'] : gmdate( 'Y-m-d\TH:i:s\Z' ),
		);

		if ( '' === $body['visitor_id'] || '' === $body['page_url'] ) {
			return new WP_REST_Response( array( 'error' => 'missing required fields' ), 400 );
		}

		$result = ( new TrackingApiClient() )->post_pageview( $body );

		return self::proxy_response( $result );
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

	/**
	 * Pulls the visitor's IP from request headers, preferring a single
	 * well-formed address from common reverse-proxy headers, falling back
	 * to REMOTE_ADDR, and using `-` as the last resort sentinel.
	 */
	public static function resolve_client_ip(): string {
		$candidates = array();

		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$forwarded    = (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$parts        = explode( ',', $forwarded );
			$candidates[] = trim( (string) reset( $parts ) );
		}
		if ( ! empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			$candidates[] = trim( (string) wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$candidates[] = trim( (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidates[] = trim( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		foreach ( $candidates as $candidate ) {
			if ( '' === $candidate ) {
				continue;
			}
			if ( false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				return $candidate;
			}
		}

		return '-';
	}
}
