<?php
/**
 * Stores files sent with forms.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Uploads;

use CraftRoq\CRForms\Entries\Retention;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin as Core;
use CraftRoq\CRForms\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Files go to uploads/craftroq-forms/YYYY/MM with a random prefix, so their URLs
 * cannot be guessed. A stored file value is an array with the original
 * 'name', the 'file' path relative to the uploads folder, 'url', 'size' and
 * 'type'.
 */
final class Uploads {

	public const DIR = 'craftroq-forms';

	/**
	 * Option listing files no entry owns, with the time each may be deleted.
	 */
	public const ORPHANS_OPTION = 'crforms_orphan_files';

	/**
	 * Most orphan files tracked at once; the oldest go early beyond this.
	 */
	private const MAX_ORPHANS = 2000;

	/**
	 * admin-post action that serves protected files.
	 */
	public const DOWNLOAD_ACTION = 'crforms_file';

	/**
	 * Hooks cleanup and email attachments.
	 *
	 * @param Core $core CraftRoq Forms.
	 */
	public function register( Core $core ): void {
		add_action(
			'crforms_before_delete_entries',
			function ( array $ids ) use ( $core ): void {
				foreach ( $core->entries()->query(
					array(
						'ids'      => $ids,
						'status'   => 'any',
						'per_page' => 0,
					)
				) as $entry ) {
					foreach ( $entry->data as $item ) {
						foreach ( self::files_in( is_array( $item ) ? ( $item['value'] ?? null ) : null ) as $file ) {
							$this->delete( (string) ( $file['file'] ?? '' ) );
						}
					}
				}
			}
		);

		add_filter( 'crforms_notification_attachments', array( $this, 'attachments' ), 10, 4 );
		add_action( Retention::HOOK, array( $this, 'purge_orphans' ) );
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( $this, 'download' ) );
		add_action( 'admin_post_nopriv_' . self::DOWNLOAD_ACTION, 'auth_redirect' );

