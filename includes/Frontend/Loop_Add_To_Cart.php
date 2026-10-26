<?php
/**
 * Shop loop and block "Add to cart" buttons.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Frontend;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Loop and block buttons bypass the product form, so a product whose options
 * need a choice links to its page with "Select options" instead.
 *
 * That applies only when the product has at least one required field that is
 * visible with the default values. Products whose fields are all optional (or
 * whose required fields start hidden) keep the normal button: values that are
 * not submitted are empty, and add-to-cart validation still runs on the server.
 *
 * The same product methods feed the classic loop, the Product Button block
 * and the Store API product schema (`add_to_cart`, `has_options`).
 */
class Loop_Add_To_Cart {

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
		add_filter( 'woocommerce_product_add_to_cart_url', [ $this, 'url' ], 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', [ $this, 'text' ], 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_description', [ $this, 'description' ], 20, 2 );
		add_filter( 'woocommerce_product_supports', [ $this, 'supports' ], 20, 3 );
		add_filter( 'woocommerce_product_has_options', [ $this, 'has_options' ], 20, 2 );
	}

	/**
	 * Whether the product's loop button must link to its page.
	 *
	 * @param mixed $product Product.
	 */
	public function needs_choices( $product ): bool {
		if ( ! $product instanceof \WC_Product || ! $product->is_type( 'simple' ) ) {
			// Variable products already link to their page.
			return false;
		}
		return $this->plugin->selections()->requires_choices( $product );
	}

	/**
	 * Button URL.
	 *
	 * @param string $url     URL.
	 * @param mixed  $product Product.
	 */
	public function url( $url, $product ): string {
		return $this->needs_choices( $product ) ? (string) $product->get_permalink() : (string) $url;
	}

	/**
	 * Button text.
	 *
	 * @param string $text    Text.
	 * @param mixed  $product Product.
	 */
	public function text( $text, $product ): string {
		if ( ! $this->needs_choices( $product ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return (string) $text;
		}
		return __( 'Select options', 'wpmelon-product-customization-fields' );
	}

	/**
	 * Button accessible description.
	 *
	 * @param string $description Description.
	 * @param mixed  $product     Product.
	 */
	public function description( $description, $product ): string {
		if ( ! $this->needs_choices( $product ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return (string) $description;
		}
		/* translators: %s: product name. */
		return sprintf( __( 'Select options for &ldquo;%s&rdquo;', 'wpmelon-product-customization-fields' ), $product->get_name() );
	}

	/**
	 * No AJAX add-to-cart from loops and blocks.
	 *
	 * @param bool   $supports Whether the feature is supported.
	 * @param string $feature  Feature.
	 * @param mixed  $product  Product.
	 */
	public function supports( $supports, $feature, $product ): bool {
		if ( 'ajax_add_to_cart' === $feature && $this->needs_choices( $product ) ) {
			return false;
		}
		return (bool) $supports;
	}

	/**
	 * `has_options` makes the All Products block link to the page instead of adding.
	 *
	 * @param bool  $has_options Whether the product has options.
	 * @param mixed $product     Product.
	 */
	public function has_options( $has_options, $product ): bool {
		return (bool) $has_options || $this->needs_choices( $product );
	}
}
