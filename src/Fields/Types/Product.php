<?php
/**
 * Product field.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Fields\Types;

use CraftRoq\CRForms\Fields\FieldType;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Payments\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Something with a price: one fixed item, a choice of options, or an amount
 * the visitor enters (donations). Prices always come from the form settings,
 * never from the browser. A stored value is an array of label, price,
 * quantity and total.
 */
final class Product extends FieldType {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'product';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Product / Price', 'craftroq-forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function icon(): string {
		return 'cart';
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
		return 400;
	}

	/**
	 * {@inheritDoc}
	 */
	public function uses_fieldset( array $field ): bool {
		return in_array( $this->kind( $field ), array( 'radio', 'single' ), true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_required( array $field ): bool {
		// An empty list of options cannot be answered.
		return parent::is_required( $field ) && ( ! in_array( $this->kind( $field ), array( 'radio', 'select' ), true ) || array() !== $this->options( $field ) );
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
			'product_type'  => array(
				'type'    => 'select',
				'label'   => __( 'Pricing', 'craftroq-forms' ),
				'options' => array(
					'single' => __( 'One item with a fixed price', 'craftroq-forms' ),
					'radio'  => __( 'Choose one option (buttons)', 'craftroq-forms' ),
					'select' => __( 'Choose one option (dropdown)', 'craftroq-forms' ),
					'user'   => __( 'Visitor enters the amount', 'craftroq-forms' ),
				),
				'tab'     => 'general',
			),
			'price'         => array(
				'type'  => 'number',
				'label' => __( 'Price', 'craftroq-forms' ),
				'min'   => 0,
				'step'  => 0.01,
				'show'  => array( 'product_type' => array( 'single' ) ),
				'tab'   => 'general',
			),
			'choices'       => array(
				'type'  => 'choices',
				'label' => __( 'Options', 'craftroq-forms' ),
				'help'  => __( 'Put each option\'s price in the Value column.', 'craftroq-forms' ),
				'show'  => array( 'product_type' => array( 'radio', 'select' ) ),
				'tab'   => 'general',
			),
			'min_amount'    => array(
				'type'  => 'number',
				'label' => __( 'Minimum amount', 'craftroq-forms' ),
				'min'   => 0,
				'step'  => 0.01,
				'show'  => array( 'product_type' => array( 'user' ) ),
				'tab'   => 'general',
			),
			'show_quantity' => array(
				'type'  => 'checkbox',
				'label' => __( 'Let visitors choose a quantity', 'craftroq-forms' ),
				'show'  => array( 'product_type' => array( 'single', 'radio', 'select' ) ),
				'tab'   => 'general',
			),
			'max_quantity'  => array(
				'type'  => 'number',
				'label' => __( 'Maximum quantity', 'craftroq-forms' ),
				'min'   => 1,
				'max'   => 9999,
				'show'  => array( 'show_quantity' => array( 'true' ) ),
				'tab'   => 'general',
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function type_defaults(): array {
		return array(
			'label'         => __( 'Product', 'craftroq-forms' ),
			'product_type'  => 'single',
			'price'         => 10,
			'choices'       => array(
				array(
					'label'    => __( 'Basic', 'craftroq-forms' ),
					'value'    => '19',
					'selected' => true,
				),
				array(
					'label'    => __( 'Plus', 'craftroq-forms' ),
					'value'    => '49',
					'selected' => false,
				),
			),
			'min_amount'    => 1,
			'show_quantity' => false,
			'max_quantity'  => 10,
		);
	}

	/**
	 * Pricing kind.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private function kind( array $field ): string {
		$kind = (string) ( $field['product_type'] ?? 'single' );

		return in_array( $kind, array( 'single', 'radio', 'select', 'user' ), true ) ? $kind : 'single';
	}

	/**
	 * Options with numeric prices.
	 *
	 * @param array<string, mixed> $field Field.
	 * @return array<int, array{label: string, price: float, selected: bool}>
	 */
	private function options( array $field ): array {
		$options = array();

		foreach ( $this->choices( $field ) as $choice ) {
			$options[] = array(
				'label'    => $choice['label'],
				'price'    => is_numeric( $choice['value'] ) ? max( 0.0, (float) $choice['value'] ) : 0.0,
				'selected' => $choice['selected'],
			);
		}

		return $options;
	}

	/**
	 * Largest allowed quantity.
	 *
	 * @param array<string, mixed> $field Field.
	 */
	private function max_quantity( array $field ): int {
		return max( 1, min( 9999, (int) ( $field['max_quantity'] ?? 10 ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function initial_value( array $field ): mixed {
		foreach ( $this->options( $field ) as $index => $option ) {
			if ( $option['selected'] ) {
				return array( 'choice' => (string) $index );
			}
		}

		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function sanitize( mixed $raw ): mixed {
		$raw   = is_array( $raw ) ? $raw : array();
		$clean = array();

		foreach ( array( 'single', 'choice', 'quantity', 'amount' ) as $key ) {
			$clean[ $key ] = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
		}

		return $clean;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_empty( mixed $value ): bool {
		$value = (array) $value;

		return '' === ( $value['single'] ?? '' ) && '' === ( $value['choice'] ?? '' ) && '' === ( $value['amount'] ?? '' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function validate( array $field, mixed $value, Form $form ): mixed {
		$value    = (array) $value;
		$kind     = $this->kind( $field );
		$quantity = 1;

		if ( ! empty( $field['show_quantity'] ) && 'user' !== $kind ) {
			if ( ! ctype_digit( (string) $value['quantity'] ) ) {
				return new \WP_Error( 'quantity', __( 'Please enter a whole number.', 'craftroq-forms' ) );
			}
			$quantity = (int) $value['quantity'];
			if ( $quantity > $this->max_quantity( $field ) ) {
				/* translators: %d: maximum quantity */
				return new \WP_Error( 'quantity', sprintf( __( 'Please choose %d or fewer.', 'craftroq-forms' ), $this->max_quantity( $field ) ) );
			}
			if ( 0 === $quantity && ! empty( $field['required'] ) ) {
				return new \WP_Error( 'quantity', __( 'Please choose at least one.', 'craftroq-forms' ) );
			}
		}

		if ( 'user' === $kind ) {
			$amount = str_replace( ',', '.', (string) $value['amount'] );
			$min    = (float) ( $field['min_amount'] ?? 0 );
			if ( ! is_numeric( $amount ) || (float) $amount <= 0 ) {
				return new \WP_Error( 'amount', __( 'Please enter an amount.', 'craftroq-forms' ) );
			}
			if ( (float) $amount < $min ) {
				/* translators: %s: minimum amount */
				return new \WP_Error( 'amount', sprintf( __( 'The minimum amount is %s.', 'craftroq-forms' ), Currency::format( $min ) ) );
			}
			$price = Currency::round( (float) $amount );
			$label = (string) ( $field['label'] ?? '' );
		} elseif ( 'single' === $kind ) {
			$price = Currency::round( max( 0.0, (float) ( $field['price'] ?? 0 ) ) );
			$label = (string) ( $field['label'] ?? '' );
		} else {
			$options = $this->options( $field );
			$index   = (string) $value['choice'];
			if ( ! ctype_digit( $index ) || ! isset( $options[ (int) $index ] ) ) {
				return new \WP_Error( 'choice', __( 'Please choose one of the options.', 'craftroq-forms' ) );
			}
			$price = Currency::round( $options[ (int) $index ]['price'] );
			$label = $options[ (int) $index ]['label'];
		}

		return array(
			'label'    => $label,
			'price'    => $price,
			'quantity' => $quantity,
			'total'    => Currency::round( $price * $quantity ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function to_text( array $field, mixed $value ): string {
		if ( ! is_array( $value ) || ! isset( $value['total'] ) ) {
			return '';
		}

		$quantity = (int) ( $value['quantity'] ?? 1 );
		$line     = (string) ( $value['label'] ?? '' );

		if ( $quantity > 1 ) {
			$line .= ' × ' . $quantity;
		}

		return trim( $line . ' — ' . Currency::format( (float) $value['total'] ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_input( array $field, mixed $value, array $ctx ): string {
		$kind     = $this->kind( $field );
		$value    = is_array( $value ) ? $value : array();
		$quantity = ! empty( $field['show_quantity'] ) && 'user' !== $kind;
		$required = ! empty( $ctx['aria']['required'] );
		$selected = (string) ( $value['choice'] ?? '' );
		$html     = '<div class="crforms-product crforms-product--' . esc_attr( $kind ) . '" data-kind="' . esc_attr( $kind ) . '">';

		if ( 'single' === $kind ) {
			$price = (float) ( $field['price'] ?? 0 );
			$html .= sprintf(
				'<input type="hidden" name="%1$s[single]" value="1"><span class="crforms-product__price" data-price="%2$s">%3$s</span>',
				esc_attr( $ctx['name'] ),
				esc_attr( (string) $price ),
				esc_html( Currency::format( $price ) )
			);
		} elseif ( 'radio' === $kind ) {
			$html .= '<ul class="crforms-choices crforms-product__options">';
			foreach ( $this->options( $field ) as $index => $option ) {
				$id    = $ctx['id'] . '-' . $index;
				$html .= sprintf(
					'<li class="crforms-choice crforms-product__option"><input%1$s> <label for="%2$s"><span>%3$s</span> <strong class="crforms-product__option-price">%4$s</strong></label></li>',
					self::attributes(
						array(
							'type'       => 'radio',
							'id'         => $id,
							'name'       => $ctx['name'] . '[choice]',
							'value'      => (string) $index,
							'data-price' => (string) $option['price'],
							'checked'    => $selected === (string) $index,
							'required'   => $required,
						)
					),
					esc_attr( $id ),
					esc_html( $option['label'] ),
					esc_html( Currency::format( $option['price'] ) )
				);
			}
			$html .= '</ul>';
		} elseif ( 'select' === $kind ) {
			$html .= '<select' . self::attributes(
				array_merge(
					array(
						'id'    => $ctx['id'],
						'name'  => $ctx['name'] . '[choice]',
						'class' => 'crforms-input crforms-select',
					),
					$ctx['aria']
				)
			) . '>' . self::select_placeholder();
			foreach ( $this->options( $field ) as $index => $option ) {
				$html .= sprintf(
					'<option value="%1$s" data-price="%2$s"%3$s>%4$s — %5$s</option>',
					esc_attr( (string) $index ),
					esc_attr( (string) $option['price'] ),
					$selected === (string) $index ? ' selected' : '',
					esc_html( $option['label'] ),
					esc_html( Currency::format( $option['price'] ) )
				);
			}
			$html .= '</select>';
		} else {
			$symbol = Currency::config()['symbol'];
			$html  .= sprintf(
				'<div class="crforms-product__amount"><span class="crforms-product__symbol" aria-hidden="true">%1$s</span><input%2$s></div>',
				esc_html( trim( $symbol ) ),
				self::attributes(
					array_merge(
						array(
							'type'      => 'number',
							'id'        => $ctx['id'],
							'name'      => $ctx['name'] . '[amount]',
							'class'     => 'crforms-input',
							'min'       => (float) ( $field['min_amount'] ?? 0 ),
							'step'      => 'any',
							'inputmode' => 'decimal',
							'value'     => (string) ( $value['amount'] ?? '' ),
						),
						$ctx['aria']
					)
				)
			);
		}

		if ( $quantity ) {
			$html .= sprintf(
				'<label class="crforms-product__qty"><span>%1$s</span><input%2$s></label>',
				esc_html__( 'Quantity', 'craftroq-forms' ),
				self::attributes(
					array(
						'type'      => 'number',
						'name'      => $ctx['name'] . '[quantity]',
						'class'     => 'crforms-input crforms-product__quantity',
						'min'       => $required ? 1 : 0,
						'max'       => $this->max_quantity( $field ),
						'step'      => 1,
						'inputmode' => 'numeric',
						'value'     => '' !== (string) ( $value['quantity'] ?? '' ) ? (string) $value['quantity'] : '1',
					)
				)
			);
		}

		return $html . '</div>';
	}
}
