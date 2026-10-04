<?php
/**
 * Star rating field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A 1 to N star rating built from radio buttons, so it works with a keyboard.
 */
final class Rating extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'rating';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Rating', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'star';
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
		return 230;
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
			'stars' => array(
				'type'  => 'number',
				'label' => __( 'Number of stars', 'craftroq-forms' ),
				'min'   => 2,
				'max'   => 10,
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'label' => __( 'How would you rate us?', 'craftroq-forms' ),
			'stars' => 5,
		);
	}

	/**
	 * Number of stars.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private function stars( array $field ): int {
		return min( 10, max( 2, (int) ( $field['stars'] ?? 5 ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$rating = (int) $value;

		if ( (string) $rating !== (string) $value || $rating < 1 || $rating > $this->stars( $field ) ) {
			return new \WP_Error( 'invalid_rating', __( 'Please choose a rating.', 'craftroq-forms' ) );
		}

		return $rating;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return '' === (string) $value ? '' : sprintf( '%d / %d', (int) $value, $this->stars( $field ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		if ( '' === (string) $value ) {
			return '';
		}

		$stars = $this->stars( $field );
		$value = min( $stars, max( 0, (int) $value ) );

		return '<span style="color:#f5a623;letter-spacing:2px" aria-hidden="true">' . str_repeat( '★', $value ) . '<span style="color:#d1d5db">' . str_repeat( '★', $stars - $value ) . '</span></span> ' . esc_html( $this->to_text( $field, $value ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$stars = $this->stars( $field );
		$html  = '<div class="crforms-rating">';

		// Highest first: the CSS reverses the row so hovering fills the stars to the left.
		for ( $i = $stars; $i >= 1; $i-- ) {
			$id = $ctx['id'] . '-' . $i;

			$html .= sprintf(
				'<input%1$s><label for="%2$s" title="%3$s"><span class="crforms-sr-only">%3$s</span><svg aria-hidden="true" viewBox="0 0 24 24" width="28" height="28"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z"/></svg></label>',
				self::attributes(
					array(
						'type'     => 'radio',
						'id'       => $id,
						'name'     => $ctx['name'],
						'value'    => $i,
						'checked'  => (string) $i === (string) $value,
						'required' => ! empty( $ctx['aria']['required'] ),
					)
				),
				esc_attr( $id ),
				/* translators: 1: rating, 2: number of stars */
				esc_attr( sprintf( __( '%1$d of %2$d stars', 'craftroq-forms' ), $i, $stars ) )
			);
		}

		return $html . '</div>';
	}
}
