<?php
/**
 * Safe arithmetic formula evaluator.
 *
 * @package CraftRoq\CRForms
 */

namespace CraftRoq\CRForms\Calculations;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates formulas such as "({field:2} * {field:3}) + round({field:4} / 3, 2)"
 * without eval(). Mirrors evaluate() in form.js, so the browser and the
 * server always agree.
 *
 * Grammar:
 *   expr    := term (( '+' | '-' ) term)*
 *   term    := factor (( '*' | '/' | '%' ) factor)*
 *   factor  := ( '+' | '-' ) factor | primary
 *   primary := NUMBER | '{field:' ID '}' | NAME '(' expr (',' expr)* ')' | '(' expr ')'
 *
 * Functions: round(x[, decimals]), ceil, floor, abs, min, max, sqrt, pow.
 * Division by zero gives 0. Any syntax error makes the whole formula 0.
 */
final class Formula {

	/**
	 * Tokens of the formula being evaluated.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $tokens = array();

	private int $pos = 0;

	/**
	 * Resolves a field ID to its numeric value.
	 *
	 * @var callable(int): float
	 */
	private $resolve;

	/**
	 * Constructor.
	 *
	 * @param callable(int): float $resolve Field ID => number.
	 */
	private function __construct( callable $resolve ) {
		$this->resolve = $resolve;
	}

	/**
	 * Evaluates a formula.
	 *
	 * @param string               $formula Formula.
	 * @param callable(int): float $resolve Field ID => number.
	 */
	public static function evaluate( string $formula, callable $resolve ): float {
		$parser = new self( $resolve );

		try {
			$parser->tokens = self::tokenize( $formula );
			if ( array() === $parser->tokens ) {
				return 0.0;
			}
			$value = $parser->expr();
			if ( count( $parser->tokens ) !== $parser->pos ) {
				throw new \InvalidArgumentException( 'Unexpected token' );
			}
		} catch ( \InvalidArgumentException $e ) {
			return 0.0;
		}

		return is_finite( $value ) ? $value : 0.0;
	}

	/**
	 * Field IDs a formula refers to.
	 *
	 * @param string $formula Formula.
	 * @return int[]
	 */
	public static function references( string $formula ): array {
		preg_match_all( '/\{field:(\d+)\}/', $formula, $matches );

		return array_values( array_unique( array_map( 'intval', $matches[1] ) ) );
	}

	/**
	 * Splits a formula into tokens.
	 *
	 * @param string $formula Formula.
	 * @return array<int, array{0: string, 1: string}>
	 * @throws \InvalidArgumentException On an unknown character.
	 */
	private static function tokenize( string $formula ): array {
		$tokens = array();
		$length = strlen( $formula );
		$i      = 0;

		while ( $i < $length ) {
			$char = $formula[ $i ];

			if ( ctype_space( $char ) ) {
				++$i;
				continue;
			}

			if ( preg_match( '/\G\{field:(\d+)\}/', $formula, $match, 0, $i ) ) {
				$tokens[] = array( 'ref', $match[1] );
				$i       += strlen( $match[0] );
				continue;
			}

			if ( preg_match( '/\G(\d+\.?\d*|\.\d+)/', $formula, $match, 0, $i ) ) {
				$tokens[] = array( 'num', $match[1] );
				$i       += strlen( $match[0] );
				continue;
			}

			if ( preg_match( '/\G([a-z]+)/i', $formula, $match, 0, $i ) ) {
				$tokens[] = array( 'name', strtolower( $match[1] ) );
				$i       += strlen( $match[0] );
				continue;
			}

			if ( str_contains( '+-*/%(),', $char ) ) {
				$tokens[] = array( 'op', $char );
				++$i;
				continue;
			}

			throw new \InvalidArgumentException( 'Unexpected character' );
		}

		return $tokens;
	}

