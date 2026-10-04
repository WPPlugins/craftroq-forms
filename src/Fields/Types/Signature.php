<?php
/**
 * Signature field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Uploads\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * A drawn signature, sent as a PNG data URL and stored as an image file.
 */
final class Signature extends FieldType {

	private const MAX_BYTES = 512000;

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
		return 'signature';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Signature', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'pen';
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
		return 260;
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
	public function initial_value( array $field ): mixed {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		$raw = is_string( $raw ) ? trim( $raw ) : '';

		return str_starts_with( $raw, 'data:image/png;base64,' ) ? $raw : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding the signature image.
		$png = base64_decode( substr( (string) $value, 22 ), true );

		if ( false === $png || strlen( $png ) > self::MAX_BYTES || ! str_starts_with( $png, "\x89PNG\r\n\x1a\n" ) ) {
			return new \WP_Error( 'invalid_signature', __( 'Please sign again.', 'craftroq-forms' ) );
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function persist( array $field, mixed $value, Form $form ): mixed {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Validated PNG data.
		$png = (string) base64_decode( substr( (string) $value, 22 ), true );

		return $this->uploads->save( $png, 'signature.png', 'image/png' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_empty( mixed $value ): bool {
		return '' === $value || array() === $value || null === $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return is_array( $value ) ? (string) ( $value['url'] ?? '' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		if ( ! is_array( $value ) || empty( $value['url'] ) ) {
			return '';
		}

		return sprintf( '<img src="%1$s" alt="%2$s" style="max-width:320px;height:auto;border:1px solid #e5e7eb;border-radius:4px;background:#fff">', esc_url( (string) $value['url'] ), esc_attr__( 'Signature', 'craftroq-forms' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return sprintf(
			'<div class="crforms-signature"><canvas class="crforms-signature__pad" width="600" height="180" role="img" aria-label="%1$s"></canvas><span class="crforms-signature__hint" aria-hidden="true">%4$s</span><input%2$s><button type="button" class="crforms-signature__clear">%3$s</button></div>',
			esc_attr__( 'Signature pad', 'craftroq-forms' ),
			self::attributes(
				array(
					'type'     => 'hidden',
					'id'       => $ctx['id'],
					'name'     => $ctx['name'],
					'value'    => is_string( $value ) ? $value : '',
					'class'    => 'crforms-signature__data',
					'data-req' => ! empty( $ctx['aria']['required'] ) ? '1' : null,
				)
			),
			esc_html__( 'Clear', 'craftroq-forms' ),
			esc_html__( 'Sign here with your mouse or finger', 'craftroq-forms' )
		);
	}
}
