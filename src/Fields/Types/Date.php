<?php
/**
 * Date field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * Date picker using the browser's native date input. Stored as Y-m-d.
 */
class Date extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'date';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Date', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'calendar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 110;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'date';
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
			'min_date' => array(
				'type'  => 'text',
				'label' => __( 'Earliest date', 'craftroq-forms' ),
				'help'  => __( 'YYYY-MM-DD, or "today". Leave empty for no limit.', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'max_date' => array(
				'type'  => 'text',
				'label' => __( 'Latest date', 'craftroq-forms' ),
				'help'  => __( 'YYYY-MM-DD, or "today". Leave empty for no limit.', 'craftroq-forms' ),
				'tab'   => 'general',
			),
		);
	}

	/**
	 * A configured limit as Y-m-d, or null.
	 *
	 * @param mixed $limit Configured limit.
	 */
	private function limit( mixed $limit ): ?string {
		$limit = trim( (string) $limit );

		if ( $this->is_today( $limit ) ) {
			return current_time( 'Y-m-d' );
		}

		return self::parse_date( $limit );
	}

	/**
	 * Whether a configured limit is "today".
	 *
	 * @param mixed $limit Configured limit.
	 */
	private function is_today( mixed $limit ): bool {
		return 'today' === strtolower( trim( (string) $limit ) );
	}

	/**
	 * The earliest and latest allowed dates as Y-m-d, or null. Both are dropped
	 * when the earliest is after the latest, since no date could pass.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array{0: string|null, 1: string|null}
	 */
	private function limits( array $field ): array {
		$min = $this->limit( $field['min_date'] ?? '' );
		$max = $this->limit( $field['max_date'] ?? '' );

		return $min && $max && $min > $max ? array( null, null ) : array( $min, $max );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_attributes( array $field ): array {
		$today_min = $this->is_today( $field['min_date'] ?? '' );
		$today_max = $this->is_today( $field['max_date'] ?? '' );

		// "Today" is filled in by form.js from the visitor's date, since the page may be cached for days.
		// form.js also drops both limits when they cross.
		if ( $today_min || $today_max ) {
			return array(
				'min'      => $today_min ? null : $this->limit( $field['min_date'] ?? '' ),
				'max'      => $today_max ? null : $this->limit( $field['max_date'] ?? '' ),
				'data-min'   => $today_min ? 'today' : null,
				'data-max'   => $today_max ? 'today' : null,
				// The site's date, which the server checks against; form.js combines it with the visitor's.
				'data-today' => current_time( 'Y-m-d' ),
			);
		}

		[ $min, $max ] = $this->limits( $field );

		return array(
			'min' => $min,
			'max' => $max,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$date = self::parse_date( (string) $value );

		if ( null === $date ) {
			return new \WP_Error( 'invalid_date', __( 'Please enter a valid date.', 'craftroq-forms' ) );
		}

		[ $min, $max ] = $this->limits( $field );

		if ( ( $min && $date < $min ) || ( $max && $date > $max ) ) {
			return new \WP_Error( 'date_out_of_range', __( 'Please choose a date within the allowed range.', 'craftroq-forms' ) );
		}

		return $date;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		$date = self::parse_date( (string) $value );

		return $date ? wp_date( (string) get_option( 'date_format' ), (int) strtotime( $date . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) : (string) $value;
	}
}
