<?php
/**
 * Custom HTML block.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;

defined( 'ABSPATH' ) || exit;

/**
 * Free content between fields. Collects no value.
 */
class Html extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'html';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Custom HTML', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'code';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 310;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_input(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function supports(): array {
		return array( 'width', 'css_class' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'content' => array(
				'type'  => 'html',
				'label' => __( 'Content', 'craftroq-forms' ),
				'help'  => __( 'HTML is filtered to the tags allowed in posts. Scripts are removed.', 'craftroq-forms' ),
				'rows'  => 8,
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'label'   => __( 'Custom HTML', 'craftroq-forms' ),
			'content' => '<p>' . __( 'Add text, links or images here.', 'craftroq-forms' ) . '</p>',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return '<div class="crforms-html">' . wp_kses_post( (string) ( $field['content'] ?? '' ) ) . '</div>';
	}
}
