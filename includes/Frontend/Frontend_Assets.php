<?php
/**
 * Storefront assets.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Frontend;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the storefront runtime (one small IIFE, no dependencies) and its
 * stylesheet only where option fields render.
 *
 * Single product pages with groups get them in the head. Any other page that
 * renders an add-to-cart form with options (a shortcode, a block) gets them
 * when the form renders: the script then prints in the footer and the
 * stylesheet with the late styles.
 */
class Frontend_Assets {

	public const HANDLE = 'wpm-pcf-frontend';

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
		add_action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue' ] );
	}

	/**
	 * Enqueues early on single product pages that have groups.
	 */
	public function maybe_enqueue(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( $product instanceof \WC_Product && [] !== $this->plugin->selections()->groups_for( $product ) ) {
			self::enqueue( $product );
		}
	}

	/**
	 * Enqueues the runtime and stylesheet (idempotent).
	 *
	 * @param \WC_Product|null $product Product whose options render, when known.
	 */
	public static function enqueue( ?\WC_Product $product = null ): void {
		$dir = 'assets/dist/frontend/';
		if ( file_exists( WPM_PCF_PLUGIN_DIR . $dir . 'wpm-pcf-frontend.css' ) ) {
			wp_enqueue_style( self::HANDLE, WPM_PCF_PLUGIN_URL . $dir . 'wpm-pcf-frontend.css', [], WPM_PCF_VERSION );
		}
		if ( file_exists( WPM_PCF_PLUGIN_DIR . $dir . 'wpm-pcf-frontend.js' ) ) {
			wp_enqueue_script(
				self::HANDLE,
				WPM_PCF_PLUGIN_URL . $dir . 'wpm-pcf-frontend.js',
				[],
				WPM_PCF_VERSION,
				[
					'in_footer' => true,
					'strategy'  => 'defer',
				]
			);

			/**
			 * Fires after the storefront runtime is enqueued, once per call: twice on
			 * a single product page (head, then the form), once per form elsewhere.
			 * Pro enqueues its storefront bundle here, depending on $handle.
			 *
			 * @param string           $handle  Free storefront script handle.
			 * @param \WC_Product|null $product Product whose options render, when known.
			 */
			do_action( 'wpm_pcf_after_enqueue_frontend', self::HANDLE, $product );
		}
	}
}
