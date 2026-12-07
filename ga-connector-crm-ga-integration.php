<?php
/**
 * Plugin Name:       GA Connector – CRM & GA integration
 * Description:       Connect your CRM with Google Analytics and find out where your sales are really coming from.
 * Version:           0.10.0
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Author:            GA Connector
 * Author URI:        https://gaconnector.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ga-connector-crm-ga-integration
 * Domain Path:       /languages
 *
 * @package GA_Connector
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( defined( 'GA_CONNECTOR_VERSION' ) ) {
	return;
}

define( 'GA_CONNECTOR_VERSION', '0.10.0' );
define( 'GA_CONNECTOR_PLUGIN_FILE', __FILE__ );
define( 'GA_CONNECTOR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GA_CONNECTOR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GA_CONNECTOR_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

if ( ! defined( 'GA_CONNECTOR_REST_NAMESPACE' ) ) {
	define( 'GA_CONNECTOR_REST_NAMESPACE', 'ga_connector' );
}

require_once GA_CONNECTOR_PLUGIN_DIR . 'src/Autoloader.php';
\GA_Connector\Autoloader::register();

register_activation_hook( __FILE__, array( \GA_Connector\Plugin::class, 'on_activate' ) );
register_deactivation_hook( __FILE__, array( \GA_Connector\Plugin::class, 'on_deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		\GA_Connector\Plugin::instance()->boot();
	}
);
