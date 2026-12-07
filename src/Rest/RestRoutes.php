<?php
/**
 * REST route registration for the `ga_connector` namespace and the site's
 * optional random addresses (see RestAddress).
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Rest;

use GA_Connector\Support\RestAddress;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's public REST routes at every address in
 * RestAddress::registrations().
 */
final class RestRoutes {


	/**
	 * Hooks route registration into rest_api_init.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers track's script, tracker's client and server scripts, and the
	 * pageview and identify events at every address the site uses: the
	 * standard /wp-json/ga_connector/... ones, and any random ones. A random
	 * namespace still shows in the /wp-json/ index; that's fine, because
	 * blocklist rules apply to every site and can't know each site's.
	 */
	public function register_routes(): void {
		$js_controller             = new JsProxyController();
		$cookie_tracker_controller = new CookieTrackerController();
		$pageview_controller       = new PageviewController();
		$identify_controller       = new IdentifyController();

		$handlers = array(
			// Public by design: this serves the first-party tracker script to
			// every visitor's browser, so it must be reachable without
			// authentication.
			RestAddress::TRACK_JS    => array( 'GET', array( $js_controller, 'handle' ) ),

			// Public by design, like track's script: tracker's client and
			// server scripts, loaded by every visitor's browser when the
			// tracking type includes cookie-based tracking. Both answer with a
			// no-op script unless the site is connected and uses it.
			RestAddress::TRACKER_JS  => array( 'GET', array( $cookie_tracker_controller, 'handle_js' ) ),
			RestAddress::TRACKER_SJS => array( 'GET', array( $cookie_tracker_controller, 'handle_sjs' ) ),

			// Public by design: these are anonymous, cross-origin tracking
			// beacons posted by the visitor's browser (and, in manual mode, by
			// GTM/consent banners), so they cannot require authentication or a
			// logged-in user. __return_true is the intended marker for such
			// public endpoints. They are not unguarded: each handler is gated
			// on Options::is_connected(), validates required fields and rejects
			// malformed payloads, forwards upstream fire-and-forget with
			// redirection disabled, and never exposes the API key to the
			// response. The controllers sanitize input before it is forwarded
			// to the GA Connector API.
			RestAddress::PAGEVIEW    => array( 'POST', array( $pageview_controller, 'handle' ) ),
			RestAddress::IDENTIFY    => array( 'POST', array( $identify_controller, 'handle' ) ),
		);

		foreach ( RestAddress::registrations() as $registration ) {
			list( $method, $callback ) = $handlers[ $registration['route'] ];

			$path = $registration['path'];
			if ( RestAddress::TRACKER_SJS === $registration['route'] ) {
				// tracker's script appends its own "?..." to the server-script
				// URL. On plain-permalink sites that lands inside rest_route,
				// so the route also matches a trailing "?..." (the controller
				// parses the raw query string).
				$path .= '(?:\?.*)?';
			}

			register_rest_route(
				$registration['namespace'],
				$path,
				array(
					array(
						'methods'             => $method,
						'callback'            => $callback,
						'permission_callback' => '__return_true',
					),
				)
			);
		}
	}
}
