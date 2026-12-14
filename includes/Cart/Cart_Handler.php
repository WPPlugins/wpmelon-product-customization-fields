<?php
/**
 * Option selections in the cart.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Cart;

use WPMelon\PCF\Fields\Computed_Field;
use WPMelon\PCF\Fields\Text_Field;
use WPMelon\PCF\Frontend\Product_Form_Renderer;
use WPMelon\PCF\Plugin;
use WPMelon\PCF\Services\Plain_Text;
use WPMelon\PCF\Services\Selection_Resolver;

defined( 'ABSPATH' ) || exit;

/**
 * Validates option input on add-to-cart, stores the clean selection on the
 * cart item, shows it in the cart and checkout, and blocks checkout when a
 * stored selection no longer matches the groups.
 *
 * Input comes from, in order:
 * 1. `cart_item_data['wpm_pcf']['values']`: the Store API (see
 *    Store_Api_Handler) and "Order again" put it there;
 * 2. the product form POST (`wpm_pcf[...]`), when its `wpm_pcf_product` marker
 *    names the product being added;
 * 3. nothing: loop buttons and add-to-cart links submit no options.
 *
 * Every path goes through Selection_Resolver::evaluate(), which drops hidden
 * fields and re-validates everything. The cart item stores only raw values
 * (part of the cart item hash, so different choices are different lines).
 *
 * Conditions on the product's attributes (Pro) need the variation attributes
 * the shopper picked. Validation gets them; `woocommerce_add_cart_item_data`
 * doesn't, and the Store API runs it before validation. When the picks matter
 * there (a variation with an "Any" attribute), the input is stored as it came
 * and finalize_cart_item() cleans it once the new line has its `variation`.
 * Later reads use the line's `variation` (Selection_Resolver::item_context()).
 */
class Cart_Handler {

	/**
	 * Cart item data key: { v: 1, values: { group_id: { field_id: value } } }.
	 */
	public const KEY = 'wpm_pcf';

	/**
	 * Reason given to `wpm_pcf_cart_notice`: the line's options no longer
	 * match its groups.
	 */
	public const NOTICE_CHANGED = 'changed';

