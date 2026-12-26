<?php
/**
 * Plugin Name:       Agency Lead Bridge
 * Description:       A lead form with an instant self-pay estimate that delivers every lead to a Make.com webhook.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.2
 * Author:            Diego Facundo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agency-lead-bridge
 *
 * @package AgencyLeadBridge
 */

declare( strict_types=1 );

namespace AgencyLeadBridge;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.1.0';
const PLUGIN_FILE = __FILE__;

// Maps AgencyLeadBridge\Rest_Controller to includes/class-rest-controller.php.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$slug = strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) );
		$file = __DIR__ . '/includes/class-' . $slug . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Deactivation keeps all data on purpose. Only uninstall.php removes it.
register_activation_hook( __FILE__, array( Settings::class, 'install_defaults' ) );

( new Rest_Controller() )->register_hooks();
( new Shortcode() )->register_hooks();

if ( is_admin() ) {
	( new Admin_Page() )->register_hooks();
}
