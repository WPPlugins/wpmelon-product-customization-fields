<?php
/**
 * Which option groups apply to a product.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Group_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the enabled groups that apply to a product.
 *
 * - Variations resolve through their parent.
 * - Only supported product types (simple, variable; filter
 *   `wpm_pcf_supported_product_types`) carry options.
 * - Groups attached on the product's edit screen come first, then global groups
 *   (scope `all`, or scope `rules` with a matching product, category or tag),
 *   each part ordered by the groups' menu_order. Exclusions apply to global
 *   matches only; an attached group always applies.
 * - Category rules include child categories.
 * - With WPML or Polylang, a product and its translations count as one: rules
 *   naming a product, category or tag also match their translations, and a
 *   group attached to any translation of the product applies to all of them.
 *   Trashed translations don't count.
 */
class Assignment_Resolver {

	/**
	 * Group storage.
	 *
	 * @var Group_Repository
	 */
	private Group_Repository $repository;

	/**
	 * Translated product and term ids.
	 *
	 * @var Translations
	 */
	private Translations $translations;

	/**
	 * Request-local memo: parent product id => Group[].
	 *
	 * @var array<int, Group[]>
	 */
	private array $memo = [];

	/**
	 * Constructor.
	 *
	 * @param Group_Repository $repository   Group storage.
	 * @param Translations     $translations Translated product and term ids.
	 */
	public function __construct( Group_Repository $repository, Translations $translations ) {
		$this->repository   = $repository;
		$this->translations = $translations;
	}

	/**
	 * Enabled groups that apply to a product (or its parent, for a variation).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Group[]
	 */
	public function groups_for_product( \WC_Product $product ): array {
		$parent = $this->parent_of( $product );
		if ( null === $parent || ! $this->is_supported( $parent ) ) {
			return [];
		}

		$id = $parent->get_id();
		if ( isset( $this->memo[ $id ] ) ) {
			return $this->memo[ $id ];
		}

		$enabled = $this->repository->enabled_groups();
		if ( [] === $enabled ) {
			$this->memo[ $id ] = [];
			return [];
		}

		$translations = $this->translations_of( $parent );
		$product_ids  = [ $id ];
		$attached     = array_flip( $this->repository->attached_group_ids( $parent ) );
		foreach ( $translations as $translation ) {
			$product_ids[] = $translation->get_id();
			$attached     += array_flip( $this->repository->attached_group_ids( $translation ) );
		}
		$terms  = null;
		$result = [];

		foreach ( $enabled as $group ) {
			if ( isset( $attached[ $group->id ] ) ) {
				$result[ $group->id ] = $group;
			}
		}

		foreach ( $enabled as $group ) {
			if ( isset( $result[ $group->id ] ) || 'none' === ( $group->assignment['scope'] ?? 'none' ) ) {
				continue;
			}
			$terms = $terms ?? $this->term_ids( $parent );
			if ( $this->matches_global( $group, $product_ids, $terms ) ) {
				$result[ $group->id ] = $group;
			}
		}

		$this->memo[ $id ] = array_values( $result );
		return $this->memo[ $id ];
	}

	/**
	 * Whether the product type can carry options.
	 *
	 * @param \WC_Product $product Parent product.
	 */
	public function is_supported( \WC_Product $product ): bool {
		/**
		 * Filters the product types that can carry option groups.
		 *
		 * @param string[] $types Product type names.
		 */
		$types = (array) apply_filters( 'wpm_pcf_supported_product_types', [ 'simple', 'variable' ] );
		return in_array( $product->get_type(), $types, true );
	}

	/**
	 * Clears the memo (after a product or group changes mid-request).
	 */
	public function reset(): void {
		$this->memo = [];
		$this->translations->reset();
	}

