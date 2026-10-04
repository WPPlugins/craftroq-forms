<?php
/**
 * Address field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A postal address in separate boxes with browser autofill hints.
 */
final class Address extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'address';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Address', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'map-pin';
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
		return 250;
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_fieldset( array $field ): bool {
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
			'show_line2'   => array(
				'type'  => 'checkbox',
				'label' => __( 'Show address line 2', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'show_state'   => array(
				'type'  => 'checkbox',
				'label' => __( 'Show state / region', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'show_country' => array(
				'type'  => 'checkbox',
				'label' => __( 'Show country', 'craftroq-forms' ),
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'show_line2'   => true,
			'show_state'   => true,
			'show_country' => true,
		);
	}

	/**
	 * Visible parts: key => [sub-label, autocomplete, required when the field is].
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	private function parts( array $field ): array {
		$parts = array(
			'line1'   => array( __( 'Street address', 'craftroq-forms' ), 'address-line1', true ),
			'line2'   => array( __( 'Address line 2', 'craftroq-forms' ), 'address-line2', false ),
			'city'    => array( __( 'City', 'craftroq-forms' ), 'address-level2', true ),
			'state'   => array( __( 'State / Region', 'craftroq-forms' ), 'address-level1', false ),
			'zip'     => array( __( 'Postal code', 'craftroq-forms' ), 'postal-code', true ),
			'country' => array( __( 'Country', 'craftroq-forms' ), 'country-name', false ),
		);

		if ( empty( $field['show_line2'] ) ) {
			unset( $parts['line2'] );
		}
		if ( empty( $field['show_state'] ) ) {
			unset( $parts['state'] );
		}
		if ( empty( $field['show_country'] ) ) {
			unset( $parts['country'] );
		}

		return $parts;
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
		$clean = array();

		foreach ( array( 'line1', 'line2', 'city', 'state', 'zip', 'country' ) as $part ) {
			if ( is_array( $raw ) && isset( $raw[ $part ] ) && is_scalar( $raw[ $part ] ) ) {
				$clean[ $part ] = trim( sanitize_text_field( (string) $raw[ $part ] ) );
			}
		}

		return $clean;
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$parts = $this->parts( $field );
		$value = array_intersect_key( (array) $value, $parts );

		if ( ! empty( $field['required'] ) ) {
			foreach ( $parts as $key => $part ) {
				if ( $part[2] && '' === ( $value[ $key ] ?? '' ) ) {
					return new \WP_Error( 'incomplete_address', __( 'Please fill in the street, city and postal code.', 'craftroq-forms' ) );
				}
			}
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		$value = (array) $value;
		$lines = array(
			$value['line1'] ?? '',
			$value['line2'] ?? '',
			trim( implode( ' ', array_filter( array( $value['zip'] ?? '', $value['city'] ?? '' ) ) ) ),
			$value['state'] ?? '',
			$value['country'] ?? '',
		);

		return implode( "\n", array_filter( array_map( 'strval', $lines ), fn( string $line ) => '' !== $line ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$value    = (array) $value;
		$required = ! empty( $ctx['aria']['required'] );
		$html     = '<div class="crforms-row crforms-address">';

		foreach ( $this->parts( $field ) as $key => $part ) {
			$id = $ctx['id'] . '-' . $key;

			$html .= sprintf(
				'<div class="crforms-subfield crforms-subfield--%1$s"><input%2$s><label class="crforms-sublabel" for="%3$s">%4$s</label></div>',
				esc_attr( $key ),
				self::attributes(
					array(
						'type'         => 'text',
						'id'           => $id,
						'name'         => $ctx['name'] . '[' . $key . ']',
						'value'        => (string) ( $value[ $key ] ?? '' ),
						'class'        => 'crforms-input',
						'autocomplete' => $part[1],
						'required'     => $required && $part[2],
					)
				),
				esc_attr( $id ),
				esc_html( $part[0] )
			);
		}

		return $html . '</div>';
	}
}
