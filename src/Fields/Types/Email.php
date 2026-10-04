<?php
/**
 * Email field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Email address, validated with is_email().
 */
class Email extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Email', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'mail';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 30;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function autocomplete( array $field ): string {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_attributes( array $field ): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		return is_scalar( $raw ) ? trim( (string) $raw ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$email = sanitize_email( (string) $value );

		if ( ! is_email( $email ) || $email !== $value ) {
			return new \WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'craftroq-forms' ) );
		}

		return $email;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		$email = sanitize_email( (string) $value );

		return '' !== $email ? sprintf( '<a href="mailto:%1$s">%2$s</a>', esc_attr( $email ), esc_html( $email ) ) : '';
	}
}
