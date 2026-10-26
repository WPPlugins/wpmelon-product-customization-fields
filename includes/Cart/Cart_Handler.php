<?php
/**
 * Option selections in the cart.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Cart;

use WPMelon\PCF\Fields\Text_Field;
use WPMelon\PCF\Frontend\Product_Form_Renderer;
use WPMelon\PCF\Plugin;
use WPMelon\PCF\Services\Plain_Text;
use WPMelon\PCF\Services\Selection;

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
 */
class Cart_Handler {

	/**
	 * Cart item data key: { v: 1, values: { group_id: { field_id: value } } }.
	 */
	public const KEY = 'wpm_pcf';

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
		add_filter( 'woocommerce_get_item_data', [ $this, 'item_data' ], 20, 2 );
		add_action( 'woocommerce_check_cart_items', [ $this, 'check_cart_items' ] );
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

		$selection = $this->evaluate_input( $product, is_array( $cart_item_data ) ? $cart_item_data : [] );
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

		$input     = $this->input( $product, $cart_item_data );
		$selection = $this->plugin->selections()->evaluate( $product, $input );
		unset( $cart_item_data[ self::KEY ] );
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

		$product   = $cart_item['data'];
		$base      = $this->plugin->cart_pricing()->base_price( $product );
		$selection = $this->plugin->selections()->evaluate( $product, $values, $base, true );
		$display   = $this->plugin->price_display();
		$factor    = $this->plugin->cart_pricing()->display_factor( $product );

		foreach ( $selection->lines as $line ) {
			$item_data[] = [
				'key'     => (string) $line['label'],
				'value'   => Plain_Text::to_html(
					(string) $line['display'] . $display->amount_suffix( $product, (float) $line['amount'] * $factor, (float) $line['once'] * $factor ),
					$this->plugin->field_types()->get( (string) $line['type'] ) instanceof Text_Field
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
	 * field was added). Runs for the classic cart/checkout and the Store API.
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
			$selection = $this->plugin->selections()->evaluate( $product, self::stored_values( $item ), null, true );
			if ( ! $selection->is_valid() || $selection->stale ) {
				wc_add_notice(
					sprintf(
						/* translators: %s: product name. */
						__( 'The options for &ldquo;%s&rdquo; have changed. Remove it from your cart and add it again with your choices.', 'wpmelon-product-customization-fields' ),
						$product->get_name()
					),
					'error'
				);
			}
		}
	}

	/**
	 * Evaluates the input that comes with an add-to-cart.
	 *
	 * @param \WC_Product         $product        Product or variation being added.
	 * @param array<mixed, mixed> $cart_item_data Cart item data.
	 */
	private function evaluate_input( \WC_Product $product, array $cart_item_data ): Selection {
		return $this->plugin->selections()->evaluate( $product, $this->input( $product, $cart_item_data ) );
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
