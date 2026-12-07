<?php
/**
 * Serves the canonical tracker script with the {{PAGEVIEW_URL}} and
 * {{IDENTIFY_URL}} placeholders substituted.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Rest;

use GA_Connector\Api\TrackingApiClient;
use GA_Connector\Support\RestAddress;
use GA_Connector\Support\ScriptAttributes;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the first-party tracker JavaScript by proxying the upstream /js asset.
 */
final class JsProxyController {


	/**
	 * Streams the proxied tracker script to the browser.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public function handle( WP_REST_Request $request ): void {
		unset( $request );

		$client = new TrackingApiClient();
		$result = $client->get_js();

		$status = $result['status'];
		$body   = $result['body'];

		nocache_headers();

		if ( 200 !== $status || '' === $body ) {
			// Fail closed without breaking the page: send a no-op script so <script src=...> doesn't 404 hard.
			header( 'Content-Type: text/javascript; charset=utf-8' );
			header( 'Cache-Control: no-store, max-age=0' );
			echo "/* GA Connector: upstream tracker unavailable */\n";
			exit;
		}

		$body = str_replace(
			array( '{{PAGEVIEW_URL}}', '{{IDENTIFY_URL}}' ),
			array( RestAddress::url( RestAddress::PAGEVIEW ), RestAddress::url( RestAddress::IDENTIFY ) ),
			$body
		);

		// Replace WP no-cache headers with a short public cache; the tracker JS is safe to cache briefly.
		header_remove( 'Cache-Control' );
		header_remove( 'Pragma' );
		header_remove( 'Expires' );

		header( 'Content-Type: text/javascript; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'X-Content-Type-Options: nosniff' );

		// Bypass REST JSON wrapping by emitting the script directly.
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Upstream JavaScript body.
		exit;
	}

	/**
	 * Builds the full tracker <script> tag shown to customers for manual
	 * injection (GTM, consent banner, etc.), rendered escaped inside a
	 * <textarea> on the settings page for the user to copy. The plugin never
	 * enqueues or echoes this tag itself — auto-injection goes through
	 * wp_enqueue_script (see TrackerScript). It is loaded async and carries the
	 * shared optimizer opt-out attributes (see ScriptAttributes::optimizer()) so
	 * that when a consent tool or GTM writes it into the raw page HTML,
	 * HTML-rewriting caches (Cloudflare Rocket Loader, Autoptimize, etc.) leave
	 * it alone.
	 */
	public static function manual_script_tag(): string {
		$src = RestAddress::url( RestAddress::TRACK_JS );
		return sprintf(
      // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Manual-injection snippet string (GTM/consent), not a WP-enqueued asset.
			'<script src="%s" async %s></script>',
			esc_url( $src ),
			ScriptAttributes::optimizer()
		);
	}
}
