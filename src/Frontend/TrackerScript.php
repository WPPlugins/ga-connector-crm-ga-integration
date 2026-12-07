<?php
/**
 * Enqueues the proxied tracker script (auto-injection mode) and re-asserts its
 * cache/optimizer opt-out attributes through the script_loader_tag filter so
 * other plugins cannot defer, combine, minify, or strip it.
 *
 * This is track, the server-side script. tracker, the cookie-based script, is
 * loaded by CookieTrackerScript.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Frontend;

use GA_Connector\Support\Options;
use GA_Connector\Support\RestAddress;
use GA_Connector\Support\ScriptAttributes;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the proxied tracker script in auto-injection mode and re-asserts its
 * cache/optimizer opt-out attributes via the script_loader_tag filter.
 */
final class TrackerScript {


	public const HANDLE = 'ga_connector';

	/**
	 * Hooks the script enqueue and the tag-attribute filter.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		// Priority 999999 so our attributes survive other plugins' script_loader_tag filters.
		add_filter( 'script_loader_tag', array( $this, 'filter_tag' ), 999999, 3 );
	}

	/**
	 * Enqueues the tracker script unless tracking is off, the tracking type
	 * leaves track out, or injection is manual.
	 */
	public function enqueue(): void {
		if ( ! Options::is_connected() || ! Options::uses_smart_tracking() ) {
			return;
		}

		// Manual injection: the customer loads the tag themselves (GTM / consent banner).
		if ( Options::manual_injection() ) {
			return;
		}

		// Pass a boolean $in_footer (not the array form) so the tracker loads in
		// the head on every supported version. The array form of this argument
		// only exists in WP 6.3+; on older WP an array evaluates as a truthy
		// $in_footer and would push the tracker into the footer.
		wp_enqueue_script(
			self::HANDLE,
			RestAddress::url( RestAddress::TRACK_JS ),
			array(),
			GA_CONNECTOR_VERSION,
			false
		);
	}

	/**
	 * Inject `async` plus the shared optimizer opt-out attributes into the
	 * tracker's <script> tag. The `async` strategy argument requires WP 6.3+,
	 * so it is applied here instead to keep the WP 5.7+ support floor.
	 *
	 * @param string $tag    The full <script> tag markup.
	 * @param string $handle Script handle being filtered.
	 * @param string $src    Script source URL.
	 *
	 * @return string
	 */
	public function filter_tag( string $tag, string $handle, string $src ): string {
		unset( $src );

		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		// Idempotent: leave the tag alone if the attributes are already present.
		if ( false !== strpos( $tag, 'data-cfasync' ) ) {
			return $tag;
		}

		$attributes = ScriptAttributes::optimizer() . ' ';

		return preg_replace( '/<script\s/', '<script ' . $attributes, $tag, 1 );
	}
}
