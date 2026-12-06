<?php
/**
 * Admin page: Products → Product Options.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

use WPMelon\PCF\Fields\Computed_Field;
use WPMelon\PCF\Fields\Content_Element;
use WPMelon\PCF\Fields\Number_Field;
use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the admin page and loads the React editor on it.
 *
 * Production loads the Vite build from assets/dist/admin (manifest-driven);
 * with WPM_PCF_DEV defined it loads the Vite dev server instead (stripped from
 * release zips).
 */
class Admin_Page {

	public const SLUG          = 'wpm-pcf';
	public const SCRIPT_HANDLE = 'wpm-pcf-admin';
	private const ENTRY        = 'assets/src/admin/main.tsx';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Hook suffix of the page, set on registration.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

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
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( WPM_PCF_PLUGIN_FILE ), [ $this, 'action_links' ] );
	}

	/**
	 * Products → Product Options.
	 */
	public function add_menu(): void {
		$suffix            = add_submenu_page(
			'edit.php?post_type=product',
			__( 'Product Options', 'wpmelon-product-customization-fields' ),
			__( 'Product Options', 'wpmelon-product-customization-fields' ),
			'manage_woocommerce',
			self::SLUG,
			[ $this, 'render' ]
		);
		$this->hook_suffix = is_string( $suffix ) ? $suffix : '';
	}

	/**
	 * URL of the admin page.
	 *
	 * @param array<string, string|int> $args Extra query args (group, view).
	 */
	public static function url( array $args = [] ): string {
		return add_query_arg(
			array_merge(
				[
					'post_type' => 'product',
					'page'      => self::SLUG,
				],
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Option groups', 'wpmelon-product-customization-fields' ) )
		);
		return $links;
	}

	/**
	 * Page markup: React mounts into the root div.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage product options.', 'wpmelon-product-customization-fields' ) );
		}
		echo '<div id="wpm-pcf-root"><noscript>' . esc_html__( 'Product Options needs JavaScript.', 'wpmelon-product-customization-fields' ) . '</noscript></div>';
	}

	/**
	 * Enqueues the editor on our page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$config = $this->config();
		$this->enqueue_font();
		// Core's plugin-details modal for the "Check our other plugins" card. Core's
		// own script (it brings core's jQuery); our code uses neither.
		add_thickbox();


		$this->enqueue_prod( $config );
	}

	/**
	 * `window.wpmPcf`.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		$field_types = [];
		foreach ( $this->plugin->field_types()->all() as $type ) {
			$field_types[] = [
				'type'       => $type->type(),
				'label'      => $type->label(),
				'isChoice'   => $type->is_choice(),
				'isContent'  => $type instanceof Content_Element,
				'isNumber'   => $type instanceof Number_Field,
				'isComputed' => $type instanceof Computed_Field,
			];
		}

		$config = [
			'restNamespace'  => 'wpm-pcf/v1',
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'version'        => WPM_PCF_VERSION,
			'isPro'          => defined( 'WPM_PCF_PRO' ) && WPM_PCF_PRO,
			'adminUrl'       => admin_url(),
			'pageUrl'        => self::url(),
			'fieldTypes'     => $field_types,
			'priceTypes'     => $this->plugin->prices()->type_names(),
			'currency'       => [
				'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'          => wc_get_price_decimals(),
				'decimalSeparator'  => wc_get_price_decimal_separator(),
				'thousandSeparator' => wc_get_price_thousand_separator(),
			],
			'upgradeOffer'   => Upgrade_Offer::js_config( time() ),
			'productEditUrl' => admin_url( 'post.php?action=edit&post=' ),
			'guides'         => Guides::js_config(),
			'otherPlugins'   => Other_Plugins::cards(),
		];

		/**
		 * Filters the admin app config printed as window.wpmPcf.
		 *
		 * @param array<string, mixed> $config Config.
		 */
		return (array) apply_filters( 'wpm_pcf_js_config', $config );
	}

	/**
	 * Prints the config before the entry script (types preserved, unlike wp_localize_script).
	 *
	 * @param array<string, mixed> $config Config.
	 */
	private function add_config( array $config ): void {
		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.wpmPcf = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Plus Jakarta Sans, bundled in assets/fonts/ (no remote fonts). Declared
	 * here rather than in the Vite CSS so the font file ships once, next to its
	 * licence, and the shipped sources rebuild the same assets/dist.
	 */
	private function enqueue_font(): void {
		$handle = self::SCRIPT_HANDLE . '-font';
		wp_register_style( $handle, false, [], WPM_PCF_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style(
			$handle,
			sprintf(
				"@font-face{font-family:'Plus Jakarta Sans';src:url('%s') format('woff2');font-weight:200 800;font-style:normal;font-display:swap}",
				esc_url_raw( WPM_PCF_PLUGIN_URL . 'assets/fonts/PlusJakartaSans-Variable.woff2' )
			)
		);
	}

	/**
	 * Production assets from the Vite manifest.
	 *
	 * @param array<string, mixed> $config Config.
	 */
	private function enqueue_prod( array $config ): void {
		$manifest_path = WPM_PCF_PLUGIN_DIR . 'assets/dist/admin/manifest.json';
		if ( ! file_exists( $manifest_path ) ) {
			return;
		}
		$manifest = json_decode( (string) file_get_contents( $manifest_path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local build file.
		if ( ! is_array( $manifest ) || ! isset( $manifest[ self::ENTRY ]['file'] ) ) {
			return;
		}

		$entry    = $manifest[ self::ENTRY ];
		$dist_url = WPM_PCF_PLUGIN_URL . 'assets/dist/admin/';

		foreach ( (array) ( $entry['css'] ?? [] ) as $i => $css_file ) {
			wp_enqueue_style( self::SCRIPT_HANDLE . ( $i > 0 ? '-' . $i : '' ), $dist_url . $css_file, [], WPM_PCF_VERSION );
		}

		// No `ver` query string: the file name is content-hashed, and a query string
		// would make chunk imports load the entry module twice (same as G2).
		// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion,WordPress.WP.EnqueuedResourceParameters.NoExplicitVersion -- content-hashed file name; see above.
		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			$dist_url . $entry['file'],
			[ 'wp-element', 'wp-i18n', 'wp-api-fetch' ],
			null,
			true
		);
		// phpcs:enable WordPress.WP.EnqueuedResourceParameters.MissingVersion,WordPress.WP.EnqueuedResourceParameters.NoExplicitVersion

		wp_set_script_translations( self::SCRIPT_HANDLE, 'wpmelon-product-customization-fields', WPM_PCF_PLUGIN_DIR . 'languages' );
		add_filter( 'script_loader_tag', [ $this, 'module_type' ], 10, 2 );
		$this->add_config( $config );

		/**
		 * Fires after the admin bundle is enqueued (Pro enqueues its bundle here).
		 *
		 * @param string $handle Free admin script handle.
		 */
		do_action( 'wpm_pcf_after_enqueue_admin', self::SCRIPT_HANDLE );
	}


	/**
	 * Loads our scripts as ES modules.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Handle.
	 */
	public function module_type( string $tag, string $handle ): string {
		$handles = [ self::SCRIPT_HANDLE, 'wpm-pcf-vite-client' ];
		if ( in_array( $handle, $handles, true ) && ! str_contains( $tag, 'type="module"' ) ) {
			$tag = str_replace( ' src=', ' type="module" src=', $tag );
		}
		return $tag;
	}
}
