<?php
/**
 * Consent checkbox.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * A single checkbox for privacy, terms or marketing consent.
 */
class Consent extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'consent';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Consent / GDPR', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'shield';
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
		return 210;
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
			'consent_text' => array(
				'type'  => 'html',
				'label' => __( 'Checkbox text', 'craftroq-forms' ),
				'help'  => __( 'Links are allowed, e.g. to your privacy policy.', 'craftroq-forms' ),
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		$policy = get_privacy_policy_url();
		$text   = $policy
			/* translators: %s: privacy policy URL */
			? sprintf( __( 'I agree to the storage of my data as described in the <a href="%s" target="_blank">privacy policy</a>.', 'craftroq-forms' ), esc_url( $policy ) )
			: __( 'I agree to the storage of the data I submit with this form.', 'craftroq-forms' );

		return array(
			'label'        => __( 'Consent', 'craftroq-forms' ),
			'required'     => true,
			'consent_text' => $text,
		);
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
	public function sanitize( mixed $raw ): mixed {
		return ( is_scalar( $raw ) && '' !== (string) $raw ) ? '1' : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		return '1';
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return '1' === (string) $value ? __( 'Accepted', 'craftroq-forms' ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$attributes = array_merge(
			array(
				'type'    => 'checkbox',
				'id'      => $ctx['id'],
				'name'    => $ctx['name'],
				'value'   => '1',
				'checked' => '1' === (string) $value,
			),
			$ctx['aria']
		);

		return sprintf(
			'<div class="crforms-choice crforms-consent"><input%1$s> <label for="%2$s">%3$s</label></div>',
			self::attributes( $attributes ),
			esc_attr( $ctx['id'] ),
			wp_kses_post( (string) ( $field['consent_text'] ?? '' ) )
		);
	}
}
