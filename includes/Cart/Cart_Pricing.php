<?php
/**
 * Option prices in the cart.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Cart;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the options' unit amount to each cart line's product price.
 *
 * The cart stores only raw selections; the amount is recomputed from the
 * current groups on every request. The price is set on
 * `woocommerce_before_calculate_totals` (priority 20), on session load and
 * when an item is added, so mini-cart rows are right before totals run.
 * Taxes, quantity and coupons then work through WooCommerce's line maths.
 *
 * Idempotent: a WeakMap remembers, per product object, the base price we read
 * and the price we set. When the product still carries our price, the
 * remembered base is reused; when something else changed the price since,
 * the new price becomes the base.
 *
 * Prices are read and written in `edit` context (the stored price, without
 * `woocommerce_product_get_price` filters). Priority contract (CLAUDE.md):
 * - a plugin that calls set_price() before priority 20 sets our base, so
 *   percentages use its price;
 * - a plugin that calls set_price() after priority 20 overrides the line;
 * - a filter on get_price() applies once, on top of base + options (a
 *   currency rate converts the options too). A filter that replaces the price
 *   outright drops the option charge; such plugins must use set_price().
 *
 * Option rows in the cart and on orders show converted amounts
 * (display_factor()); the product-page preview shows them before conversion.
 */
class Cart_Pricing {

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Per product object: base price read and price applied.
	 *
	 * @var \WeakMap<\WC_Product, array{base: float, applied: float}>
	 */
	private \WeakMap $state;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
		$this->state  = new \WeakMap();
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_before_calculate_totals', [ $this, 'apply_to_cart' ], 20 );
		add_filter( 'woocommerce_get_cart_item_from_session', [ $this, 'apply_to_item' ], 20 );
		add_filter( 'woocommerce_add_cart_item', [ $this, 'apply_to_item' ], 20 );
	}

	/**
	 * Applies option prices to every line.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public function apply_to_cart( $cart ): void {
		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			$this->apply_to_item( $item );
		}
	}

	/**
	 * Applies option prices to one line (filter-compatible: returns the line).
	 *
	 * @param mixed $item Cart item.
	 * @return mixed
	 */
	public function apply_to_item( $item ) {
		if ( ! is_array( $item ) || ! ( $item['data'] ?? null ) instanceof \WC_Product ) {
			return $item;
		}
		$values = Cart_Handler::stored_values( $item );
		if ( [] === $values ) {
			return $item;
		}

		$product    = $item['data'];
		$base       = $this->base_price( $product );
		$selections = $this->plugin->selections();
		$selection  = $selections->evaluate( $product, $values, $base, true, Cart_Handler::quantity( $item ), $selections->item_context( $item ) );

		if ( 0.0 !== $selection->total ) {
			// A discount option never makes the line negative.
			$product->set_price( wc_format_decimal( max( 0.0, $base + $selection->total ) ) );
		}

		$this->state[ $product ] = [
			'base'    => $base,
			'applied' => (float) $product->get_price( 'edit' ),
		];

		return $item;
	}

	/**
	 * How much a `get_price()` filter (currency switcher, role prices) changes
	 * this line: the price the customer sees over the price we stored. Option
	 * rows are multiplied by it, so they show their share of the converted
	 * line. Exact for filters that multiply; an approximation for filters that
	 * add. 1.0 without a filter, or when the stored price is zero or empty.
	 *
	 * @param \WC_Product $product Product or variation in a cart line.
	 */
	public function display_factor( \WC_Product $product ): float {
		$stored = (float) $product->get_price( 'edit' );
		$shown  = $product->get_price();
		if ( $stored <= 0.0 || '' === $shown || null === $shown ) {
			return 1.0;
		}
		return round( (float) $shown / $stored, 6 );
	}

	/**
	 * The product's price before options: the remembered base while the
	 * product still carries the price we set, otherwise its current stored
	 * price (`edit` context, so get_price() filters are not applied twice).
	 *
	 * @param \WC_Product $product Product or variation in a cart line.
	 */
	public function base_price( \WC_Product $product ): float {
		$current = (float) $product->get_price( 'edit' );
		$state   = $this->state[ $product ] ?? null;
		if ( null !== $state && abs( $current - $state['applied'] ) < 1e-9 ) {
			return $state['base'];
		}
		return $current;
	}
}
