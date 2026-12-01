<?php
/**
 * Base class for field types.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields;

use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A field type describes how a field is configured in the builder, rendered
 * on the page, validated on submit and displayed in entries and emails.
 *
 * A field instance is a plain array saved with the form: an integer 'id', the
 * 'type' and the values of the type's controls.
 */
abstract class FieldType {

	/**
	 * Unique type key, e.g. 'email'.
	 */
	abstract public function type(): string;

	/**
	 * Name shown in the builder.
	 */
	abstract public function label(): string;

	/**
	 * Markup for the input itself. The label, description and error are added by the renderer.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Current value: the default, or what the visitor submitted.
	 * @param array<string, mixed> $ctx   'id' (HTML id), 'name' (input name), 'aria' (extra attributes), 'form' (Form).
	 */
	abstract public function render_input( array $field, mixed $value, array $ctx ): string;

	/**
	 * Dashicons class for the builder palette.
	 */
	public function icon(): string {
		return 'forms';
	}

	/**
	 * Palette group: 'standard', 'fancy' or 'layout'.
	 */
	public function group(): string {
		return 'standard';
	}

	/**
	 * Sort order in the palette.
	 */
	public function order(): int {
		return 100;
	}

	/**
	 * Whether the field collects a value. Layout fields such as headings do not.
	 */
	public function is_input(): bool {
		return true;
	}

	/**
	 * Whether the field is a group of inputs wrapped in a fieldset with a legend.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	public function uses_fieldset( array $field ): bool {
		return false;
	}

	/**
	 * Whether the renderer wraps the input with a label, description and error.
	 */
	public function has_wrapper(): bool {
		return true;
	}

	/**
	 * Whether the field receives uploaded files instead of POST data.
	 */
	public function accepts_files(): bool {
		return false;
	}

	/**
	 * Whether the visitor must answer the field.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	public function is_required( array $field ): bool {
		return ! empty( $field['required'] );
	}

	/**
	 * Which shared controls the type uses.
	 *
	 * @return string[]
	 */
	protected function supports(): array {
		return array( 'label', 'description', 'required', 'placeholder', 'default_value', 'width', 'css_class', 'hide_label' );
	}

	/**
	 * Controls specific to the type.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function type_controls(): array {
		return array();
	}

	/**
	 * Default values specific to the type.
	 *
	 * @return array<string, mixed>
	 */
	protected function type_defaults(): array {
		return array();
	}

