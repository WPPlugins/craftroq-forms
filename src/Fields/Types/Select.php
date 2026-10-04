<?php
/**
 * Dropdown field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Dropdown, optionally allowing several choices.
 */
class Select extends ChoiceField {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'select';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Dropdown', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'select';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 50;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'label', 'description', 'required', 'placeholder', 'width', 'css_class', 'hide_label' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return parent::type_controls() + array(
			'multiple' => array(
				'type'  => 'checkbox',
				'label' => __( 'Allow several choices', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function is_multiple( array $field ): bool {
		return ! empty( $field['multiple'] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$multiple   = $this->is_multiple( $field );
		$attributes = array_merge(
			array(
				'id'       => $ctx['id'],
				'name'     => $multiple ? $ctx['name'] . '[]' : $ctx['name'],
				'class'    => 'crforms-input crforms-select',
				'multiple' => $multiple,
			),
			$ctx['aria']
		);

		$html = '<select' . self::attributes( $attributes ) . '>';

		if ( ! $multiple ) {
			$placeholder = (string) ( $field['placeholder'] ?? '' );
			$html       .= sprintf( '<option value="">%s</option>', esc_html( '' !== $placeholder ? $placeholder : __( '— Select —', 'craftroq-forms' ) ) );
		}

		foreach ( $this->choices( $field ) as $choice ) {
			$html .= sprintf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $choice['value'] ),
				$this->is_checked( $choice['value'], $value ) ? ' selected' : '',
				esc_html( $choice['label'] )
			);
		}

		return $html . '</select>';
	}
}
