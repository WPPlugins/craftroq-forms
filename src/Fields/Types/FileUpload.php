<?php
/**
 * File upload field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Uploads\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * One or more files, limited by type and size. Files are checked when the
 * form is validated and only moved into place once the whole submission is valid.
 */
final class FileUpload extends FieldType {

	/**
	 * Constructor.
	 *
	 * @param Uploads $uploads File storage.
	 */
	public function __construct( private Uploads $uploads ) {}

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'file';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'File Upload', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'upload';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'fancy';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 220;
	}

	/**
	 * {@inheritDoc}
	 */
	public function accepts_files(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'label', 'description', 'required', 'width', 'css_class', 'hide_label' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'extensions'      => array(
				'type'  => 'text',
				'label' => __( 'Allowed file types', 'craftroq-forms' ),
				'help'  => __( 'Extensions separated by commas. Only types WordPress allows for uploads are accepted.', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'max_size'        => array(
				'type'  => 'number',
				'label' => __( 'Maximum file size (MB)', 'craftroq-forms' ),
				'min'   => 0,
				'step'  => 0.5,
				'help'  => __( 'Your server allows up to the PHP upload limit.', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'multiple'        => array(
				'type'  => 'checkbox',
				'label' => __( 'Allow several files', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'max_files'       => array(
				'type'  => 'number',
				'label' => __( 'Maximum number of files', 'craftroq-forms' ),
				'min'   => 1,
				'max'   => 20,
				'show'  => array( 'multiple' => array( 'true' ) ),
				'tab'   => 'general',
			),
			'attach_to_email' => array(
				'type'  => 'checkbox',
				'label' => __( 'Attach files to notification emails', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'extensions'      => 'jpg, jpeg, png, gif, pdf, doc, docx, txt',
			'max_size'        => 5,
			'multiple'        => false,
			'max_files'       => 3,
			'attach_to_email' => false,
		);
	}

	/**
	 * Allowed extensions => MIME types: the field's list, limited to what WordPress allows.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<string, string>
	 */
	private function mimes( array $field ): array {
		$wanted  = array_filter( array_map( fn( $ext ) => strtolower( trim( $ext, " .\t" ) ), explode( ',', (string) ( $field['extensions'] ?? '' ) ) ) );
		$allowed = array();

		foreach ( get_allowed_mime_types() as $exts => $mime ) {
			foreach ( explode( '|', $exts ) as $ext ) {
				if ( in_array( $ext, $wanted, true ) ) {
					$allowed[ $ext ] = $mime;
				}
			}
		}

		return $allowed;
	}

	/**
	 * Largest allowed size in bytes.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private function max_bytes( array $field ): int {
		$limit = wp_max_upload_size();
		$size  = (float) ( $field['max_size'] ?? 0 ) * MB_IN_BYTES;

		return (int) ( $size > 0 ? min( $size, $limit ) : $limit );
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$files = isset( $raw['tmp_name'] ) ? array( $raw ) : $raw;

		return array_values(
			array_filter(
				$files,
				fn( $file ) => is_array( $file ) && isset( $file['error'], $file['tmp_name'] ) && UPLOAD_ERR_NO_FILE !== (int) $file['error']
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$files = (array) $value;
		$max   = ! empty( $field['multiple'] ) ? max( 1, (int) ( $field['max_files'] ?? 1 ) ) : 1;
		$mimes = $this->mimes( $field );
		$bytes = $this->max_bytes( $field );

		if ( count( $files ) > $max ) {
			/* translators: %d: maximum number of files */
			return new \WP_Error( 'too_many_files', sprintf( _n( 'Please choose no more than %d file.', 'Please choose no more than %d files.', $max, 'craftroq-forms' ), $max ) );
		}

		// With no usable types, WordPress would accept every type it allows, so take nothing.
		if ( $files && ! $mimes ) {
			return new \WP_Error( 'wrong_type', __( 'This form does not accept files right now.', 'craftroq-forms' ) );
		}

		foreach ( $files as $file ) {
			if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
				return new \WP_Error( 'upload_error', in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? $this->size_message( $bytes ) : __( 'The file could not be uploaded. Please try again.', 'craftroq-forms' ) );
			}

			if ( ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
				return new \WP_Error( 'upload_error', __( 'The file could not be uploaded. Please try again.', 'craftroq-forms' ) );
			}

			if ( (int) $file['size'] > $bytes ) {
				return new \WP_Error( 'too_large', $this->size_message( $bytes ) );
			}

			$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], (string) $file['name'], $mimes );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				/* translators: %s: allowed file extensions */
				return new \WP_Error( 'wrong_type', sprintf( __( 'Please upload one of these file types: %s.', 'craftroq-forms' ), implode( ', ', array_keys( $mimes ) ) ) );
			}
		}

		return $files;
	}

	/**
	 * Size error message.
	 *
	 * @param int $bytes Limit.
	 */
	private function size_message( int $bytes ): string {
		/* translators: %s: maximum file size */
		return sprintf( __( 'Each file must be smaller than %s.', 'craftroq-forms' ), size_format( $bytes ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function persist( array $field, mixed $value, Form $form ): mixed {
		$stored = array();

		foreach ( (array) $value as $file ) {
			$moved = $this->uploads->move( $file, $this->mimes( $field ) );

			if ( is_wp_error( $moved ) ) {
				// Roll back files already moved for this field.
				foreach ( $stored as $done ) {
					$this->uploads->delete( (string) $done['file'] );
				}
				return $moved;
			}

			$stored[] = $moved;
		}

		return $stored;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_empty( mixed $value ): bool {
		return array() === (array) $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return implode( "\n", array_map( fn( $file ) => (string) ( $file['url'] ?? '' ), Uploads::files_in( $value ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		$links = array_map(
			fn( $file ) => sprintf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a> <small>(%3$s)</small>', esc_url( (string) ( $file['url'] ?? '' ) ), esc_html( (string) ( $file['name'] ?? '' ) ), esc_html( size_format( (int) ( $file['size'] ?? 0 ) ) ) ),
			Uploads::files_in( $value )
		);

		return implode( '<br>', $links );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$multiple = ! empty( $field['multiple'] );
		$exts     = array_keys( $this->mimes( $field ) );
		$bytes    = $this->max_bytes( $field );

		$input = '<input' . self::attributes(
			array_merge(
				array(
					'type'           => 'file',
					'id'             => $ctx['id'],
					'name'           => $multiple ? $ctx['name'] . '[]' : $ctx['name'],
					'class'          => 'crforms-input crforms-file',
					'multiple'       => $multiple,
					'accept'         => implode( ',', array_map( fn( $ext ) => '.' . $ext, $exts ) ),
					'data-max-size'  => $bytes,
					'data-max-files' => $multiple ? max( 1, (int) ( $field['max_files'] ?? 1 ) ) : 1,
				),
				$ctx['aria']
			)
		) . '>';

		$hint = sprintf(
			/* translators: 1: allowed extensions, 2: maximum size */
			__( '%1$s · up to %2$s', 'craftroq-forms' ),
			strtoupper( implode( ', ', $exts ) ),
			size_format( $bytes )
		);

		$title = $multiple
			/* translators: %s: "browse" link text */
			? sprintf( __( 'Drag files here or %s', 'craftroq-forms' ), '<u>' . esc_html__( 'browse', 'craftroq-forms' ) . '</u>' )
			/* translators: %s: "browse" link text */
			: sprintf( __( 'Drag a file here or %s', 'craftroq-forms' ), '<u>' . esc_html__( 'browse', 'craftroq-forms' ) . '</u>' );

		return sprintf(
			'<div class="crforms-file-wrap"><label class="crforms-dropzone" for="%1$s"><span class="crforms-dropzone__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></svg></span><span class="crforms-dropzone__title">%2$s</span><span class="crforms-file-hint">%3$s</span>%4$s</label><ul class="crforms-file-list" aria-live="polite"></ul></div>',
			esc_attr( $ctx['id'] ),
			wp_kses( $title, array( 'u' => array() ) ),
			esc_html( $hint ),
			$input
		);
	}
}