	/**
	 * Default definition of a new field of this type.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		$defaults = array(
			'label'         => $this->label(),
			'description'   => '',
			'required'      => false,
			'placeholder'   => '',
			'default_value' => '',
			'width'         => '100',
			'css_class'     => '',
			'hide_label'    => false,
		);

		$defaults = array_intersect_key( $defaults, array_flip( $this->supports() ) );

		return array_merge( $defaults, $this->type_defaults() );
	}

	/**
	 * Builder controls, in display order. Each has a 'type', a 'label' and a 'tab'
	 * ('general', 'advanced' or one an add-on registers).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function controls(): array {
		$shared = array(
			'label'         => array(
				'type'  => 'text',
				'label' => __( 'Label', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'description'   => array(
				'type'  => 'textarea',
				'label' => __( 'Description', 'craftroq-forms' ),
				'help'  => __( 'Shown below the field.', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'required'      => array(
				'type'  => 'checkbox',
				'label' => __( 'Required', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'placeholder'   => array(
				'type'  => 'text',
				'label' => __( 'Placeholder', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
			'default_value' => array(
				'type'  => 'text',
				'label' => __( 'Default value', 'craftroq-forms' ),
				'help'  => __( 'Smart tags such as {user_email} or {query:source} are filled in when the form is shown.', 'craftroq-forms' ),
				'tags'  => 'render',
				'tab'   => 'advanced',
			),
			'width'         => array(
				'type'    => 'select',
				'label'   => __( 'Field width', 'craftroq-forms' ),
				'options' => array(
					'100' => __( 'Full width', 'craftroq-forms' ),
					'75'  => __( 'Three quarters', 'craftroq-forms' ),
					'66'  => __( 'Two thirds', 'craftroq-forms' ),
					'50'  => __( 'Half', 'craftroq-forms' ),
					'33'  => __( 'One third', 'craftroq-forms' ),
					'25'  => __( 'One quarter', 'craftroq-forms' ),
				),
				'tab'     => 'advanced',
			),
			'css_class'     => array(
				'type'  => 'text',
				'label' => __( 'CSS classes', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
			'hide_label'    => array(
				'type'  => 'checkbox',
				'label' => __( 'Hide label', 'craftroq-forms' ),
				'help'  => __( 'The label stays available to screen readers.', 'craftroq-forms' ),
				'tab'   => 'advanced',
			),
		);

		$controls = array();

		// Label first, then the type's own general controls, then the remaining shared ones.
		foreach ( array( 'label' ) as $key ) {
			if ( in_array( $key, $this->supports(), true ) ) {
				$controls[ $key ] = $shared[ $key ];
			}
		}

		$controls += $this->type_controls();

		foreach ( $shared as $key => $control ) {
			if ( ! isset( $controls[ $key ] ) && in_array( $key, $this->supports(), true ) ) {
				$controls[ $key ] = $control;
			}
		}

		/**
		 * Filters the builder controls of a field type.
		 *
		 * @param array<string, array<string, mixed>> $controls Controls.
		 * @param FieldType                           $type     Field type.
		 */
		return (array) apply_filters( 'crforms_field_controls', $controls, $this );
	}

	/**
	 * Normalises a raw submitted value to the type's shape. No validation.
	 *
	 * @param mixed $raw Raw, already unslashed value from the request.
	 */
	public function sanitize( mixed $raw ): mixed {
		if ( is_array( $raw ) || is_object( $raw ) ) {
			return '';
		}

		return trim( sanitize_text_field( (string) $raw ) );
	}

	/**
	 * Whether a normalised value counts as empty.
	 *
	 * @param mixed $value Normalised value.
	 */
	public function is_empty( mixed $value ): bool {
		if ( is_array( $value ) ) {
			return array() === array_filter( $value, fn( $item ) => ! $this->is_empty( $item ) );
		}

		return null === $value || '' === $value;
	}

	/**
	 * Validates a non-empty normalised value.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Normalised value.
	 * @param Form                 $form  The form.
	 * @return mixed|\WP_Error The value to store, or an error.
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		return $value;
	}

	/**
	 * Runs after the whole submission is valid, before the entry is saved.
	 * File fields move uploads into place here.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Validated value.
	 * @param Form                 $form  The form.
	 */
	public function persist( array $field, mixed $value, Form $form ): mixed {
		return $value;
	}

	/**
	 * Value used when the form is first shown.
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	public function initial_value( array $field ): mixed {
		return $field['default_value'] ?? '';
	}

	/**
	 * Plain-text display of a stored value.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Stored value.
	 */
	public function to_text( array $field, mixed $value ): string {
		if ( is_array( $value ) ) {
			return implode( ', ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), fn( string $item ) => '' !== $item ) );
		}

		return (string) $value;
	}

	/**
	 * HTML display of a stored value, escaped.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Stored value.
	 */
	public function to_html( array $field, mixed $value ): string {
		return nl2br( esc_html( $this->to_text( $field, $value ) ) );
	}

	/**
	 * Configuration sent to the builder.
	 *
	 * @return array<string, mixed>
	 */
	public function builder_config(): array {
		return array(
			'type'     => $this->type(),
			'label'    => $this->label(),
			'icon'     => $this->icon(),
			'group'    => $this->group(),
			'order'    => $this->order(),
			'isInput'  => $this->is_input(),
			'defaults' => $this->defaults(),
			'controls' => $this->controls(),
		);
	}

	/**
	 * Builds an HTML attribute string. True renders a bare attribute; false and null are skipped.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	public static function attributes( array $attributes ): string {
		$html = '';

		foreach ( $attributes as $name => $value ) {
			if ( null === $value || false === $value || '' === $value ) {
				continue;
			}

			$html .= true === $value
				? ' ' . esc_attr( $name )
				: sprintf( ' %s="%s"', esc_attr( $name ), esc_attr( (string) $value ) );
		}

		return $html;
	}

	/**
	 * A configured minimum and maximum as numbers, or null when not set. Both are
	 * dropped when the minimum is above the maximum, since no value could pass.
	 *
	 * @param mixed $min Configured minimum.
	 * @param mixed $max Configured maximum.
	 * @return array{0: float|null, 1: float|null}
	 */
	protected static function numeric_limits( mixed $min, mixed $max ): array {
		$min = is_numeric( $min ) ? (float) $min : null;
		$max = is_numeric( $max ) ? (float) $max : null;

		return null !== $min && null !== $max && $min > $max ? array( null, null ) : array( $min, $max );
	}

	/**
	 * Whether a number is a whole number of steps away from the base.
	 *
	 * @param float $value Number.
	 * @param float $step  Step size; 0 or less allows any number.
	 * @param float $base  Number the steps count from.
	 */
	protected static function is_on_step( float $value, float $step, float $base ): bool {
		if ( $step <= 0 ) {
			return true;
		}

		$steps = ( $value - $base ) / $step;

		return abs( $steps - round( $steps ) ) <= 1e-9;
	}

	/**
	 * A Y-m-d string, or null when the value is not a real date.
	 *
	 * @param string $value Value.
	 */
	protected static function parse_date( string $value ): ?string {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );

		return $date && $date->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * One part of a grouped field: an input with its sub-label below.
	 *
	 * @param string               $key        Part key, used in the class.
	 * @param array<string, mixed> $attributes Input attributes, including 'id'.
	 * @param string               $label      Sub-label.
	 */
	protected static function subfield( string $key, array $attributes, string $label ): string {
		return sprintf(
			'<div class="crforms-subfield crforms-subfield--%1$s"><input%2$s><label class="crforms-sublabel" for="%3$s">%4$s</label></div>',
			esc_attr( $key ),
			self::attributes( $attributes ),
			esc_attr( (string) $attributes['id'] ),
			esc_html( $label )
		);
	}

	/**
	 * The empty first option of a dropdown.
	 *
	 * @param string $text Text to show; empty for "— Select —".
	 */
	protected static function select_placeholder( string $text = '' ): string {
		return '<option value="">' . esc_html( '' !== $text ? $text : __( '— Select —', 'craftroq-forms' ) ) . '</option>';
	}

	/**
	 * The choices of a choice field, each with a label, a value and whether it is preselected.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<int, array{label: string, value: string, selected: bool}>
	 */
	protected function choices( array $field ): array {
		$choices = array();

		foreach ( (array) ( $field['choices'] ?? array() ) as $choice ) {
			if ( ! is_array( $choice ) ) {
				continue;
			}

			$label     = (string) ( $choice['label'] ?? '' );
			$value     = (string) ( $choice['value'] ?? '' );
			$choices[] = array(
				'label'    => $label,
				'value'    => '' !== $value ? $value : $label,
				'selected' => ! empty( $choice['selected'] ),
			);
		}

		return $choices;
	}
}
