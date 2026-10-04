<?php
/**
 * Page break for multi-step forms.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a form into steps. The front-end script groups the fields between
 * page breaks into pages; without JavaScript the form shows as one page.
 */
final class PageBreak extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'page_break';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Page Break', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'page-break';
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
		return 320;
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
		return array( 'label' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function controls(): array {
		$controls = parent::controls();

		$controls['label']['label'] = __( 'Title of the next step', 'craftroq-forms' );

		return $controls + array(
			'next_text' => array(
				'type'  => 'text',
				'label' => __( '"Next" button text', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'prev_text' => array(
				'type'  => 'text',
				'label' => __( '"Previous" button text', 'craftroq-forms' ),
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'label'     => __( 'Next step', 'craftroq-forms' ),
			'next_text' => __( 'Next', 'craftroq-forms' ),
			'prev_text' => __( 'Previous', 'craftroq-forms' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		return sprintf(
			'<div class="crforms-page-break" data-title="%1$s" data-next="%2$s" data-prev="%3$s"></div>',
			esc_attr( (string) ( $field['label'] ?? '' ) ),
			esc_attr( (string) ( $field['next_text'] ?? '' ) ),
			esc_attr( (string) ( $field['prev_text'] ?? '' ) )
		);
	}
}
