<?php
/**
 * Option input from the Store API.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Cart;

defined( 'ABSPATH' ) || exit;

/**
 * Reads option selections sent to `POST /wc/store/v1/cart/add-item` (and the
 * batch route) by headless or block clients:
 *
 *     { "id": 15, "quantity": 1,
 *       "extensions": { "wpm-pcf": { "values": { "<group_id>": { "<field_id>": "<value>" } } } } }
 *
 * The values go into the cart item data, where Cart_Handler validates and
 * stores them exactly like a form POST. Validation errors become Store API
 * errors through WooCommerce's notice conversion.
 */
class Store_Api_Handler {

	/**
	 * Store API extension key in the request (`extensions['wpm-pcf']`).
	 */
	public const EXTENSION_KEY = 'wpm-pcf';

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_filter( 'woocommerce_store_api_add_to_cart_data', [ $this, 'add_to_cart_data' ], 10, 2 );
	}

	/**
	 * Copies the request's selections into the cart item data.
	 *
	 * @param mixed $data    Add-to-cart data: id, quantity, variation, cart_item_data.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function add_to_cart_data( $data, $request ) {
		if ( ! is_array( $data ) || ! $request instanceof \WP_REST_Request ) {
			return $data;
		}
		$extensions = $request->get_param( 'extensions' );
		$values     = is_array( $extensions ) ? ( $extensions[ self::EXTENSION_KEY ]['values'] ?? null ) : null;
		if ( ! is_array( $values ) ) {
			return $data;
		}

		$cart_item_data                      = is_array( $data['cart_item_data'] ?? null ) ? $data['cart_item_data'] : [];
		$cart_item_data[ Cart_Handler::KEY ] = [
			'v'      => 1,
			'values' => $values,
		];
		$data['cart_item_data']              = $cart_item_data;
		return $data;
	}
}
