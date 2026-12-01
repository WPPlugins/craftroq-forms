<?php
/**
 * Base for fields with a list of choices.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour of dropdowns, radio buttons and checkboxes.
 */
abstract class ChoiceField extends FieldType {

	/**
	 * Whether more than one choice can be picked.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	abstract protected function is_multiple( array $field ): bool;

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'label', 'description', 'required', 'width', 'css_class', 'hide_label' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_required( array $field ): bool {
		// An empty list of choices cannot be answered.
		return parent::is_required( $field ) && array() !== $this->choices( $field );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'choices' => array(
				'type'     => 'choices',
				'label'    => __( 'Choices', 'craftroq-forms' ),
				'multiple' => 'checkbox' === $this->type(),
				'tab'      => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'choices' => array(
				array(
					'label'    => __( 'First choice', 'craftroq-forms' ),
					'value'    => '',
					'selected' => false,
				),
				array(
					'label'    => __( 'Second choice', 'craftroq-forms' ),
					'value'    => '',
					'selected' => false,
				),
				array(
					'label'    => __( 'Third choice', 'craftroq-forms' ),
					'value'    => '',
					'selected' => false,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		if ( is_array( $raw ) ) {
			return array_values( array_filter( array_map( fn( $item ) => is_scalar( $item ) ? trim( sanitize_text_field( (string) $item ) ) : '', $raw ), fn( string $item ) => '' !== $item ) );
		}

		return is_scalar( $raw ) ? trim( sanitize_text_field( (string) $raw ) ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		$selected = array_column( array_filter( $this->choices( $field ), fn( $choice ) => $choice['selected'] ), 'value' );

		return $this->is_multiple( $field ) ? $selected : ( $selected[0] ?? '' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		// Choice values were saved through sanitize_text_field() too, so they compare like for like.
		$allowed = array_map( fn( $v ) => sanitize_text_field( $v ), array_column( $this->choices( $field ), 'value' ) );
		$values  = (array) $value;

		if ( ! $this->is_multiple( $field ) && count( $values ) > 1 ) {
			return new \WP_Error( 'invalid_choice', __( 'Please choose one option.', 'craftroq-forms' ) );
		}

		foreach ( $values as $item ) {
			if ( ! in_array( $item, $allowed, true ) ) {
				return new \WP_Error( 'invalid_choice', __( 'Please choose one of the listed options.', 'craftroq-forms' ) );
			}
		}

		return $this->is_multiple( $field ) ? array_values( $values ) : (string) $values[0];
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		$labels = array();

		// Keyed the way stored values were cleaned (see validate()), so a value with a tab, a double space or "<" still finds its label.
		foreach ( $this->choices( $field ) as $choice ) {
			$labels[ sanitize_text_field( $choice['value'] ) ] = $choice['label'];
		}

		$items = array_map( fn( $item ) => (string) ( $labels[ (string) $item ] ?? $item ), array_filter( (array) $value, 'is_scalar' ) );

		return implode( ', ', $items );
	}

	/**
	 * Whether a choice is in the current value.
	 *
	 * @param string $choice Choice value.
	 * @param mixed  $value  Current value.
	 */
	protected function is_checked( string $choice, mixed $value ): bool {
		return in_array( $choice, array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ), true );
	}

	/**
	 * Radio buttons or checkboxes.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 * @param string               $type  'radio' or 'checkbox'.
	 */
	protected function render_options( array $field, mixed $value, array $ctx, string $type ): string {
		$layout = in_array( $field['layout'] ?? '', array( 'inline', 'columns-2', 'columns-3' ), true ) ? $field['layout'] : 'vertical';
		$name   = 'checkbox' === $type ? $ctx['name'] . '[]' : $ctx['name'];
		$html   = '<ul class="crforms-choices crforms-choices--' . esc_attr( $layout ) . '">';

		foreach ( $this->choices( $field ) as $index => $choice ) {
			$id         = $ctx['id'] . '-' . $index;
			$attributes = array(
				'type'    => $type,
				'id'      => $id,
				'name'    => $name,
				'value'   => $choice['value'],
				'checked' => $this->is_checked( $choice['value'], $value ),
			);

			// A required radio group needs the attribute on every input; checkboxes are checked server side.
			if ( 'radio' === $type && ! empty( $ctx['aria']['required'] ) ) {
				$attributes['required'] = true;
			}

			$html .= sprintf(
				'<li class="crforms-choice"><input%1$s> <label for="%2$s">%3$s</label></li>',
				self::attributes( $attributes ),
				esc_attr( $id ),
				esc_html( $choice['label'] )
			);
		}

		return $html . '</ul>';
	}

	/**
	 * Layout control shared by radio buttons and checkboxes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function layout_control(): array {
		return array(
			'layout' => array(
				'type'    => 'select',
				'label'   => __( 'Layout', 'craftroq-forms' ),
				'options' => array(
					'vertical'  => __( 'One per line', 'craftroq-forms' ),
					'inline'    => __( 'Inline', 'craftroq-forms' ),
					'columns-2' => __( 'Two columns', 'craftroq-forms' ),
					'columns-3' => __( 'Three columns', 'craftroq-forms' ),
				),
				'tab'     => 'advanced',
			),
		);
	}
}
