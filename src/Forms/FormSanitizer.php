<?php
/**
 * Cleans form definitions before they are saved.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Forms;

use CraftRoq\CRForms\Fields\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans fields and settings from the builder or an import using the same
 * control definitions the builder renders, so nothing unexpected is stored.
 */
final class FormSanitizer {

	/**
	 * Constructor.
	 *
	 * @param Registry $registry Field types.
	 */
	public function __construct( private Registry $registry ) {}

	/**
	 * A clean title.
	 *
	 * @param mixed $title Raw title.
	 */
	public function title( mixed $title ): string {
		$title = is_scalar( $title ) ? trim( sanitize_text_field( (string) $title ) ) : '';

		return '' !== $title ? $title : __( 'Untitled form', 'craftroq-forms' );
	}

	/**
	 * Clean fields with unique integer IDs.
	 *
	 * @param mixed $fields Raw field list.
	 * @return array<int, array<string, mixed>>
	 */
	public function fields( mixed $fields ): array {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$clean = array();
		$used  = array();
		$next  = 1 + (int) max( array_merge( array( 0 ), array_map( fn( $f ) => is_array( $f ) ? absint( $f['id'] ?? 0 ) : 0, $fields ) ) );

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || empty( $field['type'] ) || ! is_string( $field['type'] ) ) {
				continue;
			}

			$id = absint( $field['id'] ?? 0 );
			if ( 0 === $id || isset( $used[ $id ] ) ) {
				$id = $next++;
			}
			$used[ $id ] = true;

			$clean[] = $this->field( $field, $id );
		}

		return $clean;
	}

	/**
	 * One clean field.
	 *
	 * @param array<string, mixed> $field Raw field.
	 * @param int                  $id    Field ID.
	 * @return array<string, mixed>
	 */
	private function field( array $field, int $id ): array {
		$key  = sanitize_key( $field['type'] );
		$type = $this->registry->get( $key );

		// Keep fields whose type is not loaded, e.g. a Pro field while Pro is
		// deactivated, so they come back intact when the type returns.
		if ( null === $type ) {
			return array(
				'id'   => $id,
				'type' => $key,
			) + $this->deep_text( array_diff_key( $field, array_flip( array( 'id', 'type' ) ) ) );
		}

		$clean = array(
			'id'   => $id,
			'type' => $key,
		);

		$values = array_merge( $type->defaults(), $field );

		foreach ( $type->controls() as $name => $control ) {
			$clean[ $name ] = $this->control( $control, $values[ $name ] ?? null );
		}

		return $clean;
	}

	/**
	 * Clean form settings. Missing keys fall back to the defaults.
	 *
	 * @param mixed $settings Raw settings.
	 * @param int   $counter  Highest field ID in use.
	 * @return array<string, mixed>
	 */
	public function settings( mixed $settings, int $counter = 0 ): array {
		$settings = is_array( $settings ) ? $settings : array();
		$values   = array_merge( Form::default_settings(), $settings );
		$clean    = array();

		foreach ( SettingsSchema::controls() as $name => $control ) {
			$clean[ $name ] = $this->control( $control, $values[ $name ] ?? null );
		}

		$clean['field_counter'] = max( absint( $settings['field_counter'] ?? 0 ), $counter );

		return $clean;
	}

	/**
	 * Cleans one control value.
	 *
	 * @param array<string, mixed> $control Control definition.
	 * @param mixed                $value   Raw value.
	 */
	public function control( array $control, mixed $value ): mixed {
		$type = (string) ( $control['type'] ?? 'text' );

		switch ( $type ) {
			case 'checkbox':
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN );

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return '';
				}
				$number = (float) $value;
				if ( isset( $control['min'] ) ) {
					$number = max( (float) $control['min'], $number );
				}
				if ( isset( $control['max'] ) ) {
					$number = min( (float) $control['max'], $number );
				}
				return floor( $number ) === $number ? (int) $number : $number;

			case 'select':
				$options = array_map( 'strval', array_keys( (array) ( $control['options'] ?? array() ) ) );
				return in_array( (string) $value, $options, true ) ? (string) $value : ( $options[0] ?? '' );

			case 'textarea':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';

			case 'html':
				return is_scalar( $value ) ? wp_kses_post( (string) $value ) : '';

			case 'url':
				return is_scalar( $value ) ? esc_url_raw( (string) $value ) : '';

			case 'color':
				return is_scalar( $value ) ? (string) sanitize_hex_color( (string) $value ) : '';

			case 'page_select':
			case 'field_select':
				return absint( $value );

			case 'choices':
				return $this->choices( $value );

			case 'repeater':
				return $this->repeater( $control, $value );

			case 'text':
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';

			default:
				/**
				 * Filters the value of a control type the core does not know.
				 * Add-ons that register control types clean their values here.
				 *
				 * @param mixed                $clean   Default: the value as plain text.
				 * @param mixed                $value   Raw value.
				 * @param array<string, mixed> $control Control definition.
				 */
				return apply_filters( "crforms_sanitize_control_{$type}", is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '', $value, $control );
		}
	}

	/**
	 * Clean choices.
	 *
	 * @param mixed $choices Raw choices.
	 * @return array<int, array{label: string, value: string, selected: bool}>
	 */
	private function choices( mixed $choices ): array {
		$clean = array();

		foreach ( (array) $choices as $choice ) {
			if ( ! is_array( $choice ) ) {
				continue;
			}

			$clean[] = array(
				'label'    => sanitize_text_field( (string) ( $choice['label'] ?? '' ) ),
				'value'    => sanitize_text_field( (string) ( $choice['value'] ?? '' ) ),
				'selected' => filter_var( $choice['selected'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			);
		}

		return $clean;
	}

	/**
	 * Clean repeater rows.
	 *
	 * @param array<string, mixed> $control Repeater control.
	 * @param mixed                $rows    Raw rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function repeater( array $control, mixed $rows ): array {
		$clean    = array();
		$defaults = (array) ( $control['defaults'] ?? array() );

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$row       = array_merge( $defaults, $row );
			$clean_row = array();

			foreach ( (array) ( $control['controls'] ?? array() ) as $name => $sub ) {
				$clean_row[ $name ] = $this->control( $sub, $row[ $name ] ?? null );
			}

			$clean[] = $clean_row;
		}

		return $clean;
	}

	/**
	 * Recursively cleans unknown data to plain text.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<mixed>
	 */
	private function deep_text( array $data ): array {
		$clean = array();

		foreach ( $data as $key => $value ) {
			$key = is_int( $key ) ? $key : sanitize_key( $key );

			if ( is_array( $value ) ) {
				$clean[ $key ] = $this->deep_text( $value );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$clean[ $key ] = $value;
			} else {
				$clean[ $key ] = wp_kses_post( (string) $value );
			}
		}

		return $clean;
	}
}
