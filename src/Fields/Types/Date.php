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

		if ( 'today' === strtolower( $limit ) ) {
			return current_time( 'Y-m-d' );
		}

		return $this->parse( $limit );
	}

	/**
	 * A Y-m-d string, or null when the value is not a real date.
	 *
	 * @param string $value Value.
	 */
	private function parse( string $value ): ?string {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );

		return $date && $date->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_attributes( array $field ): array {
		return array(
			'min' => $this->limit( $field['min_date'] ?? '' ),
			'max' => $this->limit( $field['max_date'] ?? '' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$date = $this->parse( (string) $value );

		if ( null === $date ) {
			return new \WP_Error( 'invalid_date', __( 'Please enter a valid date.', 'craftroq-forms' ) );
		}

		$min = $this->limit( $field['min_date'] ?? '' );
		$max = $this->limit( $field['max_date'] ?? '' );

		if ( ( $min && $date < $min ) || ( $max && $date > $max ) ) {
			return new \WP_Error( 'date_out_of_range', __( 'Please choose a date within the allowed range.', 'craftroq-forms' ) );
		}

		return $date;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		$date = $this->parse( (string) $value );

		return $date ? wp_date( (string) get_option( 'date_format' ), (int) strtotime( $date . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) : (string) $value;
	}
}
