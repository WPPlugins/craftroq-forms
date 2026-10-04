<?php
/**
 * Website URL field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Forms\Form;

defined( 'ABSPATH' ) || exit;

/**
 * An http or https URL.
 */
class Url extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'url';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Website / URL', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'link';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 100;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'url';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function autocomplete( array $field ): string {
		return 'url';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_controls(): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_attributes( array $field ): array {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$url = (string) $value;

		// Visitors often leave out the scheme.
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
			$url = 'https://' . $url;
		}

		$clean = esc_url_raw( $url, array( 'http', 'https' ) );

		$host = (string) wp_parse_url( $clean, PHP_URL_HOST );

		if ( '' === $clean || false === filter_var( $clean, FILTER_VALIDATE_URL ) || ! str_contains( $host, '.' ) ) {
			return new \WP_Error( 'invalid_url', __( 'Please enter a valid URL.', 'craftroq-forms' ) );
		}

		return $clean;
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_html( array $field, mixed $value ): string {
		$url = esc_url( (string) $value, array( 'http', 'https' ) );

		return '' !== $url ? sprintf( '<a href="%1$s" rel="noopener noreferrer nofollow" target="_blank">%2$s</a>', $url, esc_html( (string) $value ) ) : '';
	}
}
