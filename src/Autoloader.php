<?php
/**
 * PSR-4 style autoloader for the GA Connector plugin.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-4 style autoloader that maps GA_Connector\ namespaced class names to
 * files under the plugin's src/ directory.
 */
final class Autoloader {


	private const PREFIX = 'GA_Connector\\';

	/**
	 * Registers the autoloader with the SPL autoload stack.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Includes the file backing a GA_Connector\ class when it is readable.
	 *
	 * @param string $class_name Fully-qualified class name being loaded.
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
		$file     = GA_CONNECTOR_PLUGIN_DIR . 'src' . DIRECTORY_SEPARATOR . $relative . '.php';

		if ( is_readable( $file ) ) {
			include_once $file;
		}
	}
}