	/**
	 * The current token, or null at the end.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function peek(): ?array {
		return $this->tokens[ $this->pos ] ?? null;
	}

	/**
	 * Consumes an operator, if it is next.
	 *
	 * @param string $op Operator.
	 */
	private function accept( string $op ): bool {
		$token = $this->peek();

		if ( $token && 'op' === $token[0] && $op === $token[1] ) {
			++$this->pos;
			return true;
		}

		return false;
	}

	/**
	 * Requires an operator.
	 *
	 * @param string $op Operator.
	 * @throws \InvalidArgumentException When it is missing.
	 */
	private function expect( string $op ): void {
		if ( ! $this->accept( $op ) ) {
			throw new \InvalidArgumentException( 'Expected ' . $op ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught in evaluate(); never shown.
		}
	}

	/**
	 * Addition and subtraction.
	 */
	private function expr(): float {
		$value = $this->term();

		while ( true ) {
			if ( $this->accept( '+' ) ) {
				$value += $this->term();
			} elseif ( $this->accept( '-' ) ) {
				$value -= $this->term();
			} else {
				return $value;
			}
		}
	}

	/**
	 * Multiplication, division and remainder.
	 */
	private function term(): float {
		$value = $this->factor();

		while ( true ) {
			if ( $this->accept( '*' ) ) {
				$value *= $this->factor();
			} elseif ( $this->accept( '/' ) ) {
				$divisor = $this->factor();
				$value   = 0.0 === $divisor ? 0.0 : $value / $divisor;
			} elseif ( $this->accept( '%' ) ) {
				$divisor = $this->factor();
				$value   = 0.0 === $divisor ? 0.0 : fmod( $value, $divisor );
			} else {
				return $value;
			}
		}
	}

	/**
	 * Unary signs.
	 */
	private function factor(): float {
		if ( $this->accept( '-' ) ) {
			return -$this->factor();
		}
		if ( $this->accept( '+' ) ) {
			return $this->factor();
		}

		return $this->primary();
	}

	/**
	 * Numbers, field references, functions and parentheses.
	 *
	 * @throws \InvalidArgumentException On a syntax error.
	 */
	private function primary(): float {
		$token = $this->peek();

		if ( null === $token ) {
			throw new \InvalidArgumentException( 'Unexpected end' );
		}

		if ( 'num' === $token[0] ) {
			++$this->pos;
			return (float) $token[1];
		}

		if ( 'ref' === $token[0] ) {
			++$this->pos;
			return (float) ( $this->resolve )( (int) $token[1] );
		}

		if ( 'name' === $token[0] ) {
			++$this->pos;
			$this->expect( '(' );
			$args = array( $this->expr() );
			while ( $this->accept( ',' ) ) {
				$args[] = $this->expr();
			}
			$this->expect( ')' );
			return self::call( $token[1], $args );
		}

		if ( $this->accept( '(' ) ) {
			$value = $this->expr();
			$this->expect( ')' );
			return $value;
		}

		throw new \InvalidArgumentException( 'Unexpected token' );
	}

	/**
	 * Runs a function.
	 *
	 * @param string  $name Function name.
	 * @param float[] $args Arguments.
	 * @throws \InvalidArgumentException For an unknown function.
	 */
	private static function call( string $name, array $args ): float {
		switch ( $name ) {
			case 'round':
				$decimals = (int) ( $args[1] ?? 0 );
				return round( $args[0], max( 0, min( 10, $decimals ) ) );
			case 'ceil':
				return ceil( $args[0] );
			case 'floor':
				return floor( $args[0] );
			case 'abs':
				return abs( $args[0] );
			case 'min':
				return (float) min( $args );
			case 'max':
				return (float) max( $args );
			case 'sqrt':
				return $args[0] < 0 ? 0.0 : sqrt( $args[0] );
			case 'pow':
				return (float) pow( $args[0], $args[1] ?? 1 );
		}

		throw new \InvalidArgumentException( 'Unknown function' );
	}
}
