<?php
/**
 * Currencies and money formatting.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The site currency (Settings › General) and how amounts are shown.
 */
final class Currency {

	/**
	 * Supported currencies: code => [symbol, decimals, symbol after the amount].
	 *
	 * @return array<string, array{0: string, 1: int, 2: bool}>
	 */
	public static function all(): array {
		return array(
			'USD' => array( '$', 2, false ),
			'EUR' => array( '€', 2, false ),
			'GBP' => array( '£', 2, false ),
			'INR' => array( '₹', 2, false ),
			'AUD' => array( 'A$', 2, false ),
			'CAD' => array( 'C$', 2, false ),
			'NZD' => array( 'NZ$', 2, false ),
			'SGD' => array( 'S$', 2, false ),
			'HKD' => array( 'HK$', 2, false ),
			'JPY' => array( '¥', 0, false ),
			'CNY' => array( '¥', 2, false ),
			'CHF' => array( 'CHF ', 2, false ),
			'SEK' => array( ' kr', 2, true ),
			'NOK' => array( ' kr', 2, true ),
			'DKK' => array( ' kr', 2, true ),
			'PLN' => array( ' zł', 2, true ),
			'BRL' => array( 'R$', 2, false ),
			'MXN' => array( 'MX$', 2, false ),
			'ZAR' => array( 'R', 2, false ),
			'AED' => array( 'AED ', 2, false ),
			'SAR' => array( 'SAR ', 2, false ),
			'MYR' => array( 'RM', 2, false ),
			'PHP' => array( '₱', 2, false ),
			'THB' => array( '฿', 2, false ),
			'IDR' => array( 'Rp', 0, false ),
			'KRW' => array( '₩', 0, false ),
			'TRY' => array( '₺', 2, false ),
		);
	}

	/**
	 * The site currency code.
	 */
	public static function code(): string {
		$plugin = crforms();
		$code   = $plugin ? strtoupper( (string) $plugin->settings()->get( 'currency' ) ) : 'USD';

		return isset( self::all()[ $code ] ) ? $code : 'USD';
	}

	/**
	 * Decimal places of the site currency.
	 */
	public static function decimals(): int {
		return self::all()[ self::code() ][1];
	}

	/**
	 * Rounds an amount to the currency's precision.
	 *
	 * @param float $amount Amount.
	 */
	public static function round( float $amount ): float {
		return round( $amount, self::decimals() );
	}

	/**
	 * Formats an amount, e.g. "$1,250.00".
	 *
	 * @param float $amount Amount.
	 */
	public static function format( float $amount ): string {
		[ $symbol, $decimals, $after ] = self::all()[ self::code() ];

		$number = number_format_i18n( $amount, $decimals );

		return $after ? $number . $symbol : $symbol . $number;
	}

	/**
	 * Settings for the front-end script.
	 *
	 * @return array{code: string, symbol: string, decimals: int, after: bool}
	 */
	public static function config(): array {
		[ $symbol, $decimals, $after ] = self::all()[ self::code() ];

		return array(
			'code'     => self::code(),
			'symbol'   => $symbol,
			'decimals' => $decimals,
			'after'    => $after,
		);
	}
}
