<?php
/**
 * Option price calculation.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a price spec ({type, amount}) into a money amount for one unit.
 *
 * Built-in types: `none`, `flat` (the amount), `percent` (amount % of the base
 * price). The base is the active price of the selected product or variation and
 * never includes other options, so percentages do not compound. Each amount is
 * rounded to the store's price decimals, so displayed option prices add up to
 * the line price exactly.
 *
 * A spec may also say how often it is charged (`charge`): per item (the
 * default, multiplied by the quantity) or once per cart line (`line`, a
 * one-time fee). The amount is computed the same way for both.
 *
 * Pure: no WordPress calls. `tests/shared/pricing-cases.json` pins it against
 * the storefront preview (assets/src/frontend/pricing.ts).
 */
class Price_Calculator {

	/**
	 * Charged for every unit (default; a spec without `charge`).
	 */
	public const CHARGE_ITEM = 'item';

	/**
	 * Charged once per cart line, whatever the quantity (a one-time fee).
	 */
	public const CHARGE_LINE = 'line';

	/**
	 * Price type handlers: fn( array $spec, float $base, array $context ): float.
	 *
	 * @var array<string, callable>
	 */
	private array $types;

	/**
	 * Store price decimals.
	 *
	 * @var int
	 */
	private int $decimals;

	/**
	 * Constructor.
	 *
	 * @param int                     $decimals    Store price decimals (wc_get_price_decimals()).
	 * @param array<string, callable> $extra_types Additional price types (from `wpm_pcf_price_types`).
	 */
	public function __construct( int $decimals, array $extra_types = [] ) {
		$this->decimals = max( 0, $decimals );
		$this->types    = array_merge( $extra_types, self::builtin_types() );
	}

	/**
	 * Built-in price types. They always win over filtered ones of the same name.
	 *
	 * @return array<string, callable>
	 */
	public static function builtin_types(): array {
		// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- every price type shares one signature.
		return [
			'none'    => static fn( array $spec, float $base ): float => 0.0,
			'flat'    => static fn( array $spec, float $base ): float => (float) ( $spec['amount'] ?? 0 ),
			'percent' => static fn( array $spec, float $base ): float => $base * (float) ( $spec['amount'] ?? 0 ) / 100,
		];
		// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter
	}

	/**
	 * How often a spec is charged: CHARGE_LINE when it says so, CHARGE_ITEM
	 * otherwise (missing or unknown values, and every spec saved before the
	 * setting existed).
	 *
	 * @param array<string, mixed> $spec Price spec.
	 */
	public static function charge( array $spec ): string {
		return self::CHARGE_LINE === ( $spec['charge'] ?? null ) ? self::CHARGE_LINE : self::CHARGE_ITEM;
	}

	/**
	 * Whether a price type can be computed.
	 *
	 * @param string $type Price type.
	 */
	public function supports( string $type ): bool {
		return isset( $this->types[ $type ] );
	}

	/**
	 * Registered price type names.
	 *
	 * @return string[]
	 */
	public function type_names(): array {
		return array_keys( $this->types );
	}

	/**
	 * Unit amount of one price spec, rounded to the store's decimals.
	 *
	 * @param array<string, mixed> $spec    Price spec: type + amount.
	 * @param float                $base    Base unit price of the product or variation.
	 * @param array<string, mixed> $context Extra context for custom types (value, field, quantity).
	 * @throws \InvalidArgumentException For an unknown price type; callers check supports() first.
	 */
	public function amount( array $spec, float $base, array $context = [] ): float {
		$type = (string) ( $spec['type'] ?? 'none' );
		if ( ! isset( $this->types[ $type ] ) ) {
			throw new \InvalidArgumentException( esc_html( "Unknown price type: {$type}" ) );
		}
		$raw = (float) call_user_func( $this->types[ $type ], $spec, $base, $context );
		return $this->round( $raw );
	}

	/**
	 * Rounds half away from zero to the store's decimals.
	 *
	 * @param float $amount Amount.
	 */
	public function round( float $amount ): float {
		$rounded = round( $amount, $this->decimals, PHP_ROUND_HALF_UP );
		// Normalise -0.0 so it never displays as "-€0.00".
		return 0.0 === $rounded ? 0.0 : $rounded;
	}
}
