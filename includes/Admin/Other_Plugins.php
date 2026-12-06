<?php
/**
 * The "Check our other plugins" cards (issue #30).
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * WPMelon's other plugins, for the Settings tab.
 *
 * The same class and the same catalog go in every WPMelon plugin (Advanced
 * Bulk Edit has its copy, from its issue #346). Each copy changes CURRENT_SLUG
 * and the text domain, and ships the icons of the other plugins. A new plugin
 * is one new entry in catalog(). There is no HTML here: the cards reach the
 * admin app as `window.wpmPcf.otherPlugins`.
 *
 * WordPress.org rules: nothing here calls a remote server. The list and the
 * icons ship with the plugin, and the install state comes from the local
 * plugin headers.
 */
class Other_Plugins {

	/** This plugin: never listed, and the source of its outbound links. */
	public const CURRENT_SLUG = 'wpmelon-product-customization-fields';

	public const STATUS_ACTIVE    = 'active';
	public const STATUS_INSTALLED = 'installed';
	public const STATUS_AVAILABLE = 'available';

	/**
	 * Every WPMelon plugin, this one included. `slug` is the WordPress.org slug and
	 * the plugin's text domain.
	 *
	 * @return array<int, array{slug: string, name: string, pitch: string, icon: string, pro_url: string}>
	 */
	public static function catalog(): array {
		return [
			[
				'slug'    => 'wpmelon-advanced-bulk-edit-for-woocommerce',
				'name'    => 'WPMelon Advanced Bulk Edit for WooCommerce',
				'pitch'   => __( 'Bulk edit WooCommerce products in a fast Excel-like grid. Edit prices, stock, SKUs, images, categories, tags, and variations inline.', 'wpmelon-product-customization-fields' ),
				'icon'    => 'wpmelon-advanced-bulk-edit-for-woocommerce.png',
				'pro_url' => 'https://wpmelon.com/bulk-edit/',
			],
			[
				'slug'    => 'wpmelon-product-customization-fields',
				'name'    => 'WPMelon Product Customization Fields for WooCommerce',
				'pitch'   => __( 'Add option fields to WooCommerce products: text, select, swatches, dates, file uploads and more, each with its own price.', 'wpmelon-product-customization-fields' ),
				'icon'    => 'wpmelon-product-customization-fields.png',
				'pro_url' => 'https://wpmelon.com/product-options/#pro',
			],
		];
	}

	/**
	 * The other plugins, with what a card needs to show them.
	 *
	 * @return array<int, array{slug: string, name: string, pitch: string, status: string, iconUrl: string, detailsUrl: ?string, listingUrl: string, proUrl: string}>
	 */
	public static function cards(): array {
		// Admin-only file: loaded on admin pages, but not in REST or the tests.
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$can_install  = current_user_can( 'install_plugins' );
		$is_multisite = is_multisite();

		$cards = [];
		foreach ( self::catalog() as $plugin ) {
			if ( self::CURRENT_SLUG === $plugin['slug'] ) {
				continue;
			}

			$cards[] = [
				'slug'       => $plugin['slug'],
				'name'       => $plugin['name'],
				'pitch'      => $plugin['pitch'],
				'status'     => self::status( $plugin['slug'] ),
				'iconUrl'    => WPM_PCF_PLUGIN_URL . 'assets/images/other-plugins/' . $plugin['icon'],
				'detailsUrl' => self::details_url( $plugin['slug'], $can_install, $is_multisite ),
				'listingUrl' => 'https://wordpress.org/plugins/' . $plugin['slug'] . '/',
				'proUrl'     => self::pro_link( $plugin['pro_url'], $plugin['slug'] ),
			];
		}

		return $cards;
	}

	/**
	 * The core plugin-details screen for the install modal, or null when this user
	 * can't use it. Multisite gets null too: `plugin-install.php` only works in the
	 * network admin, which is cross-origin from a sub-site on a subdomain network,
	 * and core's modal script can't reach into a cross-origin frame.
	 *
	 * @param string $slug         WordPress.org slug.
	 * @param bool   $can_install  Whether the user may install plugins.
	 * @param bool   $is_multisite Whether this is a multisite network.
	 */
	public static function details_url( string $slug, bool $can_install, bool $is_multisite ): ?string {
		if ( ! $can_install || $is_multisite ) {
			return null;
		}

		return admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=600&height=550' );
	}

	/**
	 * Matched on the Text Domain header, not the folder: a Pro package has its own
	 * folder, and a development copy can sit in any folder.
	 *
	 * @param string $slug WordPress.org slug (= text domain).
	 */
	private static function status( string $slug ): string {
		$status = self::STATUS_AVAILABLE;

		foreach ( get_plugins() as $file => $headers ) {
			if ( ( $headers['TextDomain'] ?? '' ) !== $slug ) {
				continue;
			}
			if ( is_plugin_active( $file ) ) {
				return self::STATUS_ACTIVE;
			}
			$status = self::STATUS_INSTALLED;
		}

		return $status;
	}

	/**
	 * The Pro page, tagged as a cross-promotion from this plugin.
	 *
	 * @param string $url         Pro page.
	 * @param string $target_slug The plugin the link is about.
	 */
	private static function pro_link( string $url, string $target_slug ): string {
		return add_query_arg(
			[
				'utm_source'   => self::CURRENT_SLUG,
				'utm_medium'   => 'plugin-settings',
				'utm_campaign' => 'cross-promo',
				'utm_content'  => $target_slug,
			],
			$url
		);
	}
}
