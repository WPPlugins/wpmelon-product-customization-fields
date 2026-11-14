<?php
/**
 * One-time option fees in the cart.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Cart;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Charges the options set to "Once per line" as WooCommerce cart fees.
 *
 * Every cart line whose selection has a once-per-line amount gets one fee per
 * field, named "{product name}: {field label}". The fee id contains the cart
 * item key, so the same product added as two lines pays the fee twice, and a
 * line's quantity never changes it. Fees are rebuilt from the stored
 * selections on every totals calculation (WooCommerce clears them first), so
 * they follow the current groups like the line prices do, and "Order again"
 * re-creates them with the lines it adds.
 *
 * The fee follows the product's tax status and tax class. Amounts are
 * converted by the line's price filter factor, like the option rows
 * (Cart_Pricing::display_factor()).
 *
 * WooCommerce fees are amounts before tax. When the store enters prices with
 * tax, the fee is reduced to its amount before tax the way WooCommerce
 * reduces the product's own price, and while the customer pays the same rates
 * its taxes are replaced by the ones taken out, so the customer pays exactly
 * the amount the merchant entered (a fee recomputed from a rounded net amount
 * can be a cent off).
 */
class Cart_Fees {

	/**
	 * Fee id prefix.
	 */
	public const ID_PREFIX = 'wpm-pcf-';

	/**
	 * Fee object property with the fee's origin: product_id, group_id, field_id.
	 */
	public const PROP = 'wpm_pcf';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Taxes (in cents) that keep a fee's entered amount exact, by fee id. Built
	 * by add_fees() for stores that enter prices with tax.
	 *
	 * @var array<string, array<int|string, float>>
	 */
	private array $inclusive_taxes = [];

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_cart_calculate_fees', [ $this, 'add_fees' ] );
		add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', [ $this, 'fee_taxes' ], 10, 2 );
	}

	/**
	 * Adds the one-time fees of every cart line.
	 *
	 * @param mixed $cart Cart.
	 */
	public function add_fees( $cart ): void {
		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}
		$this->inclusive_taxes = [];
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( is_array( $item ) ) {
				$this->add_item_fees( $cart, (string) $key, $item );
			}
		}
	}

	/**
	 * Replaces WooCommerce's taxes for one of our fees with the taxes taken out
	 * of its entered amount, when the customer is taxed with those same rates.
	 *
	 * @param mixed $taxes Fee taxes in cents, keyed by tax rate id.
	 * @param mixed $fee   Fee being totalled (its `object` is the cart fee).
	 * @return mixed
	 */
	public function fee_taxes( $taxes, $fee ) {
		$id        = is_object( $fee ) && is_object( $fee->object ?? null ) ? (string) ( $fee->object->id ?? '' ) : '';
		$inclusive = $this->inclusive_taxes[ $id ] ?? null;
		if ( null === $inclusive || ! is_array( $taxes ) || [] === $taxes ) {
			return $taxes;
		}
		$charged = array_keys( $taxes );
		$entered = array_keys( $inclusive );
		sort( $charged );
		sort( $entered );
		return $charged === $entered ? $inclusive : $taxes;
	}

	/**
	 * Adds the fees of one cart line.
	 *
	 * @param \WC_Cart             $cart Cart.
	 * @param string               $key  Cart item key.
	 * @param array<string, mixed> $item Cart item.
	 */
	private function add_item_fees( \WC_Cart $cart, string $key, array $item ): void {
		$product = $item['data'] ?? null;
		$values  = Cart_Handler::stored_values( $item );
		if ( ! $product instanceof \WC_Product || [] === $values ) {
			return;
		}

		$selections = $this->plugin->selections();
		$selection  = $selections->evaluate( $product, $values, $this->plugin->cart_pricing()->base_price( $product ), true, Cart_Handler::quantity( $item ), $selections->item_context( $item ) );
		if ( 0.0 === $selection->once ) {
			return;
		}

		$factor    = $this->plugin->cart_pricing()->display_factor( $product );
		$taxable   = $product->is_taxable();
		$tax_class = $product->get_tax_class();

		foreach ( $selection->lines as $line ) {
			$amount = $this->plugin->prices()->round( (float) $line['once'] * $factor );
			if ( 0.0 === $amount ) {
				continue;
			}

			$id  = sprintf( '%s%s-%d-%s', self::ID_PREFIX, $key, $line['group_id'], $line['field_id'] );
			$net = $amount;
			if ( $taxable && wc_prices_include_tax() ) {
				$taxes = $this->taxes_in( $amount, $product, $cart );
				$net   = ( $amount < 0 ? -1 : 1 ) * wc_remove_number_precision( wc_add_number_precision( abs( $amount ) ) - array_sum( $taxes ) );
				if ( $amount > 0 ) {
					// WooCommerce spreads the tax of a negative fee over the cart's items itself.
					$this->inclusive_taxes[ $id ] = $taxes;
				}
			}

			$cart->fees_api()->add_fee(
				[
					'id'        => $id,
					'name'      => sprintf(
						/* translators: 1: product name, 2: option label. */
						_x( '%1$s: %2$s', 'one-time fee name', 'wpmelon-product-customization-fields' ),
						$product->get_name(),
						(string) $line['label']
					),
					'amount'    => wc_format_decimal( $net ),
					'taxable'   => $taxable,
					'tax_class' => $tax_class,
					self::PROP  => [
						'product_id' => $product->get_id(),
						'group_id'   => (int) $line['group_id'],
						'field_id'   => (string) $line['field_id'],
					],
				]
			);
		}
	}

	/**
	 * Taxes (in cents, rounded like WooCommerce rounds line taxes) contained in
	 * an amount entered with tax: the same taxes WooCommerce takes out of the
	 * product's own price (see WC_Cart_Totals::get_items_from_cart()): the
	 * store's base rates, or the customer's rates when prices are not adjusted
	 * for other locations.
	 *
	 * @param float       $amount  Amount with tax (its absolute value is used).
	 * @param \WC_Product $product Product or variation.
	 * @param \WC_Cart    $cart    Cart.
	 * @return array<int|string, float>
	 */
	private function taxes_in( float $amount, \WC_Product $product, \WC_Cart $cart ): array {
		$customer = $cart->get_customer();
		$rates    = $customer->get_is_vat_exempt() || apply_filters( 'woocommerce_adjust_non_base_location_prices', true ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
			? \WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) )
			: \WC_Tax::get_rates( $product->get_tax_class(), $customer );

		$taxes = \WC_Tax::calc_tax( wc_add_number_precision( abs( $amount ) ), $rates, true );
		if ( 'yes' !== get_option( 'woocommerce_tax_round_at_subtotal' ) ) {
			$taxes = array_map( static fn( $tax ): float => (float) wc_round_tax_total( $tax, 0 ), $taxes );
		}
		return $taxes;
	}
}