	/**
	 * Global match: in scope and not excluded.
	 *
	 * @param Group                                                       $group       Group.
	 * @param int[]                                                       $product_ids Parent product id and its translations.
	 * @param array{categories: array<int, bool>, tags: array<int, bool>} $terms       Product term ids (categories with ancestors).
	 */
	private function matches_global( Group $group, array $product_ids, array $terms ): bool {
		$assignment = $group->assignment;
		$scope      = (string) ( $assignment['scope'] ?? 'none' );

		if ( 'rules' === $scope && ! $this->list_matches( $assignment['include'] ?? [], $product_ids, $terms ) ) {
			return false;
		}
		if ( 'all' !== $scope && 'rules' !== $scope ) {
			return false;
		}
		return ! $this->list_matches( $assignment['exclude'] ?? [], $product_ids, $terms );
	}

	/**
	 * Whether a product matches an include or exclude list.
	 *
	 * @param mixed                                                       $rules       List: products, categories, tags.
	 * @param int[]                                                       $product_ids Parent product id and its translations.
	 * @param array{categories: array<int, bool>, tags: array<int, bool>} $terms       Product term ids.
	 */
	private function list_matches( $rules, array $product_ids, array $terms ): bool {
		if ( ! is_array( $rules ) ) {
			return false;
		}
		if ( [] !== array_intersect( $product_ids, array_map( 'intval', (array) ( $rules['products'] ?? [] ) ) ) ) {
			return true;
		}
		foreach ( (array) ( $rules['categories'] ?? [] ) as $term_id ) {
			if ( isset( $terms['categories'][ (int) $term_id ] ) ) {
				return true;
			}
		}
		foreach ( (array) ( $rules['tags'] ?? [] ) as $term_id ) {
			if ( isset( $terms['tags'][ (int) $term_id ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The product's translations in other languages, without trashed ones (WPML
	 * and Polylang still list a trashed translation). Empty without a
	 * translation plugin.
	 *
	 * @param \WC_Product $product Parent product.
	 * @return \WC_Product[]
	 */
	private function translations_of( \WC_Product $product ): array {
		$found = [];
		foreach ( $this->translations->translation_ids( $product->get_id(), 'product' ) as $other_id ) {
			$other = $other_id === $product->get_id() ? null : wc_get_product( $other_id );
			if ( $other instanceof \WC_Product && ! in_array( $other->get_status(), [ 'trash', 'auto-draft' ], true ) ) {
				$found[] = $other;
			}
		}
		return $found;
	}

	/**
	 * The product's category ids (with every ancestor) and tag ids, as sets,
	 * each with its translations.
	 *
	 * @param \WC_Product $product Parent product.
	 * @return array{categories: array<int, bool>, tags: array<int, bool>}
	 */
	private function term_ids( \WC_Product $product ): array {
		$categories = [];
		foreach ( $product->get_category_ids() as $term_id ) {
			foreach ( $this->translations->translation_ids( (int) $term_id, 'product_cat' ) as $category ) {
				$categories[ $category ] = true;
				foreach ( get_ancestors( $category, 'product_cat', 'taxonomy' ) as $ancestor ) {
					foreach ( $this->translations->translation_ids( (int) $ancestor, 'product_cat' ) as $translated_ancestor ) {
						$categories[ $translated_ancestor ] = true;
					}
				}
			}
		}

		$tags = [];
		foreach ( $product->get_tag_ids() as $term_id ) {
			foreach ( $this->translations->translation_ids( (int) $term_id, 'product_tag' ) as $tag ) {
				$tags[ $tag ] = true;
			}
		}

		return [
			'categories' => $categories,
			'tags'       => $tags,
		];
	}

	/**
	 * The parent product of a variation, or the product itself.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	private function parent_of( \WC_Product $product ): ?\WC_Product {
		if ( ! $product->is_type( 'variation' ) ) {
			return $product;
		}
		$parent = wc_get_product( $product->get_parent_id() );
		return $parent instanceof \WC_Product ? $parent : null;
	}
}
