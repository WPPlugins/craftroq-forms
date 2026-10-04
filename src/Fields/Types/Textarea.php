<?php
/**
 * Paragraph text field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Multi-line text.
 */
class Textarea extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'textarea';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Paragraph Text', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'textarea';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 20;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return parent::type_controls() + array(
			'rows' => array(
				'type'  => 'number',
				'label' => __( 'Rows', 'craftroq-forms' ),
				'min'   => 2,
				'max'   => 30,
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array( 'rows' => 5 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		if ( is_array( $raw ) || is_object( $raw ) ) {
			return '';
		}

		return trim( sanitize_textarea_field( (string) $raw ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		return $field['default_value'] ?? '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$attributes = array_merge(
			array(
				'id'          => $ctx['id'],
				'name'        => $ctx['name'],
				'class'       => 'crforms-input crforms-textarea',
				'rows'        => max( 2, (int) ( $field['rows'] ?? 5 ) ),
				'placeholder' => $field['placeholder'] ?? '',
			),
			$this->input_attributes( $field ),
			$ctx['aria']
		);

		return '<textarea' . self::attributes( $attributes ) . '>' . esc_textarea( is_scalar( $value ) ? (string) $value : '' ) . '</textarea>';
	}
}
