<?php
/**
 * Number field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Numeric input with optional minimum, maximum and step.
 */
class Number extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'number';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Number', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'hash';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 40;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'number';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'min'  => array(
				'type'  => 'number',
				'label' => __( 'Minimum', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'max'  => array(
				'type'  => 'number',
				'label' => __( 'Maximum', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'step' => array(
				'type'  => 'number',
				'label' => __( 'Step', 'craftroq-forms' ),
				'help'  => __( 'Use 1 for whole numbers or 0.01 for amounts. Leave empty to allow any number.', 'craftroq-forms' ),
				'min'   => 0,
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_attributes( array $field ): array {
		return array(
			'min'       => is_numeric( $field['min'] ?? null ) ? $field['min'] : null,
			'max'       => is_numeric( $field['max'] ?? null ) ? $field['max'] : null,
			'step'      => is_numeric( $field['step'] ?? null ) && (float) $field['step'] > 0 ? $field['step'] : 'any',
			'inputmode' => 'decimal',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$value = str_replace( ',', '.', (string) $value );

		if ( ! is_numeric( $value ) ) {
			return new \WP_Error( 'not_numeric', __( 'Please enter a number.', 'craftroq-forms' ) );
		}

		$number = (float) $value;

		if ( is_numeric( $field['min'] ?? null ) && $number < (float) $field['min'] ) {
			/* translators: %s: minimum value */
			return new \WP_Error( 'too_small', sprintf( __( 'Please enter a number of at least %s.', 'craftroq-forms' ), $field['min'] ) );
		}

		if ( is_numeric( $field['max'] ?? null ) && $number > (float) $field['max'] ) {
			/* translators: %s: maximum value */
			return new \WP_Error( 'too_large', sprintf( __( 'Please enter a number no greater than %s.', 'craftroq-forms' ), $field['max'] ) );
		}

		$step = (float) ( $field['step'] ?? 0 );
		if ( $step > 0 ) {
			$base  = is_numeric( $field['min'] ?? null ) ? (float) $field['min'] : 0.0;
			$steps = ( $number - $base ) / $step;
			if ( abs( $steps - round( $steps ) ) > 1e-9 ) {
				/* translators: %s: step size */
				return new \WP_Error( 'step', sprintf( __( 'Please enter a value in steps of %s.', 'craftroq-forms' ), $field['step'] ) );
			}
		}

		return $value;
	}
}
