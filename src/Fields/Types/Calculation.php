<?php
/**
 * Calculation field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Payments\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the result of a formula over other fields, e.g. {field:3} * {field:4}.
 * The browser updates it as visitors type; the server computes the stored
 * value itself, so it cannot be tampered with.
 */
final class Calculation extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'calculation';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Calculation', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'calculator';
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
		return 420;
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
	protected function type_controls(): array {
		return array(
			'formula'      => array(
				'type'        => 'textarea',
				'label'       => __( 'Formula', 'craftroq-forms' ),
				'help'        => __( 'Use + − * / % and ( ), field tags such as {field:3}, and round(), ceil(), floor(), min(), max(), abs(), sqrt(), pow(). Choice fields count their value; checkboxes add up the checked values.', 'craftroq-forms' ),
				'placeholder' => '{field:3} * {field:4}',
				'tags'        => 'fields',
				'rows'        => 3,
				'tab'         => 'general',
			),
			'format'       => array(
				'type'    => 'select',
				'label'   => __( 'Show as', 'craftroq-forms' ),
				'options' => array(
					'number'   => __( 'Number', 'craftroq-forms' ),
					'currency' => __( 'Price', 'craftroq-forms' ),
				),
				'tab'     => 'general',
			),
			'decimals'     => array(
				'type'  => 'number',
				'label' => __( 'Decimal places', 'craftroq-forms' ),
				'min'   => 0,
				'max'   => 6,
				'show'  => array( 'format' => array( 'number' ) ),
				'tab'   => 'general',
			),
			'add_to_total' => array(
				'type'  => 'checkbox',
				'label' => __( 'Add the result to the order total', 'craftroq-forms' ),
				'tab'   => 'general',
			),
			'prefix'       => array(
				'type'  => 'text',
				'label' => __( 'Prefix', 'craftroq-forms' ),
				'show'  => array( 'format' => array( 'number' ) ),
				'tab'   => 'advanced',
			),
			'suffix'       => array(
				'type'  => 'text',
				'label' => __( 'Suffix', 'craftroq-forms' ),
				'show'  => array( 'format' => array( 'number' ) ),
				'tab'   => 'advanced',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'formula'      => '',
			'format'       => 'number',
			'decimals'     => 2,
			'add_to_total' => false,
			'prefix'       => '',
			'suffix'       => '',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		// The server works the value out itself; whatever the browser sends is ignored.
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		return '';
	}

	/**
	 * Formats a result.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param float                $value Value.
	 */
	public static function display( array $field, float $value ): string {
		if ( 'currency' === ( $field['format'] ?? 'number' ) ) {
			return Currency::format( $value );
		}

		$decimals = max( 0, min( 6, (int) ( $field['decimals'] ?? 2 ) ) );

		return self::affix( (string) ( $field['prefix'] ?? '' ), false ) . number_format_i18n( $value, $decimals ) . self::affix( (string) ( $field['suffix'] ?? '' ), true );
	}

	/**
	 * A prefix or suffix with a space before words ("5 items") but not symbols ("$5", "5%").
	 *
	 * @param string $text   Prefix or suffix.
	 * @param bool   $suffix Whether it goes after the number.
	 */
	public static function affix( string $text, bool $suffix ): string {
		if ( '' === $text ) {
			return '';
		}

		$edge = $suffix ? mb_substr( $text, 0, 1 ) : mb_substr( $text, -1 );

		if ( ! preg_match( '/[\p{L}\p{N}]/u', $edge ) ) {
			return $text;
		}

		return $suffix ? ' ' . $text : $text . ' ';
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		return is_numeric( $value ) ? self::display( $field, (float) $value ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$currency = 'currency' === ( $field['format'] ?? 'number' );

		return sprintf(
			'<div class="crforms-calc"><output%1$s>%2$s</output><input type="hidden" name="%3$s" value=""></div>',
			self::attributes(
				array(
					'id'            => $ctx['id'],
					'class'         => 'crforms-calc__value',
					'aria-live'     => 'polite',
					'data-formula'  => (string) ( $field['formula'] ?? '' ),
					'data-format'   => $currency ? 'currency' : 'number',
					'data-decimals' => $currency ? Currency::decimals() : max( 0, min( 6, (int) ( $field['decimals'] ?? 2 ) ) ),
					'data-prefix'   => $currency ? null : self::affix( (string) ( $field['prefix'] ?? '' ), false ),
					'data-suffix'   => $currency ? null : self::affix( (string) ( $field['suffix'] ?? '' ), true ),
					'data-total'    => ! empty( $field['add_to_total'] ) ? '1' : null,
				)
			),
			esc_html( self::display( $field, 0.0 ) ),
			esc_attr( $ctx['name'] )
		);
	}
}