	/**
	 * Reason given to `wpm_pcf_cart_notice`: the line's options belong to a
	 * group this customer doesn't see (they logged in or out since adding it).
	 */
	public const NOTICE_ACCOUNT_CHANGED = 'account_changed';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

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
		add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validate' ], 20, 6 );
		add_filter( 'woocommerce_add_cart_item_data', [ $this, 'add_cart_item_data' ], 20, 3 );
		// Before Cart_Pricing (20), which prices the new line from these values.
		add_filter( 'woocommerce_add_cart_item', [ $this, 'finalize_cart_item' ], 10 );
		add_filter( 'woocommerce_get_item_data', [ $this, 'item_data' ], 20, 2 );
		add_action( 'woocommerce_check_cart_items', [ $this, 'check_cart_items' ] );
		// Before the classic checkout may create the account and log the shopper in.
		add_action( 'woocommerce_before_checkout_process', fn() => $this->plugin->assignment()->pin_customer() );
	}

	/**
	 * Stored raw values of a cart item.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return array<mixed, mixed>
	 */
	public static function stored_values( array $item ): array {
		$values = $item[ self::KEY ]['values'] ?? null;
		return is_array( $values ) ? $values : [];
	}

	/**
	 * Add-to-cart validation (classic form, AJAX, Store API, order again).
	 *
	 * @param bool                $passed         Validation so far.
	 * @param int                 $product_id     Product id.
	 * @param int|float           $quantity       Quantity.
	 * @param int                 $variation_id   Variation id.
	 * @param array<mixed>        $variations     Variation attributes.
	 * @param array<mixed, mixed> $cart_item_data Cart item data (Store API, order again).
	 */
	public function validate( $passed, $product_id, $quantity = 1, $variation_id = 0, $variations = [], $cart_item_data = [] ): bool {
		if ( ! $passed ) {
			return false;
		}
		$product = $this->product( (int) $product_id, (int) $variation_id );
		if ( null === $product ) {
			return (bool) $passed;
		}

		// Priced too, so a price that can't be computed refuses the add-to-cart.
		$selections = $this->plugin->selections();
		$selection  = $selections->evaluate(
			$product,
			$this->input( $product, is_array( $cart_item_data ) ? $cart_item_data : [] ),
			(float) $product->get_price( 'edit' ),
			false,
			self::quantity( [ 'quantity' => $quantity ] ),
			$selections->context( $product, is_array( $variations ) ? $variations : [] ) ?? []
		);
		foreach ( $selection->errors as $error ) {
			/* translators: 1: option field label, 2: error message. */
			wc_add_notice( sprintf( __( '%1$s: %2$s', 'wpmelon-product-customization-fields' ), $error['label'], $error['message'] ), 'error' );
		}
		return $selection->is_valid();
	}

	/**
	 * Stores the clean selection on the new cart item.
	 *
	 * The Store API runs this filter before add-to-cart validation. Invalid
	 * input is therefore kept as it came, so validate() reports its real error
	 * instead of seeing a cleaned (and silently shortened) selection. The
	 * classic flow validates first and never gets here with invalid input; if
	 * another plugin forces it through, check_cart_items() blocks checkout.
	 * Input whose visibility depends on variation attributes this filter isn't
	 * given is kept as it came too; finalize_cart_item() cleans it.
	 *
	 * @param mixed $cart_item_data Cart item data.
	 * @param int   $product_id     Product id.
	 * @param int   $variation_id   Variation id.
	 * @return mixed
	 */
	public function add_cart_item_data( $cart_item_data, $product_id, $variation_id = 0 ) {
		if ( ! is_array( $cart_item_data ) ) {
			return $cart_item_data;
		}
		$product = $this->product( (int) $product_id, (int) $variation_id );
		if ( null === $product ) {
			return $cart_item_data;
		}

		$input   = $this->input( $product, $cart_item_data );
		$context = $this->plugin->selections()->context( $product, null );
		unset( $cart_item_data[ self::KEY ] );
		if ( null === $context ) {
			if ( [] !== $input ) {
				$cart_item_data[ self::KEY ] = [
					'v'      => 1,
					'values' => $input,
				];
			}
			return $cart_item_data;
		}

		$selection = $this->plugin->selections()->evaluate( $product, $input, null, false, 1.0, $context );
		if ( ! $selection->is_valid() ) {
			$cart_item_data[ self::KEY ] = [
				'v'      => 1,
				'values' => $input,
			];
		} elseif ( [] !== $selection->values ) {
			$cart_item_data[ self::KEY ] = [
				'v'      => 1,
				'values' => $selection->values,
			];
		}
		return $cart_item_data;
	}

	/**
	 * Cleans the stored input of a new cart line with the variation attributes
	 * it was added with. Runs after validation on the classic and Store API
	 * paths (not for "Order again", whose values are already clean). Input that
	 * is still invalid is left for check_cart_items() to block.
	 *
	 * @param mixed $item New cart item.
	 * @return mixed
	 */
	public function finalize_cart_item( $item ) {
		if ( ! is_array( $item ) || ! isset( $item[ self::KEY ] ) || ! ( $item['data'] ?? null ) instanceof \WC_Product ) {
			return $item;
		}
		$selections = $this->plugin->selections();
		$selection  = $selections->evaluate( $item['data'], self::stored_values( $item ), null, false, self::quantity( $item ), $selections->item_context( $item ) );
		if ( ! $selection->is_valid() ) {
			return $item;
		}
		if ( [] === $selection->values ) {
			unset( $item[ self::KEY ] );
		} else {
			$item[ self::KEY ] = [
				'v'      => 1,
				'values' => $selection->values,
			];
		}
		return $item;
	}

	/**
	 * One cart/checkout row per filled field. The value is plain text escaped
	 * for HTML: the classic templates and the Store API pass it through
	 * wp_kses_post(), and the block cart decodes the entities back to text.
	 * A one-time amount is marked as such; Cart_Fees charges it.
	 *
	 * @param mixed $item_data Item data rows.
	 * @param mixed $cart_item Cart item.
	 * @return mixed
	 */
	public function item_data( $item_data, $cart_item ) {
		if ( ! is_array( $item_data ) || ! is_array( $cart_item ) || ! ( $cart_item['data'] ?? null ) instanceof \WC_Product ) {
			return $item_data;
		}
		$values = self::stored_values( $cart_item );
		if ( [] === $values ) {
			return $item_data;
		}

		$product    = $cart_item['data'];
		$base       = $this->plugin->cart_pricing()->base_price( $product );
		$selections = $this->plugin->selections();
		$selection  = $selections->evaluate( $product, $values, $base, true, self::quantity( $cart_item ), $selections->item_context( $cart_item ) );
		$display    = $this->plugin->price_display();
		$factor     = $this->plugin->cart_pricing()->display_factor( $product );

		foreach ( $selection->lines as $line ) {
			$type        = $this->plugin->field_types()->get( (string) $line['type'] );
			$amount      = (float) $line['amount'] * $factor;
			$once        = (float) $line['once'] * $factor;
			$item_data[] = [
				'key'     => (string) $line['label'],
				'value'   => Plain_Text::to_html(
					// A computed line (price formula) has no value of its own: its amount is the value.
					$type instanceof Computed_Field
						? $display->amount_text( $product, $amount, $once )
						: (string) $line['display'] . $display->amount_suffix( $product, $amount, $once, $display->notes( $line ) ),
					$type instanceof Text_Field
				),
				// Stable id for Store API clients (the label is merchant text).
				'raw_key' => sprintf( 'wpm_pcf_%d_%s', $line['group_id'], $line['field_id'] ),
			];
		}
		return $item_data;
	}

	/**
	 * Blocks checkout while a line's stored selection no longer matches its
	 * groups (a group, field or option changed or was removed, or a required
	 * field was added), or a rule checked at checkout refuses a value (Pro: a
	 * date no longer in the booking window). When the line's options belong to
	 * a group this customer doesn't see (Pro's role rule: they logged in or out
	 * since adding it), the message says so. Both messages go through
	 * `wpm_pcf_cart_notice` (Pro: "Change its options in your cart, or remove
	 * it." when the line can be changed). Runs for the classic cart and
	 * checkout and the Store API (cart and checkout).
	 */
	public function check_cart_items(): void {
		if ( ! WC()->cart instanceof \WC_Cart ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			// Priced too, so a price that can no longer be computed blocks checkout.
			$selections = $this->plugin->selections();
			$values     = self::stored_values( $item );
			$context    = $selections->item_context( $item );
			$selection  = $selections->evaluate(
				$product,
				$values,
				$this->plugin->cart_pricing()->base_price( $product ),
				true,
				self::quantity( $item ),
				$context
			);
			if ( $selection->account_changed ) {
				$this->line_notice(
					sprintf(
						/* translators: %s: product name. */
						__( 'Your account changed which options apply to &ldquo;%s&rdquo;. Remove it from your cart and add it again.', 'wpmelon-product-customization-fields' ),
						$product->get_name()
					),
					self::NOTICE_ACCOUNT_CHANGED,
					$product,
					$item
				);
				continue;
			}
			if ( ! $selection->is_valid() || $selection->stale ) {
				$this->line_notice(
					sprintf(
						/* translators: %s: product name. */
						__( 'The options for &ldquo;%s&rdquo; have changed. Remove it from your cart and add it again with your choices.', 'wpmelon-product-customization-fields' ),
						$product->get_name()
					),
					self::NOTICE_CHANGED,
					$product,
					$item
				);
				continue;
			}

			// The same values at the checkout moment: only `wpm_pcf_validate_value` can refuse them now.
			$checkout = $selections->evaluate( $product, $values, null, true, self::quantity( $item ), $context, Selection_Resolver::MOMENT_CHECKOUT );
			foreach ( $checkout->errors as $error ) {
				/* translators: 1: product name, 2: error message. */
				wc_add_notice( sprintf( __( '%1$s: %2$s', 'wpmelon-product-customization-fields' ), $product->get_name(), $error['message'] ), 'error' );
			}
		}
	}

	/**
	 * Adds the error notice that blocks checkout for one cart line. A plugin
	 * may word it through `wpm_pcf_cart_notice`; anything but a non-empty
	 * string keeps ours.
	 *
	 * @param string               $message Our message (HTML entities allowed).
	 * @param string               $reason  self::NOTICE_CHANGED or self::NOTICE_ACCOUNT_CHANGED.
	 * @param \WC_Product          $product The line's product or variation.
	 * @param array<string, mixed> $item    Cart item (with its `key`).
	 */
	private function line_notice( string $message, string $reason, \WC_Product $product, array $item ): void {
		/**
		 * Filters the notice that blocks checkout while a cart line's options
		 * no longer apply. Plain text: the Store API strips tags.
		 *
		 * @param string               $message Message.
		 * @param string               $reason  'changed' or 'account_changed'.
		 * @param \WC_Product          $product The line's product or variation.
		 * @param array<string, mixed> $item    Cart item.
		 */
		$filtered = apply_filters( 'wpm_pcf_cart_notice', $message, $reason, $product, $item );
		wc_add_notice( is_string( $filtered ) && '' !== trim( $filtered ) ? $filtered : $message, 'error' );
	}

	/**
	 * Quantity of a cart line (1 when missing), for price types that use it.
	 *
	 * @param array<string, mixed> $item Cart item.
	 */
	public static function quantity( array $item ): float {
		$quantity = (float) ( $item['quantity'] ?? 1 );
		return $quantity > 0 ? $quantity : 1.0;
	}

	/**
	 * Raw input for the product being added (see the class comment).
	 *
	 * @param \WC_Product         $product        Product or variation.
	 * @param array<mixed, mixed> $cart_item_data Cart item data.
	 * @return array<mixed, mixed>
	 */
	private function input( \WC_Product $product, array $cart_item_data ): array {
		if ( isset( $cart_item_data[ self::KEY ] ) && is_array( $cart_item_data[ self::KEY ] ) ) {
			return self::stored_values( $cart_item_data );
		}

		$parent_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return Product_Form_Renderer::posted_values( $parent_id ) ?? [];
	}

	/**
	 * The product or variation being added.
	 *
	 * @param int $product_id   Product id.
	 * @param int $variation_id Variation id.
	 */
	private function product( int $product_id, int $variation_id ): ?\WC_Product {
		$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
		return $product instanceof \WC_Product ? $product : null;
	}
}
