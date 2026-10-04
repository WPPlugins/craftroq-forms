<?php
/**
 * Order total field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Payments\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * The sum of every product, plus calculations marked "add to total".
 * Computed on the server; payment gateways charge this amount.
 */
final class Total extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'total';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Order Total', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'receipt';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'pricing';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 430;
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
	protected function type_defaults(): array {
		return array( 'label' => __( 'Total', 'craftroq-forms' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return is_numeric( $value ) ? Currency::format( (float) $value ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		return '<strong>' . esc_html( $this->to_text( $field, $value ) ) . '</strong>';
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return sprintf(
			'<div class="crforms-total"><output id="%1$s" class="crforms-total__value" aria-live="polite">%2$s</output></div>',
			esc_attr( $ctx['id'] ),
			esc_html( Currency::format( 0.0 ) )
		);
	}
}
