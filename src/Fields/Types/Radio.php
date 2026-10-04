<?php
/**
 * Multiple choice field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Radio buttons: exactly one choice.
 */
class Radio extends ChoiceField {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'radio';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Multiple Choice', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'radio';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 60;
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
	protected function type_controls(): array {
		return parent::type_controls() + $this->layout_control();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function is_multiple( array $field ): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return $this->render_options( $field, $value, $ctx, 'radio' );
	}
}
