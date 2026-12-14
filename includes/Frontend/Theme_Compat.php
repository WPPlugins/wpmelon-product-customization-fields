<?php
/**
 * Theme features that conflict with the option form.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Frontend;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Turns off theme features that break on a product with option groups.
 *
 * Flatsome's sticky add-to-cart bar (theme option, off by default) prints a
 * second add-to-cart form for a simple product in the footer
 * (`flatsome_sticky_add_to_cart_template()`, checked on Flatsome 3.20). Our
 * fields render in it again, covering the page while it scrolls, and its
 * button posts that copy's values instead of the ones the shopper picked.
 * The bar stays on products without options. Checked on Flatsome 3.20.10.
 */
class Theme_Compat {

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
		add_filter( 'flatsome_sticky_add_to_cart_enabled', [ $this, 'flatsome_sticky_bar' ], 20, 2 );
	}

	/**
	 * Flatsome: `flatsome_sticky_add_to_cart_enabled( $enabled, $product )`.
	 *
	 * @param mixed $enabled Whether the bar shows.
	 * @param mixed $product Product of the page.
	 */
	public function flatsome_sticky_bar( $enabled, $product = null ): bool {
		if ( ! $enabled ) {
			return false;
		}
		return ! ( $product instanceof \WC_Product && [] !== $this->plugin->selections()->groups_for( $product ) );
	}
}
