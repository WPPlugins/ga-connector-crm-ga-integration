<?php
/**
 * Proxies tracker, GA Connector's cookie-based script, through the site:
 * /tc/js serves tracker's client script and /tc/sjs its server script, so the
 * visitor's browser never contacts gacjs.com.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Rest;

use GA_Connector\Api\CookieTrackerClient;
use GA_Connector\Support\ClientIp;
use GA_Connector\Support\Options;
use GA_Connector\Support\RestAddress;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Serves tracker's /js and /sjs from the site's own REST API.
 */
final class CookieTrackerController {


	/**
	 * URL of the proxied client script (/tc/js, or its random equivalent; see
	 * RestAddress). "tc" is tracker's short name, as in tc.gaconnector.com,
	 * which keeps the word "tracker", which ad blockers match on, out of the
	 * URL.
	 */
	public static function script_url(): string {
		return RestAddress::url( RestAddress::TRACKER_JS );
	}

	/**
	 * GET /tc/js: fetches tracker's client script and repoints its calls from
	 * gacjs.com to this site's /tc endpoints.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public function handle_js( WP_REST_Request $request ): void {
		unset( $request );

		if ( ! self::enabled() ) {
			self::send_noop( 'cookie-based tracking is off' );
		}

		$client = new CookieTrackerClient();
		$result = $client->get_js();

		if ( 200 !== $result['status'] || '' === $result['body'] ) {
			self::send_noop( 'upstream tracker unavailable' );
		}

		$body = self::rewrite_urls(
			$result['body'],
			$client->origin(),
			self::script_url(),
			RestAddress::url( RestAddress::TRACKER_SJS )
		);

		self::send_script( $body, 'public, max-age=300' );
	}

	/**
	 * GET /tc/sjs: forwards the visitor's page URL, referrer, IP, and user
	 * agent to tracker's server script and returns its response.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public function handle_sjs( WP_REST_Request $request ): void {
		if ( ! self::enabled() ) {
			self::send_noop( 'cookie-based tracking is off' );
		}

		$params   = self::sjs_params( $request );
		$page_url = $params['page_url'];
		if ( '' === $page_url ) {
			self::send_noop( 'missing page URL' );
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		$result = ( new CookieTrackerClient() )->get_sjs(
			$page_url,
			$params['referer'],
			ClientIp::resolve(),
			$user_agent
		);

		if ( 200 !== $result['status'] || '' === $result['body'] ) {
			self::send_noop( 'upstream tracker unavailable' );
		}

		// The answer is worked out from this visitor's IP and page, so no
		// browser or CDN may cache it.
		self::send_script( $result['body'], 'no-store, max-age=0' );
	}

	/**
	 * Points tracker's client script at the site. The script holds two
	 * absolute URLs on tracker's own origin: `<origin>/sjs`, its server
	 * script, and `<origin>/js`, which it uses to find its own <script> tag
	 * and read ?debug=true. Both are replaced with the site's URLs for those
	 * routes. /sjs goes first, so the /js replacement can't touch it.
	 *
	 * @param string $body    Client script as fetched from tracker.
	 * @param string $origin  Tracker origin the script was fetched from.
	 * @param string $js_url  The site's URL for tracker's client script.
	 * @param string $sjs_url The site's URL for tracker's server script.
	 */
	public static function rewrite_urls( string $body, string $origin, string $js_url, string $sjs_url ): string {
		$origin = untrailingslashit( $origin );
		$body   = str_replace( $origin . '/sjs', $sjs_url, $body );
		return str_replace( $origin . '/js', $js_url, $body );
	}

	/**
	 * The page URL and referrer tracker's script put on the /sjs request, read
	 * from the raw query string when the server provides it.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 *
	 * @return array{page_url:string, referer:string}
	 */
	private static function sjs_params( WP_REST_Request $request ): array {
		$raw = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed by parse_sjs_query(), which sanitizes the two values it returns as URLs.
		if ( '' !== $raw ) {
			return self::parse_sjs_query( $raw );
		}
		return self::parse_sjs_query( http_build_query( $request->get_query_params() ) );
	}

	/**
	 * Reads page_url and referer from a raw /sjs query string.
	 *
	 * The tracker script appends its own `?...` query to the /sjs URL. On sites
	 * with plain permalinks that URL is already `?rest_route=...`, so the
	 * script's `?` lands inside the query string (the route accepts that, see
	 * RestRoutes). Every literal `?` in the raw string is a separator, because
	 * the script URL-encodes the page URL and referrer, so the string is split
	 * on both `?` and `&`. tracker adds page_url and referer after the page's
	 * own parameters, so theirs win over any of the page's.
	 *
	 * @param string $raw Raw query string, without a leading `?`.
	 *
	 * @return array{page_url:string, referer:string}
	 */
	public static function parse_sjs_query( string $raw ): array {
		$params = array();
		parse_str( str_replace( '?', '&', $raw ), $params );

		$page_url = isset( $params['page_url'] ) && is_string( $params['page_url'] ) ? $params['page_url'] : '';
		$referer  = isset( $params['referer'] ) && is_string( $params['referer'] ) ? $params['referer'] : '';

		return array(
			'page_url' => self::sanitize_url( $page_url ),
			'referer'  => self::sanitize_url( $referer ),
		);
	}

	/**
	 * Keeps an http(s) URL as-is, apart from WordPress's URL cleaning, and
	 * drops anything else.
	 *
	 * @param string $url Raw URL.
	 */
	private static function sanitize_url( string $url ): string {
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}

	/**
	 * Whether tracker should be served: the site is connected and its
	 * tracking type includes cookie-based tracking.
	 */
	private static function enabled(): bool {
		return Options::is_connected() && Options::uses_cookie_based_tracking();
	}

	/**
	 * Sends a script that does nothing, so the page's <script> doesn't fail,
	 * and stops.
	 *
	 * @param string $reason Short reason, shown as a comment in the script.
	 */
	private static function send_noop( string $reason ): void {
		self::send_script( '/* GA Connector: ' . $reason . ' */' . "\n", 'no-store, max-age=0' );
	}

	/**
	 * Sends a JavaScript body with the given Cache-Control and stops,
	 * bypassing the REST API's JSON wrapping.
	 *
	 * @param string $body          JavaScript to send.
	 * @param string $cache_control Cache-Control header value.
	 */
	private static function send_script( string $body, string $cache_control ): void {
		nocache_headers();
		header_remove( 'Cache-Control' );
		header_remove( 'Pragma' );
		header_remove( 'Expires' );

		header( 'Content-Type: text/javascript; charset=utf-8' );
		header( 'Cache-Control: ' . $cache_control );
		header( 'X-Content-Type-Options: nosniff' );

		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JavaScript from GA Connector's tracker, or a fixed comment.
		exit;
	}
}
