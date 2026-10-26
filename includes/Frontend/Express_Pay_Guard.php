<?php
/**
 * Express-pay buttons on product pages.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Frontend;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Hides express-pay buttons (Apple Pay, Google Pay, Link, PayPal…) on the
 * product page of a product that has option groups.
 *
 * Those buttons add the product to the cart with their own request, not the
 * add-to-cart form, so our fields never reach the server: a required field
 * fails validation and optional choices are silently dropped. Express buttons
 * in the cart and checkout are untouched; the options are in the cart there.
 *
 * Filters checked against WooCommerce Stripe Gateway 11.0, WooPayments 11.2
 * and WooCommerce PayPal Payments 4.1.
 */
class Express_Pay_Guard {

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
		add_filter( 'wc_stripe_hide_payment_request_on_product_page', [ $this, 'stripe_hide' ], 20, 2 );
		add_filter( 'wcpay_payment_request_is_product_supported', [ $this, 'supported' ], 20, 2 );
		add_filter( 'wcpay_woopay_button_is_product_supported', [ $this, 'supported' ], 20, 2 );
		add_filter( 'woocommerce_paypal_payments_product_buttons_disabled', [ $this, 'paypal_disabled' ], 20, 2 );
	}

	/**
	 * Whether the product has option groups that render on its page.
	 *
	 * @param mixed $product Product, product id or post.
	 */
	public function has_options( $product ): bool {
		if ( $product instanceof \WP_Post || is_numeric( $product ) ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}
		return [] !== $this->plugin->selections()->groups_for( $product );
	}

	/**
	 * Stripe: `wc_stripe_hide_payment_request_on_product_page( $hide, $post )`.
	 *
	 * @param mixed $hide Whether to hide the buttons.
	 * @param mixed $post Current post, or null outside a product page.
	 */
	public function stripe_hide( $hide, $post = null ): bool {
		return (bool) $hide || ( $post instanceof \WP_Post && 'product' === $post->post_type && $this->has_options( $post ) );
	}

	/**
	 * WooPayments: `wcpay_payment_request_is_product_supported` and
	 * `wcpay_woopay_button_is_product_supported`, both `( $supported, $product )`.
	 *
	 * @param mixed $supported Whether the product supports the buttons.
	 * @param mixed $product   Product.
	 */
	public function supported( $supported, $product = null ): bool {
		return (bool) $supported && ! $this->has_options( $product );
	}

	/**
	 * PayPal Payments: `woocommerce_paypal_payments_product_buttons_disabled( $disabled, $context )`,
	 * where `$context['product']` is the product. Pay Later messages stay.
	 *
	 * @param mixed $disabled Whether the buttons are disabled.
	 * @param mixed $context  Context data.
	 */
	public function paypal_disabled( $disabled, $context = [] ): bool {
		return (bool) $disabled || ( is_array( $context ) && $this->has_options( $context['product'] ?? null ) );
	}
}
