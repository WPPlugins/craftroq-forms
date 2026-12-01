<?php
/**
 * Plugin Name:       CraftRoq Forms
 * Plugin URI:        https://www.craftroq.com/product/craftroq-forms/
 * Description:       Drag-and-drop form builder for contact forms, surveys and lead capture, with stored entries, email notifications and spam protection.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            CraftRoq
 * Author URI:        https://craftroq.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       craftroq-forms
 * Domain Path:       /languages
 *
 * @package CraftRoq\CRForms
 */

defined( 'ABSPATH' ) || exit;

// WordPress checks "Requires PHP" on activation only. A later PHP downgrade would
// otherwise fatal the whole site on the first enum or readonly property.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			wp_admin_notice(
				esc_html__( 'CraftRoq Forms requires PHP 8.1 or newer and is not running.', 'craftroq-forms' ),
				array( 'type' => 'error' )
			);
		}
	);
	return;
}

define( 'CRFORMS_VERSION', '1.1.0' );
define( 'CRFORMS_FILE', __FILE__ );
define( 'CRFORMS_DIR', __DIR__ );

if ( ! defined( 'CRFORMS_PRO_URL' ) ) {
	define( 'CRFORMS_PRO_URL', 'https://www.craftroq.com/product/craftroq-forms-pro/' );
}

spl_autoload_register(
	function ( string $class_name ): void {
		$prefix = 'CraftRoq\\CRForms\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';

		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

require_once __DIR__ . '/src/functions.php';

register_activation_hook(
	__FILE__,
	function (): void {
		global $wpdb;
		( new CraftRoq\CRForms\Installer( $wpdb ) )->install();
	}
);

register_deactivation_hook( __FILE__, array( CraftRoq\CRForms\Entries\Retention::class, 'unschedule' ) );

add_action(
	'plugins_loaded',
	function (): void {
		CraftRoq\CRForms\Plugin::boot( __FILE__ );
	}
);
