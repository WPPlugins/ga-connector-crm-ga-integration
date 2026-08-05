<?php
/**
 * Shared HTML attributes that opt our script tags out of caching/optimization
 * plugins. Used by both the tracker tag and the inline __gacSettings block.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Provides the shared cache/optimizer opt-out attributes for the plugin's
 * script tags, in both associative-array and serialized HTML-string forms.
 */
final class ScriptAttributes {


	/**
	 * The single source of truth for the cache/optimizer opt-out attributes
	 * shared by the tracker tag and the inline __gacSettings block, so neither is
	 * moved, combined, minified, deferred, or stripped by caching/optimization
	 * plugins. Returned in the associative-array form expected by the
	 * `wp_inline_script_attributes` filter (WP 5.7+); value-less boolean
	 * attributes are represented with `true`. optimizer() serializes this same
	 * list to an HTML attribute string.
	 *
	 * - data-cfasync="false"      Cloudflare Rocket Loader: skip this script.
	 * - data-no-optimize="1"      LiteSpeed: skip combine/optimize.
	 * - data-noptimize="1"        Autoptimize: skip aggregation/minification.
	 * - data-no-minify="1"        LiteSpeed: skip JS minification.
	 * - data-no-defer="1"         LiteSpeed: skip deferred loading.
	 * - data-no-delay-js          WP-Optimize: exclude from delay-JS (run-on-interaction).
	 * - data-wpfc-render="false"  WP Fastest Cache: leave the tag untouched.
	 * - data-pagespeed-no-defer   Google mod_pagespeed: do not defer.
	 *
	 * WP Rocket is NOT handled here: it ignores HTML attributes (its `nowprocket`
	 * opt-out is a URL query parameter, not a tag attribute) and matches URL /
	 * content patterns instead. Those exclusions are registered in
	 * GA_Connector\Frontend\CacheOptimization.
	 *
	 * @return array<string, string|bool>
	 */
	public static function optimizer_attributes(): array {
		return array(
			'data-cfasync'            => 'false',
			'data-no-optimize'        => '1',
			'data-noptimize'          => '1',
			'data-no-minify'          => '1',
			'data-no-defer'           => '1',
			'data-no-delay-js'        => true,
			'data-wpfc-render'        => 'false',
			'data-pagespeed-no-defer' => true,
		);
	}

	/**
	 * The opt-out attributes from optimizer_attributes() serialized to an HTML
	 * attribute string (e.g. `data-cfasync="false" ... data-no-delay-js`), for
	 * contexts that build a raw <script> tag rather than using the
	 * wp_inline_script_attributes filter. Boolean `true` values render as
	 * value-less attributes.
	 */
	public static function optimizer(): string {
		$parts = array();
		foreach ( self::optimizer_attributes() as $name => $value ) {
			$parts[] = ( true === $value ) ? $name : sprintf( '%s="%s"', $name, $value );
		}
		return implode( ' ', $parts );
	}
}
