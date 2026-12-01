<?php
/**
 * Stores files sent with forms.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Uploads;

use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Plugin as Core;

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

		return array(
			'name' => $original,
			'file' => $this->relative( (string) $result['file'] ),
			'url'  => (string) $result['url'],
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
			'url'  => trailingslashit( $dirs['url'] ) . $filename,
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
	 * ignores .htaccess. The .htaccess also keeps the files out of search engines.
	 *
	 * @param string $root Absolute path of uploads/craftroq-forms.
	 * @param string $sub  Year/month folder being written to, e.g. 2026/12.
	 */
	public static function protect( string $root, string $sub = '' ): void {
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

		$htaccess = "Options -Indexes\n<IfModule mod_headers.c>\n\tHeader set X-Robots-Tag \"noindex, nofollow\"\n</IfModule>\n";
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

		self::protect( $root );

		foreach ( (array) glob( $root . '/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR ) as $year ) {
			self::protect( $root, basename( (string) $year ) );
			foreach ( (array) glob( $year . '/[0-9][0-9]', GLOB_ONLYDIR ) as $month ) {
				self::protect( $root, basename( (string) $year ) . '/' . basename( (string) $month ) );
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
