<?php
/**
 * Lightweight debug logger. When the plugin's debug mode is enabled, writes
 * structured lines to the PHP error log (e.g. wp-content/debug.log when
 * WP_DEBUG_LOG is on). A no-op otherwise.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Writes structured debug lines to the PHP error log when the plugin's
 * debug-mode setting is enabled, and is a no-op otherwise.
 */
final class DebugLogger {


	/**
	 * Whether debug logging is active. Mirrors the plugin's debug-mode setting.
	 */
	public static function enabled(): bool {
		return Options::debug_mode();
	}

	/**
	 * Writes a single log line when debug mode is enabled; otherwise a no-op.
	 * The optional context is appended as compact JSON.
	 *
	 * @param string              $message Message to log.
	 * @param array<string,mixed> $context Structured data to append.
	 */
	public static function log( string $message, array $context = array() ): void {
		if ( ! self::enabled() ) {
			return;
		}

		$line = '[GA Connector] ' . $message;

		if ( array() !== $context ) {
			$encoded = wp_json_encode( $context );
			if ( false !== $encoded ) {
				$line .= ' ' . $encoded;
			}
		}

		error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated on the plugin debug-mode setting.
	}
}
