<?php
/**
 * "Product options" tab in the product data metabox.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Group_Repository;
use WPMelon\PCF\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Attach option groups to one product, and see which global groups apply.
 * Classic product editor only. Saved as product meta `_wpm_pcf_groups`
 * through the WC CRUD API.
 */
class Product_Data_Tab {

	private const NONCE_ACTION = 'wpm_pcf_product_groups';
	private const NONCE_FIELD  = 'wpm_pcf_product_groups_nonce';
	private const INPUT        = 'wpm_pcf_groups';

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
		add_filter( 'woocommerce_product_data_tabs', [ $this, 'add_tab' ] );
		add_action( 'woocommerce_product_data_panels', [ $this, 'render_panel' ] );
		add_action( 'woocommerce_admin_process_product_object', [ $this, 'save' ] );
	}

	/**
	 * Adds the tab for simple and variable products.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_tab( array $tabs ): array {
		$tabs['wpm_pcf'] = [
			'label'    => __( 'Product options', 'wpmelon-product-customization-fields' ),
			'target'   => 'wpm_pcf_product_data',
			'class'    => [ 'show_if_simple', 'show_if_variable' ],
			'priority' => 75,
		];
		return $tabs;
	}

	/**
	 * Renders the panel.
	 */
	public function render_panel(): void {
		global $post;
		$product  = $post ? wc_get_product( $post->ID ) : null;
		$groups   = $this->plugin->groups()->all();
		$attached = $product ? $this->plugin->groups()->attached_group_ids( $product ) : [];

		$global = [];
		if ( $product ) {
			foreach ( $this->plugin->assignment()->groups_for_product( $product ) as $group ) {
				if ( ! in_array( $group->id, $attached, true ) ) {
					$global[] = $group;
				}
			}
		}

		echo '<div id="wpm_pcf_product_data" class="panel woocommerce_options_panel hidden">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		echo '<div class="options_group">';
		echo '<p class="form-field"><label for="wpm_pcf_groups">' . esc_html__( 'Attached option groups', 'wpmelon-product-customization-fields' ) . '</label>';
		echo '<select id="wpm_pcf_groups" name="' . esc_attr( self::INPUT ) . '[]" class="wc-enhanced-select" multiple="multiple" style="width:50%;" data-placeholder="' . esc_attr__( 'Choose option groups…', 'wpmelon-product-customization-fields' ) . '">';
		foreach ( $groups as $group ) {
			printf(
				'<option value="%1$d"%2$s>%3$s</option>',
				(int) $group->id,
				selected( in_array( $group->id, $attached, true ), true, false ),
				esc_html( $this->group_label( $group ) )
			);
		}
		echo '</select>';
		echo wc_help_tip( __( 'These groups always show on this product, before any group that applies through its own rules.', 'wpmelon-product-customization-fields' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_help_tip() escapes.
		echo '</p></div>';

		echo '<div class="options_group"><p class="form-field"><label>' . esc_html__( 'Also applies', 'wpmelon-product-customization-fields' ) . '</label>';
		if ( [] === $global ) {
			echo '<span>' . esc_html__( 'No other group applies through its rules.', 'wpmelon-product-customization-fields' ) . '</span>';
		} else {
			echo '<span>' . esc_html( implode( ', ', array_map( static fn( Group $g ): string => $g->title, $global ) ) ) . '</span>';
		}
		echo '</p>';
		printf(
			'<p class="form-field"><label></label><a href="%1$s">%2$s</a> &middot; <a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s<span class="screen-reader-text"> %5$s</span></a></p>',
			esc_url( Admin_Page::url() ),
			esc_html__( 'Manage option groups', 'wpmelon-product-customization-fields' ),
			esc_url( Guides::url( 'assignment', 'product-tab' ) ),
			esc_html__( 'Assigning groups guide', 'wpmelon-product-customization-fields' ),
			esc_html__( '(opens in a new tab)', 'wpmelon-product-customization-fields' )
		);
		echo '</div></div>';
	}

	/**
	 * Saves the attached groups. Only when our field was on the form (not on
	 * quick edit, bulk edit or REST saves, which must not clear the list).
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public function save( \WC_Product $product ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		$raw = isset( $_POST[ self::INPUT ] ) ? (array) wp_unslash( $_POST[ self::INPUT ] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cast to ints below.
		$ids = [];
		foreach ( $raw as $id ) {
			$group = $this->plugin->groups()->find( absint( $id ) );
			if ( null !== $group ) {
				$ids[] = $group->id;
			}
		}
		$ids = array_values( array_unique( $ids ) );

		if ( [] === $ids ) {
			$product->delete_meta_data( Group_Repository::PRODUCT_META );
		} else {
			$product->update_meta_data( Group_Repository::PRODUCT_META, $ids );
		}
	}

	/**
	 * Option label: name, plus a marker for disabled groups.
	 *
	 * @param Group $group Group.
	 */
	private function group_label( Group $group ): string {
		if ( $group->enabled ) {
			return $group->title;
		}
		/* translators: %s: option group name */
		return sprintf( __( '%s (disabled)', 'wpmelon-product-customization-fields' ), $group->title );
	}
}
