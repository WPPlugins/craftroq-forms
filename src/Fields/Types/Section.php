<?php
/**
 * Section heading.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;

defined( 'ABSPATH' ) || exit;

/**
 * A heading and optional text that splits a long form into sections.
 */
class Section extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'section';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Section Heading', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'heading';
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
		return 300;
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
		return array( 'label', 'description', 'css_class' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array(
			'divider' => array(
				'type'  => 'checkbox',
				'label' => __( 'Show a divider line', 'craftroq-forms' ),
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array( 'divider' => true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$html = '<h3 class="crforms-section-title">' . esc_html( (string) ( $field['label'] ?? '' ) ) . '</h3>';

		if ( '' !== (string) ( $field['description'] ?? '' ) ) {
			$html .= '<p class="crforms-section-text">' . esc_html( (string) $field['description'] ) . '</p>';
		}

		return '<div class="crforms-section' . ( ! empty( $field['divider'] ) ? ' has-divider' : '' ) . '">' . $html . '</div>';
	}
}
