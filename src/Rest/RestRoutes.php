<?php
/**
 * REST route registration for the `ga_connector` namespace.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's public REST routes under the `ga_connector` namespace.
 */
final class RestRoutes {


	/**
	 * Hooks route registration into rest_api_init.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the /js, /events/pageview, and /events/identify routes.
	 */
	public function register_routes(): void {
		$js_controller       = new JsProxyController();
		$pageview_controller = new PageviewController();
		$identify_controller = new IdentifyController();

		// Public by design: this serves the first-party tracker script to every
		// visitor's browser, so it must be reachable without authentication.
		register_rest_route(
			GA_CONNECTOR_REST_NAMESPACE,
			'/js',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $js_controller, 'handle' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		// Public by design: these are anonymous, cross-origin tracking beacons
		// posted by the visitor's browser (and, in manual mode, by GTM/consent
		// banners), so they cannot require authentication or a logged-in user.
		// __return_true is the intended marker for such public endpoints. They
		// are not unguarded: each handler is gated on Options::is_connected(),
		// validates required fields and rejects malformed payloads, forwards
		// upstream fire-and-forget with redirection disabled, and never exposes
		// the API key to the response. The controllers sanitize input before it
		// is forwarded to the GA Connector API.
		register_rest_route(
			GA_CONNECTOR_REST_NAMESPACE,
			'/events/pageview',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $pageview_controller, 'handle' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			GA_CONNECTOR_REST_NAMESPACE,
			'/events/identify',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $identify_controller, 'handle' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}
}
