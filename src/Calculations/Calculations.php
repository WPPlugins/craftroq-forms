<?php
/**
 * Server-side calculation of formula, product and total fields.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Calculations;

use CraftRoq\CRForms\Fields\Types\Calculation;
use CraftRoq\CRForms\Forms\Form;
use CraftRoq\CRForms\Payments\Currency;

defined( 'ABSPATH' ) || exit;

/**
 * Fills in calculation and total fields from the validated values of a
 * submission. The browser shows the same numbers live, but only these are stored.
 */
final class Calculations {

	/**
	 * Hooks into submissions.
	 */
	public function register(): void {
		add_filter( 'crforms_submission_values', array( $this, 'compute' ), 10, 2 );
	}

	/**
	 * Computes calculation and total values.
	 *
	 * @param array<int, mixed> $values Validated values keyed by field ID. Hidden fields are missing.
	 * @param Form              $form   Form.
	 * @return array<int, mixed>
	 */
	public function compute( array $values, Form $form ): array {
		$fields = array();
		foreach ( $form->fields as $field ) {
			$fields[ (int) ( $field['id'] ?? 0 ) ] = $field;
		}

		$cache    = array();
		$visiting = array();

		$resolve = function ( int $id ) use ( &$resolve, &$cache, &$visiting, $fields, &$values ): float {
			if ( isset( $cache[ $id ] ) ) {
				return $cache[ $id ];
			}

			$field = $fields[ $id ] ?? null;

			// Missing, hidden by conditional logic, or part of a loop of formulas: 0.
			if ( null === $field || ! array_key_exists( $id, $values ) || isset( $visiting[ $id ] ) ) {
				return 0.0;
			}

			$visiting[ $id ] = true;
			$number          = 0.0;

			switch ( $field['type'] ?? '' ) {
				case 'calculation':
					$number        = Formula::evaluate( (string) ( $field['formula'] ?? '' ), $resolve );
					$number        = 'currency' === ( $field['format'] ?? '' )
						? Currency::round( $number )
						: round( $number, max( 0, min( 6, (int) ( $field['decimals'] ?? 2 ) ) ) );
					$values[ $id ] = $number;
					break;

				case 'total':
					$number        = $this->total( $fields, $resolve, $values );
					$values[ $id ] = $number;
					break;

				default:
					$number = self::number( $values[ $id ] );
			}

			unset( $visiting[ $id ] );
			$cache[ $id ] = $number;

			return $number;
		};

		foreach ( $fields as $id => $field ) {
			if ( in_array( $field['type'] ?? '', array( 'calculation', 'total' ), true ) && array_key_exists( $id, $values ) ) {
				$resolve( $id );
			}
		}

		return $values;
	}

	/**
	 * Sum of products and of calculations marked "add to total".
	 *
	 * @param array<int, array<string, mixed>> $fields  Fields keyed by ID.
	 * @param callable(int): float             $resolve Resolver.
	 * @param array<int, mixed>                $values  Values.
	 */
	private function total( array $fields, callable $resolve, array $values ): float {
		$sum = 0.0;

		foreach ( $fields as $id => $field ) {
			if ( ! array_key_exists( $id, $values ) ) {
				continue;
			}
			if ( 'product' === ( $field['type'] ?? '' ) || ( 'calculation' === ( $field['type'] ?? '' ) && ! empty( $field['add_to_total'] ) ) ) {
				$sum += $resolve( $id );
			}
		}

		return Currency::round( max( 0.0, $sum ) );
	}

	/**
	 * Numeric value of a stored field value. Products count their total,
	 * lists (checkboxes) add up their numeric values.
	 *
	 * @param mixed $value Value.
	 */
	public static function number( mixed $value ): float {
		if ( is_array( $value ) ) {
			if ( isset( $value['total'] ) ) {
				return (float) $value['total'];
			}
			// Only lists are added up. Keyed values with no total (an unselected product's raw
			// quantity, an address's postcode) are not amounts.
			if ( ! array_is_list( $value ) ) {
				return 0.0;
			}
			$sum = 0.0;
			foreach ( $value as $item ) {
				if ( is_numeric( $item ) ) {
					$sum += (float) $item;
				}
			}
			return $sum;
		}

		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * Display text of a calculation result.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param float                $value Value.
	 */
	public static function display( array $field, float $value ): string {
		return Calculation::display( $field, $value );
	}

	/**
	 * The order total of an entry's data, or 0.
	 *
	 * @param array<int, mixed> $data Entry data: field ID => label, type, value.
	 */
	public static function order_total( array $data ): float {
		foreach ( $data as $item ) {
			if ( is_array( $item ) && 'total' === ( $item['type'] ?? '' ) && is_numeric( $item['value'] ?? null ) ) {
				return (float) $item['value'];
			}
		}

		return 0.0;
	}
}
