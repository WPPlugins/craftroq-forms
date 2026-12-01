<?php
/**
 * Removes plugin data on uninstall, if the site owner opted in.
 *
 * @package CraftRoq\CRForms
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Settings.php';
require_once __DIR__ . '/src/Installer.php';
require_once __DIR__ . '/src/Entries/Retention.php';
require_once __DIR__ . '/src/Notifications/Smtp.php';
require_once __DIR__ . '/src/Uploads/Uploads.php';
require_once __DIR__ . '/src/Admin/ReviewNotice.php';

if ( ( new CraftRoq\CRForms\Settings() )->delete_data_on_uninstall() ) {
	global $wpdb;
	( new CraftRoq\CRForms\Installer( $wpdb ) )->uninstall();
}
