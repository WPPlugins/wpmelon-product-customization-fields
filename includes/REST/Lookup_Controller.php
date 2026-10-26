<?php
/**
 * REST: product and term lookups for the assignment pickers.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Search endpoints for the admin pickers. Requires manage_woocommerce.
 *
 *   GET /lookup/products?search=…   or ?include=1,2,3
 *   GET /lookup/terms?taxonomy=product_cat|product_tag&search=…   or &include=…
 */
class Lookup_Controller extends \WP_REST_Controller {

	private const LIMIT = 20;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = 'wpm-pcf/v1';
		$this->rest_base = 'lookup';
	}

	/**
	 * Registers routes.
	 */
	public function register_routes(): void {
		$common = [
			'search'  => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'include' => [
				'type'    => 'array',
				'items'   => [ 'type' => 'integer' ],
				'default' => [],
			],
		];

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/products',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'products' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => $common,
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/terms',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'terms' ],
				'permission_callback' => [ $this, 'permissions_check' ],
				'args'                => $common + [
					'taxonomy' => [
						'type'     => 'string',
						'enum'     => [ 'product_cat', 'product_tag' ],
						'required' => true,
					],
				],
			]
		);
	}

	/**
	 * Every route requires manage_woocommerce.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function permissions_check( $request ) {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return new \WP_Error(
			'wpm_pcf_forbidden',
			__( 'Sorry, you are not allowed to manage product options.', 'wpmelon-product-customization-fields' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * GET /lookup/products: simple and variable products (parents only).
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function products( $request ): \WP_REST_Response {
		$include = array_filter( array_map( 'absint', (array) $request['include'] ) );
		$search  = (string) $request['search'];

		if ( [] !== $include ) {
			$ids = $include;
		} elseif ( '' !== $search ) {
			$data_store = \WC_Data_Store::load( 'product' );
			$ids        = $data_store->search_products( $search, '', false, false, self::LIMIT );
		} else {
			$ids = wc_get_products(
				[
					'limit'   => self::LIMIT,
					'status'  => [ 'publish', 'private', 'draft', 'pending' ],
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
					'type'    => [ 'simple', 'variable' ],
				]
			);
		}

		$items = [];
		foreach ( array_slice( array_map( 'absint', (array) $ids ), 0, 100 ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) ) {
				continue;
			}
			$items[] = [
				'id'   => $product->get_id(),
				'name' => wp_strip_all_tags( $product->get_name() ),
				'sku'  => (string) $product->get_sku(),
				'type' => $product->get_type(),
			];
		}

		return rest_ensure_response( $items );
	}

	/**
	 * GET /lookup/terms.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function terms( $request ): \WP_REST_Response {
		$taxonomy = (string) $request['taxonomy'];
		$include  = array_filter( array_map( 'absint', (array) $request['include'] ) );

		$args = [
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => [] === $include ? self::LIMIT : 0,
		];
		if ( [] !== $include ) {
			$args['include'] = $include;
		} elseif ( '' !== (string) $request['search'] ) {
			$args['search'] = (string) $request['search'];
		}

		$terms = get_terms( $args );
		$items = [];
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$items[] = [
				'id'   => (int) $term->term_id,
				'name' => $this->term_path( $term ),
			];
		}

		return rest_ensure_response( $items );
	}

	/**
	 * "Parent › Child" label so same-named categories can be told apart.
	 *
	 * @param \WP_Term $term Term.
	 */
	private function term_path( \WP_Term $term ): string {
		$names = [ $term->name ];
		foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof \WP_Term ) {
				array_unshift( $names, $ancestor->name );
			}
		}
		return html_entity_decode( implode( ' › ', $names ), ENT_QUOTES, 'UTF-8' );
	}
}
