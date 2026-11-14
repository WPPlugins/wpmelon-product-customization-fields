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
 * after Pro was deactivated), and, in a notice of their own, the groups paused
 * because a field no longer checks out (a price formula that uses a deleted
 * field). Shown on product screens to shop managers.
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

		$pro   = [];
		$fixes = [];
		foreach ( $this->plugin->groups()->enabled_groups() as $group ) {
			$reasons = $this->plugin->selections()->unsupported_reasons( $group );
			if ( [] === $reasons ) {
				continue;
			}
			// Paused only for a field that no longer checks out (a formula to fix), or for Pro features.
			$needs_fix = [] === array_filter( $reasons, static fn( string $reason ): bool => ! str_starts_with( $reason, 'invalid_field:' ) );
			if ( $needs_fix ) {
				$fixes[] = $group->title;
			} else {
				$pro[] = $group->title;
			}
		}

		if ( [] !== $pro ) {
			$this->print_notice(
				sprintf(
					/* translators: %s: comma-separated option group names */
					__( 'These option groups are paused, so shoppers do not see them: %s. They use fields, pricing, conditions or customer roles from WPMelon Product Customization Fields Pro.', 'wpmelon-product-customization-fields' ),
					implode( ', ', $pro )
				)
			);
		}
		if ( [] !== $fixes ) {
			$this->print_notice(
				sprintf(
					/* translators: %s: comma-separated option group names */
					__( 'These option groups are paused, so shoppers do not see them: %s. A field in each needs fixing (for example a price formula that uses a field that was deleted).', 'wpmelon-product-customization-fields' ),
					implode( ', ', $fixes )
				)
			);
		}
	}

	/**
	 * Prints one warning notice with a link to the Product Options screen.
	 *
	 * @param string $message Plain-text message.
	 */
	private function print_notice( string $message ): void {
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html( $message ),
			esc_url( Admin_Page::url() ),
			esc_html__( 'Review option groups', 'wpmelon-product-customization-fields' )
		);
	}
}