		// Rewrite the .htaccess when "Protect uploaded files" is switched.
		$switched = function ( $old, $new ): void {
			$old = is_array( $old ) ? $old : array();
			$new = is_array( $new ) ? $new : array();
			if ( ! empty( $old['protect_files'] ) || ! empty( $new['protect_files'] ) ) {
				self::protect( trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::DIR, '', ! empty( $new['protect_files'] ) );
			}
		};
		add_action( 'update_option_' . Settings::OPTION, $switched, 10, 2 );
		add_action( 'add_option_' . Settings::OPTION, fn( $option, $value ) => $switched( array(), $value ), 10, 2 );
	}

	/**
	 * Whether uploaded files are served only to managers.
	 */
	public static function protected_files(): bool {
		$plugin = crforms();

		// Read directly when the plugin is not booted yet, e.g. on activation.
		return (bool) ( $plugin ? $plugin->settings() : new Settings() )->get( 'protect_files' );
	}

	/**
	 * Link to a stored file: the download endpoint when files are protected,
	 * otherwise the file's own URL.
	 *
	 * @param array<string, mixed> $file Stored file value.
	 */
	public static function url( array $file ): string {
		$relative = (string) ( $file['file'] ?? '' );

		if ( '' === $relative ) {
			return (string) ( $file['url'] ?? '' );
		}

		if ( self::protected_files() ) {
			return self::download_url( $relative );
		}

		return trailingslashit( wp_upload_dir( null, false )['baseurl'] ) . ltrim( $relative, '/' );
	}

	/**
	 * URL of the endpoint that serves a stored file to managers.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 */
	public static function download_url( string $relative ): string {
		return add_query_arg(
			array(
				'action' => self::DOWNLOAD_ACTION,
				'file'   => rawurlencode( ltrim( $relative, '/' ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Streams a stored file to a manager.
	 */
	public function download(): void {
		if ( ! current_user_can( crforms_capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'craftroq-forms' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only and capability-checked; links in emails cannot carry a nonce.
		$relative = isset( $_GET['file'] ) && is_string( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
		$path     = '' !== $relative ? $this->path( $relative ) : '';

		if ( '' === $path || ! is_file( $path ) || 'index.php' === basename( $path ) || str_starts_with( basename( $path ), '.' ) ) {
			wp_die( esc_html__( 'This file does not exist.', 'craftroq-forms' ), 404 );
		}

		$type = (string) ( wp_check_filetype( $path )['type'] ?: 'application/octet-stream' );
		$name = (string) preg_replace( '/^[a-z0-9]{12}-/', '', basename( $path ) );

		// Only images open in the browser; anything else downloads, so an uploaded page cannot run here.
		$inline = in_array( $type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true );

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( array( '"', '\\' ), '', $name ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: sandbox' );

		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a file to the browser.
		exit;
	}

	/**
	 * Remembers files that no entry owns, so they are deleted once their email
	 * links have had time to be used.
	 *
	 * @param string[] $files Paths relative to the uploads folder.
	 */
	public function track_orphans( array $files ): void {
		/**
		 * Filters how many days files sent with a form that keeps no entry stay on the server.
		 *
		 * @param int $days Default 30. 0 keeps them forever.
		 */
		$days  = (int) apply_filters( 'crforms_orphan_file_days', 30 );
		$files = array_filter( array_map( 'strval', $files ) );

		if ( $days <= 0 || array() === $files ) {
			return;
		}

		$list    = get_option( self::ORPHANS_OPTION, array() );
		$list    = is_array( $list ) ? $list : array();
		$expires = time() + $days * DAY_IN_SECONDS;

		foreach ( $files as $file ) {
			$list[] = array(
				'file'    => $file,
				'expires' => $expires,
			);
		}

		// Bounded so the option stays small; past the cap the oldest files go now.
		$overflow = count( $list ) - self::MAX_ORPHANS;
		if ( $overflow > 0 ) {
			foreach ( array_splice( $list, 0, $overflow ) as $item ) {
				$this->delete( (string) ( $item['file'] ?? '' ) );
			}
		}

		update_option( self::ORPHANS_OPTION, array_values( $list ), false );
	}

	/**
	 * Deletes orphan files whose time is up. Runs with the daily cleanup.
	 */
	public function purge_orphans(): void {
		$list = get_option( self::ORPHANS_OPTION, array() );

		if ( ! is_array( $list ) || array() === $list ) {
			return;
		}

		$now  = time();
		$keep = array();

		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( (int) ( $item['expires'] ?? 0 ) > $now ) {
				$keep[] = $item;
				continue;
			}
			$this->delete( (string) ( $item['file'] ?? '' ) );
		}

		if ( array() === $keep ) {
			delete_option( self::ORPHANS_OPTION );
		} elseif ( count( $keep ) !== count( $list ) ) {
			update_option( self::ORPHANS_OPTION, $keep, false );
		}
	}

	/**
	 * Files a stored value holds: one file array, or a list of them.
	 *
	 * @param mixed $value Stored value.
	 * @return array<int, array<string, mixed>>
	 */
	public static function files_in( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		if ( isset( $value['file'] ) ) {
			return array( $value );
		}

		return array_values( array_filter( $value, fn( $item ) => is_array( $item ) && isset( $item['file'] ) ) );
	}

	/**
	 * Moves an uploaded file into the CraftRoq Forms folder.
	 *
	 * @param array<string, mixed> $upload  One entry of $_FILES.
	 * @param array<string, string> $mimes  Allowed extensions => MIME types.
	 * @return array<string, mixed>|\WP_Error Stored file value.
	 */
	public function move( array $upload, array $mimes ): array|\WP_Error {
		// An empty list means "anything WordPress allows" to wp_handle_upload().
		if ( ! $mimes ) {
			return new \WP_Error( 'upload_failed', __( 'This file type is not allowed.', 'craftroq-forms' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$original       = sanitize_file_name( (string) $upload['name'] );
		$upload['name'] = strtolower( wp_generate_password( 12, false ) ) . '-' . $original;

		$dir    = fn( array $dirs ) => $this->upload_dir( $dirs );
		add_filter( 'upload_dir', $dir );
		$result = wp_handle_upload(
			$upload,
			array(
				'test_form' => false,
				'mimes'     => $mimes,
			)
		);
		remove_filter( 'upload_dir', $dir );

		if ( isset( $result['error'] ) ) {
			return new \WP_Error( 'upload_failed', (string) $result['error'] );
		}

		$relative = $this->relative( (string) $result['file'] );

		return array(
			'name' => $original,
			'file' => $relative,
			'url'  => self::protected_files() ? self::download_url( $relative ) : (string) $result['url'],
			'size' => (int) filesize( (string) $result['file'] ),
			'type' => (string) $result['type'],
		);
	}

	/**
	 * Saves generated file contents, such as a signature image.
	 *
	 * @param string $contents File contents.
	 * @param string $name     File name.
	 * @param string $type     MIME type.
	 * @return array<string, mixed>|\WP_Error Stored file value.
	 */
	public function save( string $contents, string $name, string $type ): array|\WP_Error {
		$dirs = $this->upload_dir( wp_upload_dir() );

		if ( ! wp_mkdir_p( $dirs['path'] ) ) {
			return new \WP_Error( 'upload_failed', __( 'The file could not be saved.', 'craftroq-forms' ) );
		}

		$filename = wp_unique_filename( $dirs['path'], strtolower( wp_generate_password( 12, false ) ) . '-' . sanitize_file_name( $name ) );
		$path     = trailingslashit( $dirs['path'] ) . $filename;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing a generated image into uploads.
		if ( false === file_put_contents( $path, $contents ) ) {
			return new \WP_Error( 'upload_failed', __( 'The file could not be saved.', 'craftroq-forms' ) );
		}

		return array(
			'name' => sanitize_file_name( $name ),
			'file' => $this->relative( $path ),
			'url'  => self::protected_files() ? self::download_url( $this->relative( $path ) ) : trailingslashit( $dirs['url'] ) . $filename,
			'size' => strlen( $contents ),
			'type' => $type,
		);
	}

	/**
	 * Deletes a stored file. Only files inside the CraftRoq Forms folder.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 */
	public function delete( string $relative ): void {
		$base = wp_upload_dir()['basedir'];
		$path = realpath( trailingslashit( $base ) . ltrim( $relative, '/' ) );
		$root = realpath( trailingslashit( $base ) . self::DIR );

		if ( $path && $root && str_starts_with( $path, $root . DIRECTORY_SEPARATOR ) && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Absolute path of a stored file, or '' when it is outside the CraftRoq Forms folder.
	 *
	 * @param string $relative Path relative to the uploads folder.
	 */
	public function path( string $relative ): string {
		$base = wp_upload_dir()['basedir'];
		$path = realpath( trailingslashit( $base ) . ltrim( $relative, '/' ) );
		$root = realpath( trailingslashit( $base ) . self::DIR );

		return ( $path && $root && str_starts_with( $path, $root . DIRECTORY_SEPARATOR ) ) ? $path : '';
	}

	/**
	 * Attaches files of fields set to "attach to notifications".
	 *
	 * @param string[]             $attachments  Paths.
	 * @param array<string, mixed> $notification Notification.
	 * @param Form                 $form         Form.
	 * @param array<int, mixed>    $data         Entry values.
	 * @return string[]
	 */
	public function attachments( array $attachments, array $notification, Form $form, array $data ): array {
		foreach ( $form->fields as $field ) {
			if ( empty( $field['attach_to_email'] ) ) {
				continue;
			}

			$item = $data[ (int) $field['id'] ] ?? null;
			foreach ( self::files_in( is_array( $item ) ? ( $item['value'] ?? null ) : null ) as $file ) {
				$path = $this->path( (string) ( $file['file'] ?? '' ) );
				if ( '' !== $path ) {
					$attachments[] = $path;
				}
			}
		}

		return $attachments;
	}

	/**
	 * Points an upload at uploads/craftroq-forms/YYYY/MM and protects the folder.
	 *
	 * @param array<string, mixed> $dirs Upload directories.
	 * @return array<string, mixed>
	 */
	private function upload_dir( array $dirs ): array {
		$sub = '/' . self::DIR . '/' . gmdate( 'Y/m' );

		$dirs['subdir'] = $sub;
		$dirs['path']   = $dirs['basedir'] . $sub;
		$dirs['url']    = $dirs['baseurl'] . $sub;

		self::protect( $dirs['basedir'] . '/' . self::DIR, gmdate( 'Y/m' ) );

		return $dirs;
	}

	/**
	 * Keeps the folder and its year/month folders from being listed. An
	 * index.php in each folder works on every server, including nginx, which
	 * ignores .htaccess. The .htaccess also keeps the files out of search
	 * engines and, with "Protect uploaded files" on, blocks direct access on Apache.
	 *
	 * @param string    $root Absolute path of uploads/craftroq-forms.
	 * @param string    $sub  Year/month folder being written to, e.g. 2026/12.
	 * @param bool|null $deny Block direct access; null reads the setting.
	 */
	public static function protect( string $root, string $sub = '', ?bool $deny = null ): void {
		if ( ! wp_mkdir_p( $root ) ) {
			return;
		}

		$folders = array( $root );
		$path    = $root;
		foreach ( array_filter( explode( '/', $sub ) ) as $part ) {
			$path     .= '/' . $part;
			$folders[] = $path;
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Folder protection files.
		foreach ( $folders as $folder ) {
			if ( wp_mkdir_p( $folder ) && ! file_exists( $folder . '/index.php' ) ) {
				file_put_contents( $folder . '/index.php', "<?php\n// Silence is golden.\n" );
			}
		}

		// No "Options -Indexes": it makes every file here a 500 error on hosts that don't allow
		// overriding Options, and the index.php files above already stop folder listings.
		$htaccess = "<IfModule mod_headers.c>\n\tHeader set X-Robots-Tag \"noindex, nofollow\"\n</IfModule>\n";
		if ( $deny ?? self::protected_files() ) {
			$htaccess .= "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		if ( ! file_exists( $root . '/.htaccess' ) || file_get_contents( $root . '/.htaccess' ) !== $htaccess ) {
			file_put_contents( $root . '/.htaccess', $htaccess );
		}
		// phpcs:enable
	}

	/**
	 * Adds the folder protection to every year/month folder that already
	 * exists. Runs on upgrade.
	 */
	public static function protect_existing(): void {
		$root = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::DIR;

		if ( ! is_dir( $root ) ) {
			return;
		}

		// Read this site's own setting: the plugin's cached settings belong to the site the request
		// started on, and this runs for every site of a network on activation.
		$deny = (bool) ( new Settings() )->get( 'protect_files' );

		self::protect( $root, '', $deny );

		foreach ( (array) glob( $root . '/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR ) as $year ) {
			self::protect( $root, basename( (string) $year ), $deny );
			foreach ( (array) glob( $year . '/[0-9][0-9]', GLOB_ONLYDIR ) as $month ) {
				self::protect( $root, basename( (string) $year ) . '/' . basename( (string) $month ), $deny );
			}
		}
	}

	/**
	 * Path relative to the uploads folder.
	 *
	 * @param string $path Absolute path.
	 */
	private function relative( string $path ): string {
		$base = trailingslashit( wp_normalize_path( wp_upload_dir()['basedir'] ) );

		return ltrim( str_replace( $base, '', wp_normalize_path( $path ) ), '/' );
	}
}
