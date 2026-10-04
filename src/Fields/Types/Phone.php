<?php
/**
 * Phone field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Phone number. Accepts international formats: digits, spaces, +, -, ., ( and ).
 */
class Phone extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'phone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Phone', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'phone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 90;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'tel';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function autocomplete( array $field ): string {
		return 'tel';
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
		return array( 'inputmode' => 'tel' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$digits = preg_replace( '/\D/', '', (string) $value );

		if ( ! preg_match( '/^[0-9+().\-\s]+$/', (string) $value ) || strlen( (string) $digits ) < 5 || strlen( (string) $digits ) > 20 ) {
			return new \WP_Error( 'invalid_phone', __( 'Please enter a valid phone number.', 'craftroq-forms' ) );
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		$tel = preg_replace( '/[^0-9+]/', '', (string) $value );

		return '' !== $tel ? sprintf( '<a href="tel:%1$s">%2$s</a>', esc_attr( (string) $tel ), esc_html( (string) $value ) ) : '';
	}
}
