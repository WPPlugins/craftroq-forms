<?php
/**
 * Name field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A person's name: one box, or separate first, middle and last name boxes.
 */
class Name extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'name';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Name', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'user';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 80;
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
	public function uses_fieldset( array $field ): bool {
		return 'simple' !== $this->format( $field );
	}

	/**
	 * Name format of a field.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	private function format( array $field ): string {
		$format = (string) ( $field['format'] ?? 'first_last' );

		return in_array( $format, array( 'simple', 'first_last', 'first_middle_last' ), true ) ? $format : 'first_last';
	}

	/**
	 * Sub-fields of a format, with their labels.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<string, string>
	 */
	private function parts( array $field ): array {
		$parts = array(
			'first'  => __( 'First', 'craftroq-forms' ),
			'middle' => __( 'Middle', 'craftroq-forms' ),
			'last'   => __( 'Last', 'craftroq-forms' ),
		);

		return match ( $this->format( $field ) ) {
			'first_middle_last' => $parts,
			'first_last'        => array_intersect_key( $parts, array_flip( array( 'first', 'last' ) ) ),
			default             => array(),
		};
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'format'             => array(
				'type'    => 'select',
				'label'   => __( 'Format', 'craftroq-forms' ),
				'options' => array(
					'simple'            => __( 'Full name in one box', 'craftroq-forms' ),
					'first_last'        => __( 'First and last name', 'craftroq-forms' ),
					'first_middle_last' => __( 'First, middle and last name', 'craftroq-forms' ),
				),
				'tab'     => 'general',
			),
			'placeholder'        => array(
				'type'  => 'text',
				'label' => __( 'Placeholder', 'craftroq-forms' ),
				'show'  => array( 'format' => array( 'simple' ) ),
				'tab'   => 'advanced',
			),
			'first_placeholder'  => array(
				'type'  => 'text',
				'label' => __( 'First name placeholder', 'craftroq-forms' ),
				'show'  => array( 'format' => array( 'first_last', 'first_middle_last' ) ),
				'tab'   => 'advanced',
			),
			'middle_placeholder' => array(
				'type'  => 'text',
				'label' => __( 'Middle name placeholder', 'craftroq-forms' ),
				'show'  => array( 'format' => array( 'first_middle_last' ) ),
				'tab'   => 'advanced',
			),
			'last_placeholder'   => array(
				'type'  => 'text',
				'label' => __( 'Last name placeholder', 'craftroq-forms' ),
				'show'  => array( 'format' => array( 'first_last', 'first_middle_last' ) ),
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'format'             => 'first_last',
			'placeholder'        => '',
			'first_placeholder'  => '',
			'middle_placeholder' => '',
			'last_placeholder'   => '',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		return 'simple' === $this->format( $field ) ? '' : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		if ( is_array( $raw ) ) {
			$clean = array();
			foreach ( array( 'first', 'middle', 'last' ) as $part ) {
				if ( isset( $raw[ $part ] ) && is_scalar( $raw[ $part ] ) ) {
					$clean[ $part ] = trim( sanitize_text_field( (string) $raw[ $part ] ) );
				}
			}
			return $clean;
		}

		return is_scalar( $raw ) ? trim( sanitize_text_field( (string) $raw ) ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$parts = $this->parts( $field );

		if ( array() === $parts ) {
			return is_array( $value ) ? implode( ' ', array_filter( array_map( 'strval', $value ), fn( string $part ) => '' !== $part ) ) : (string) $value;
		}

		if ( ! is_array( $value ) ) {
			return new \WP_Error( 'invalid_name', __( 'Please enter your name.', 'craftroq-forms' ) );
		}

		$value = array_intersect_key( $value, $parts );

		// First and last are required once the field is; the middle name never is.
		if ( ! empty( $field['required'] ) && ( '' === ( $value['first'] ?? '' ) || '' === ( $value['last'] ?? '' ) ) ) {
			return new \WP_Error( 'incomplete_name', __( 'Please enter your first and last name.', 'craftroq-forms' ) );
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		if ( ! is_array( $value ) ) {
			return (string) $value;
		}

		$ordered = array();
		foreach ( array( 'first', 'middle', 'last' ) as $part ) {
			if ( isset( $value[ $part ] ) && '' !== $value[ $part ] ) {
				$ordered[] = (string) $value[ $part ];
			}
		}

		return implode( ' ', $ordered );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$parts = $this->parts( $field );

		if ( array() === $parts ) {
			return '<input' . self::attributes(
				array_merge(
					array(
						'type'         => 'text',
						'id'           => $ctx['id'],
						'name'         => $ctx['name'],
						'value'        => is_scalar( $value ) ? (string) $value : '',
						'class'        => 'crforms-input',
						'placeholder'  => $field['placeholder'] ?? '',
						'autocomplete' => 'name',
					),
					$ctx['aria']
				)
			) . '>';
		}

		$autocomplete = array(
			'first'  => 'given-name',
			'middle' => 'additional-name',
			'last'   => 'family-name',
		);
		$value        = is_array( $value ) ? $value : array();
		$html         = '<div class="crforms-row crforms-name">';

		foreach ( $parts as $part => $sublabel ) {
			$id         = $ctx['id'] . '-' . $part;
			$attributes = array(
				'type'         => 'text',
				'id'           => $id,
				'name'         => $ctx['name'] . '[' . $part . ']',
				'value'        => (string) ( $value[ $part ] ?? '' ),
				'class'        => 'crforms-input',
				'placeholder'  => $field[ $part . '_placeholder' ] ?? '',
				'autocomplete' => $autocomplete[ $part ],
				'required'     => 'middle' !== $part && ! empty( $ctx['aria']['required'] ),
			);

			if ( 'first' === $part && ! empty( $ctx['aria']['aria-describedby'] ) ) {
				$attributes['aria-describedby'] = $ctx['aria']['aria-describedby'];
			}

			$html .= sprintf(
				'<div class="crforms-subfield crforms-subfield--%1$s"><input%2$s><label class="crforms-sublabel" for="%3$s">%4$s</label></div>',
				esc_attr( $part ),
				self::attributes( $attributes ),
				esc_attr( $id ),
				esc_html( $sublabel )
			);
		}

		return $html . '</div>';
	}
}
