<?php
/**
 * Admin notice for paused option groups.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Names the enabled groups that the storefront skips because they use price
 * types or condition operators this install cannot evaluate (Pro settings
 * after Pro was deactivated). Shown on product screens to shop managers.
 */
class Paused_Groups_Notice {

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
		add_action( 'admin_notices', [ $this, 'render' ] );
	}

	/**
	 * Prints the notice on product and Product Options screens.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		$paused = [];
		foreach ( $this->plugin->groups()->enabled_groups() as $group ) {
			if ( [] !== $this->plugin->selections()->unsupported_reasons( $group ) ) {
				$paused[] = $group->title;
			}
		}
		if ( [] === $paused ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %s: comma-separated option group names */
					__( 'These option groups are paused, so shoppers do not see them: %s. They use pricing or conditions from WPMelon Product Customization Fields Pro.', 'wpmelon-product-customization-fields' ),
					implode( ', ', $paused )
				)
			),
			esc_url( Admin_Page::url() ),
			esc_html__( 'Review option groups', 'wpmelon-product-customization-fields' )
		);
	}
}
