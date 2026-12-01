<?php
/**
 * Creates and removes the plugin's database tables.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms;

defined( 'ABSPATH' ) || exit;

// Creating and dropping the plugin's own tables is what this class is for.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Schema management.
 */
final class Installer {

	public const DB_VERSION = '4';
	public const OPTION     = 'crforms_db_version';

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb Database connection.
	 */
	public function __construct( private \wpdb $wpdb ) {}

	/**
	 * Runs install() when the stored schema version is out of date.
	 */
	public function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::DB_VERSION ) {
			$this->install();
		}
	}

	/**
	 * Creates or updates the tables.
	 */
	public function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $this->wpdb->get_charset_collate();
		$prefix  = $this->wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$prefix}crforms_forms (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				title varchar(255) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'publish',
				fields longtext NOT NULL,
				settings longtext NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status)
			) $charset;
			CREATE TABLE {$prefix}crforms_entries (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				form_id bigint(20) unsigned NOT NULL DEFAULT 0,
				status varchar(20) NOT NULL DEFAULT 'unread',
				starred tinyint(1) NOT NULL DEFAULT 0,
				data longtext NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ip varchar(45) NOT NULL DEFAULT '',
				user_agent varchar(255) NOT NULL DEFAULT '',
				source_url text NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY form_status (form_id,status),
				KEY created_at (created_at)
			) $charset;
			CREATE TABLE {$prefix}crforms_entrymeta (
				meta_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				crforms_entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
				meta_key varchar(255) DEFAULT NULL,
				meta_value longtext,
				PRIMARY KEY  (meta_id),
				KEY crforms_entry_id (crforms_entry_id),
				KEY meta_key (meta_key(191))
			) $charset;
			CREATE TABLE {$prefix}crforms_drafts (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				form_id bigint(20) unsigned NOT NULL DEFAULT 0,
				token_hash char(64) NOT NULL DEFAULT '',
				data longtext NOT NULL,
				email varchar(100) NOT NULL DEFAULT '',
				emails_sent tinyint(3) unsigned NOT NULL DEFAULT 0,
				page_url text NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY token_hash (token_hash),
				KEY form_id (form_id),
				KEY email (email),
				KEY expires_at (expires_at)
			) $charset;"
		);

		( new Settings() )->upgrade_secrets();
		Uploads\Uploads::protect_existing();
		update_option( self::OPTION, self::DB_VERSION );
		add_option( Admin\ReviewNotice::INSTALLED_OPTION, time(), '', false );
	}

	/**
	 * Drops the tables and deletes every option, transient and uploaded file the plugin stores.
	 */
	public function uninstall(): void {
		$wpdb = $this->wpdb;

		foreach ( array( 'crforms_drafts', 'crforms_entrymeta', 'crforms_entries', 'crforms_forms' ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}

		delete_option( self::OPTION );
		delete_option( Settings::OPTION );
		delete_option( Notifications\Smtp::LOG_OPTION );
		delete_option( Admin\ReviewNotice::INSTALLED_OPTION );
		delete_metadata( 'user', 0, Admin\ReviewNotice::USER_META, '', true );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_crforms_' ) . '%', $wpdb->esc_like( '_transient_timeout_crforms_' ) . '%' ) );
		wp_clear_scheduled_hook( Entries\Retention::HOOK );

		// Files visitors uploaded with their entries.
		$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . Uploads\Uploads::DIR;
		if ( is_dir( $dir ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			global $wp_filesystem;
			if ( WP_Filesystem() && $wp_filesystem ) {
				$wp_filesystem->delete( $dir, true );
			}
		}
	}
}
