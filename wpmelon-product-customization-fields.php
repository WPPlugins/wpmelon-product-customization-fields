<?php
/**
 * Plugin Name: WPMelon Product Customization Fields for WooCommerce
 * Plugin URI: https://wpmelon.com/product-options/
 * Description: Add option fields to WooCommerce products (text, select, swatches, uploads and more), with per-option pricing that flows through cart, checkout, orders and emails.
 * Version: 1.3.2
 * Author: WPMelon
 * Author URI: https://wpmelon.com/
 * Text Domain: wpmelon-product-customization-fields
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 10.0
 * WC tested up to: 11.3.2
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package WPMelon\PCF
 */

defined( 'ABSPATH' ) || exit;

// Mutual exclusion: only one of Free/Pro can load. When the constant already
// exists, the counterpart package loaded first in this request.
if ( defined( 'WPM_PCF_LOADED' ) ) {
	( function () {
		$pro_is_running = defined( 'WPM_PCF_PRO' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only detects whether WP's plugin-activation flow included this file; WP core verifies the nonce upstream (wp-admin/plugins.php).
		$request_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		$is_activation_request = is_admin()
			&& isset( $_REQUEST['_wpnonce'] )
			&& in_array( $request_action, array( 'activate', 'activate-selected' ), true );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $is_activation_request ) {
			// WP queued a redirect to its generic "fatal error" page before including
			// this file; drop it so the wp_die() page below is what the browser shows.
			if ( ! headers_sent() ) {
				header_remove( 'Location' );
				header_remove( 'X-Redirect-By' );
			}

			$message = $pro_is_running
				? __( 'The Free version of WPMelon Product Customization Fields can\'t be activated while Pro is active. Deactivate Pro first, then activate the Free version. Your option groups, settings and orders stay, but groups that need Pro features pause until Pro is active again.', 'wpmelon-product-customization-fields' )
				: __( 'WPMelon Product Customization Fields Pro can\'t be activated while the Free version is active. Deactivate the Free version first, then activate Pro. Your option groups, settings and orders stay.', 'wpmelon-product-customization-fields' );

			wp_die(
				esc_html( $message ),
				esc_html__( 'Plugin activation blocked', 'wpmelon-product-customization-fields' ),
				array(
					'link_url'  => esc_url( self_admin_url( 'plugins.php' ) ),
					'link_text' => esc_html__( 'Go to the Plugins screen', 'wpmelon-product-customization-fields' ),
					'response'  => 200,
				)
			);
		}

		// Both flagged active (an activation that never reached wp_die(), such as
		// WP-CLI). Not the activation text: Pro sorts first in active_plugins, so that
		// text would tell a Pro store to deactivate Pro.
		add_action(
			'admin_notices',
			static function () use ( $pro_is_running ) {
				$running = $pro_is_running
					? __( 'Pro', 'wpmelon-product-customization-fields' )
					: __( 'Free', 'wpmelon-product-customization-fields' );

				printf(
					'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
					esc_html(
						sprintf(
							/* translators: %s: Free or Pro, whichever version is running. */
							__( 'Both the Free and Pro versions of WPMelon Product Customization Fields are active, and only %s is running. Deactivate the one you don\'t need. Your option groups, settings and orders stay.', 'wpmelon-product-customization-fields' ),
							$running
						)
					),
					esc_url( self_admin_url( 'plugins.php' ) ),
					esc_html__( 'Go to the Plugins screen', 'wpmelon-product-customization-fields' )
				);
			}
		);
	} )();
	return;
}
define( 'WPM_PCF_LOADED', true );

define( 'WPM_PCF_VERSION', '1.3.2' );
define( 'WPM_PCF_PLUGIN_FILE', __FILE__ );
define( 'WPM_PCF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPM_PCF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// WooCommerce feature compatibility: HPOS and the Cart/Checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPM_PCF_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WPM_PCF_PLUGIN_FILE, true );
		}
	}
);

// Autoloader: WPMelon\PCF\X\Y -> includes/X/Y.php.
spl_autoload_register(
	static function ( string $class_name ) {
		$prefix = 'WPMelon\\PCF\\';
		if ( 0 !== strncmp( $prefix, $class_name, strlen( $prefix ) ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		// Pro classes are autoloaded by pro/bootstrap-pro.php.
		if ( 0 === strncmp( 'Pro\\', $relative, 4 ) ) {
			return;
		}

		$file = WPM_PCF_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( file_exists( $file ) ) {
			require $file;
		}
	}
);

// Public functions for other plugins and custom code.
require_once WPM_PCF_PLUGIN_DIR . 'includes/functions.php';

// phpcs:disable Squiz.Commenting.InlineComment.InvalidEndChar -- build markers and the commented Pro require keep the exact form scripts/build-release.sh matches.

// Pro bootstrap (uncommented by the build script in the Pro package).
// require_once WPM_PCF_PLUGIN_DIR . 'pro/bootstrap-pro.php';
// phpcs:enable Squiz.Commenting.InlineComment.InvalidEndChar

add_action(
	'admin_notices',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'WPMelon Product Customization Fields requires WooCommerce to be installed and active.', 'wpmelon-product-customization-fields' )
			);
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		\WPMelon\PCF\Plugin::instance();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'wpm_pcf_cleanup_uploads' );
	}
);
