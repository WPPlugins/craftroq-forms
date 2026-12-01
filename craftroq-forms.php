<?php
/**
 * Plugin Name:       CraftRoq Forms
 * Plugin URI:        https://www.craftroq.com/product/craftroq-forms/
 * Description:       Drag-and-drop form builder for contact forms, surveys and lead capture, with stored entries, email notifications and spam protection.
 * Version:           1.3.0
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

define( 'CRFORMS_VERSION', '1.3.0' );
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

// Tables are per site, so network activation installs them on every site.
register_activation_hook(
	__FILE__,
	function ( bool $network_wide = false ): void {
		global $wpdb;
		$install = function () use ( $wpdb ): void {
			( new CraftRoq\CRForms\Installer( $wpdb ) )->install();
		};
		$network_wide ? CraftRoq\CRForms\Installer::for_each_site( $install ) : $install();
	}
);

register_deactivation_hook(
	__FILE__,
	function ( bool $network_wide = false ): void {
		$network_wide ? CraftRoq\CRForms\Installer::for_each_site( array( CraftRoq\CRForms\Installer::class, 'unschedule' ) ) : CraftRoq\CRForms\Installer::unschedule();
	}
);

// A site added to a network where the plugin is network-active gets its tables right away.
add_action(
	'wp_initialize_site',
	function ( WP_Site $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( __FILE__ ) ) ) {
			return;
		}
		global $wpdb;
		switch_to_blog( (int) $site->blog_id );
		( new CraftRoq\CRForms\Installer( $wpdb ) )->install();
		restore_current_blog();
	},
	200
);

// Deleting a site from the network drops its tables too.
add_filter(
	'wpmu_drop_tables',
	function ( array $tables, int $site_id ): array {
		global $wpdb;
		$prefix = $wpdb->get_blog_prefix( $site_id );
		foreach ( array( 'crforms_forms', 'crforms_entries', 'crforms_entrymeta', 'crforms_drafts' ) as $table ) {
			$tables[] = $prefix . $table;
		}
		return $tables;
	},
	10,
	2
);

add_action(
	'plugins_loaded',
	function (): void {
		CraftRoq\CRForms\Plugin::boot( __FILE__ );
	}
);
