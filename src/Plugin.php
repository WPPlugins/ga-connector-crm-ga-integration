<?php
/**
 * Main plugin bootstrap.
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

namespace GA_Connector;

use GA_Connector\Frontend\CacheOptimization;
use GA_Connector\Frontend\ContextInjector;
use GA_Connector\Frontend\CookieTrackerScript;
use GA_Connector\Frontend\TrackerScript;
use GA_Connector\Rest\RestRoutes;
use GA_Connector\Settings\SettingsPage;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton bootstrap that wires the plugin's frontend, REST, and settings
 * components together and exposes activation/deactivation hooks.
 */
final class Plugin {


	/**
	 * Shared singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Returns the shared plugin instance, creating it on first use.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to enforce the singleton.
	 */
	private function __construct() {
	}

	/**
	 * Registers all plugin components exactly once.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		( new ContextInjector() )->register();
		( new TrackerScript() )->register();
		( new CookieTrackerScript() )->register();
		( new CacheOptimization() )->register();
		( new RestRoutes() )->register();
		( new SettingsPage() )->register();
	}

	/**
	 * Activation hook. No-op; options are created lazily on first save.
	 */
	public static function on_activate(): void {
		// Nothing required at activation time; options are created lazily on first save.
	}

	/**
	 * Deactivation hook. Leaves options in place; uninstall.php handles cleanup.
	 */
	public static function on_deactivate(): void {
		// Leave options in place; uninstall.php handles cleanup on removal.
	}
}
