<?php
/**
 * Single line text field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Single line text. Also the base for email, URL, phone and number inputs.
 */
class Text extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Single Line Text', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'type';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 10;
	}

	/**
	 * HTML input type.
	 */
	protected function input_type(): string {
		return 'text';
	}

	/**
	 * Browser autocomplete hint.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	protected function autocomplete( array $field ): string {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'max_length' => array(
				'type'  => 'number',
				'label' => __( 'Maximum characters', 'craftroq-forms' ),
				'help'  => __( 'Leave empty for no limit.', 'craftroq-forms' ),
				'min'   => 0,
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * Extra attributes for the input.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<string, mixed>
	 */
	protected function input_attributes( array $field ): array {
		$max = (int) ( $field['max_length'] ?? 0 );

		return array( 'maxlength' => $max > 0 ? $max : null );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$attributes = array_merge(
			array(
				'type'         => $this->input_type(),
				'id'           => $ctx['id'],
				'name'         => $ctx['name'],
				'value'        => is_scalar( $value ) ? (string) $value : '',
				'class'        => 'crforms-input',
				'placeholder'  => $field['placeholder'] ?? '',
				'autocomplete' => $this->autocomplete( $field ),
			),
			$this->input_attributes( $field ),
			$ctx['aria']
		);

		return '<input' . self::attributes( $attributes ) . '>';
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$max = (int) ( $field['max_length'] ?? 0 );

		if ( $max > 0 && mb_strlen( (string) $value ) > $max ) {
			/* translators: %d: maximum number of characters */
			return new \WP_Error( 'too_long', sprintf( _n( 'Please use %d character or fewer.', 'Please use %d characters or fewer.', $max, 'craftroq-forms' ), $max ) );
		}

		return $value;
	}
}
