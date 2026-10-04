<?php
/**
 * Checkboxes field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Checkboxes: any number of choices.
 */
class Checkbox extends ChoiceField {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'checkbox';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Checkboxes', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'checkbox';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 70;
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
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return $this->render_options( $field, $value, $ctx, 'checkbox' );
	}
}
