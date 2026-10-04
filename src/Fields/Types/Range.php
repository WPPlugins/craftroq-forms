<?php
/**
 * Range slider field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A number picked with a slider, with the value shown next to it.
 */
final class Range extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'range';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Range Slider', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'sliders';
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
		return 240;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'label', 'description', 'width', 'css_class', 'hide_label' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'min'           => array(
				'type'  => 'number',
				'label' => __( 'Minimum', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'max'           => array(
				'type'  => 'number',
				'label' => __( 'Maximum', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'step'          => array(
				'type'  => 'number',
				'label' => __( 'Step', 'craftroq-forms' ),
				'min'   => 0,
				'tab'   => 'general',
			),
			'default_value' => array(
				'type'  => 'number',
				'label' => __( 'Starting value', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'prefix'        => array(
				'type'  => 'text',
				'label' => __( 'Value prefix', 'craftroq-forms' ),
				'help'  => __( 'Shown before the value, e.g. $.', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
			'suffix'        => array(
				'type'  => 'text',
				'label' => __( 'Value suffix', 'craftroq-forms' ),
				'help'  => __( 'Shown after the value, e.g. %.', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'min'           => 0,
			'max'           => 100,
			'step'          => 1,
			'default_value' => 50,
			'prefix'        => '',
			'suffix'        => '',
		);
	}

	/**
	 * Limits of a field.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array{0: float, 1: float, 2: float}
	 */
	private function limits( array $field ): array {
		$min  = is_numeric( $field['min'] ?? null ) ? (float) $field['min'] : 0.0;
		$max  = is_numeric( $field['max'] ?? null ) ? (float) $field['max'] : 100.0;
		$step = is_numeric( $field['step'] ?? null ) && (float) $field['step'] > 0 ? (float) $field['step'] : 1.0;

		return array( $min, max( $min, $max ), $step );
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		[ $min, $max, $step ] = $this->limits( $field );

		if ( ! is_numeric( $value ) || (float) $value < $min || (float) $value > $max ) {
			return new \WP_Error( 'out_of_range', __( 'Please choose a value within the range.', 'craftroq-forms' ) );
		}

		$steps = ( (float) $value - $min ) / $step;
		if ( abs( $steps - round( $steps ) ) > 1e-9 ) {
			return new \WP_Error( 'out_of_range', __( 'Please choose a value within the range.', 'craftroq-forms' ) );
		}

		return 0.0 === fmod( (float) $value, 1.0 ) ? (int) $value : (float) $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return '' === (string) $value ? '' : ( $field['prefix'] ?? '' ) . $value . ( $field['suffix'] ?? '' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		[ $min, $max, $step ] = $this->limits( $field );
		$value                = is_numeric( $value ) ? (float) $value : $min;
		$value                = 0.0 === fmod( $value, 1.0 ) ? (int) $value : $value;

		return sprintf(
			'<div class="crforms-range"><input%1$s><output for="%2$s" class="crforms-range__value" data-prefix="%3$s" data-suffix="%4$s">%5$s</output></div>',
			self::attributes(
				array_merge(
					array(
						'type'  => 'range',
						'id'    => $ctx['id'],
						'name'  => $ctx['name'],
						'value' => $value,
						'min'   => $min,
						'max'   => $max,
						'step'  => $step,
						'class' => 'crforms-range__input',
					),
					$ctx['aria']
				)
			),
			esc_attr( $ctx['id'] ),
			esc_attr( (string) ( $field['prefix'] ?? '' ) ),
			esc_attr( (string) ( $field['suffix'] ?? '' ) ),
			esc_html( $this->to_text( $field, $value ) )
		);
	}
}
