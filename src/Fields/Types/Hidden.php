<?php
/**
 * Hidden field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;

defined( 'ABSPATH' ) || exit;

/**
 * A value the visitor does not see, such as a campaign source from the URL.
 */
class Hidden extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'hidden';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Hidden Field', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'eye-off';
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
		return 200;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_wrapper(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'label', 'default_value' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function controls(): array {
		$controls = parent::controls();

		// The value is the whole point of a hidden field, so show it up front.
		if ( isset( $controls['default_value'] ) ) {
			$controls['default_value']['tab']   = 'general';
			$controls['default_value']['label'] = __( 'Value', 'craftroq-forms' );
		}

		return $controls;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return '<input' . self::attributes(
			array(
				'type'  => 'hidden',
				'id'    => $ctx['id'],
				'name'  => $ctx['name'],
				'value' => is_scalar( $value ) ? (string) $value : '',
			)
		) . '>';
	}
}
