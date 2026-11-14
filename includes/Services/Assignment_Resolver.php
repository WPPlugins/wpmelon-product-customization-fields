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
 * Resolves the enabled groups that apply to a product, and why each one does
 * or doesn't (the catalog overview).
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
 *
 * One routine, entries(), decides all of it: groups_for_product() keeps the
 * entries that apply, explain() and explain_id() return them all, so the
 * overview and the storefront never disagree.
 *
 * All of that is per product. Who sees a group is decided on top of it:
 * groups_for_customer() (storefront, cart, orders) drops the groups whose
 * customer role rule (Group::role_rule(), Pro) leaves out the shopper. A group
 * limited by role still applies to the product (for some customers), so it is
 * never an explain() reason. Without a role check (Free) such groups are kept
 * here and paused by Selection_Resolver. The shopper is the current user,
 * except during a classic checkout: pin_customer() keeps the one the checkout
 * started with, so an account created while placing the order doesn't change
 * the options it was priced with.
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
	 * Request-local memo: customer id => parent product id => `{ groups, skipped }`.
	 *
	 * @var array<int, array<int, array{groups: Group[], skipped: int[]}>>
	 */
	private array $customer_memo = [];

	/**
	 * Request-local memo of the disabled groups.
	 *
	 * @var Group[]|null
	 */
	private ?array $disabled = null;

	/**
	 * Customer role rule check (`wpm_pcf_role_check`): fn( array $rule, int $user_id ): bool.
	 *
	 * @var callable|null
	 */
	private $role_check;

	/**
	 * Customer pinned for the rest of the request (pin_customer()).
	 *
	 * @var int|null
	 */
	private ?int $pinned = null;

	/**
	 * Constructor.
	 *
	 * @param Group_Repository $repository   Group storage.
	 * @param Translations     $translations Translated product and term ids.
	 * @param callable|null    $role_check   Customer role rule check (`wpm_pcf_role_check`).
	 */
	public function __construct( Group_Repository $repository, Translations $translations, ?callable $role_check = null ) {
		$this->repository   = $repository;
		$this->translations = $translations;
		$this->role_check   = $role_check;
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
		if ( ! isset( $this->memo[ $id ] ) ) {
			$this->memo[ $id ] = array_column(
				array_filter( $this->product_entries( $parent, true ), static fn( array $entry ): bool => $entry['applies'] ),
				'group'
			);
		}
		return $this->memo[ $id ];
	}

	/**
	 * The groups of groups_for_product() that the shopper sees: without the
	 * ones whose customer role rule leaves them out. Without a role check, all
	 * of them (Selection_Resolver pauses the ones with a rule).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Group[]
	 */
	public function groups_for_customer( \WC_Product $product ): array {
		return $this->for_customer( $product )['groups'];
	}

	/**
	 * Ids of the groups that apply to the product but not to the shopper (their
	 * customer role rule leaves them out). A cart line with values for one of
	 * them was added under another account.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return int[]
	 */
	public function customer_skipped( \WC_Product $product ): array {
		return $this->for_customer( $product )['skipped'];
	}

	/**
	 * Whether customer role rules are enforced (a role check is registered).
	 */
	public function checks_roles(): bool {
		return null !== $this->role_check;
	}

	/**
	 * The shopper whose role rules apply: the pinned customer, or the current
	 * user (0 for a guest).
	 */
	public function customer_id(): int {
		return $this->pinned ?? get_current_user_id();
	}

	/**
	 * Keeps the current user as the shopper for the rest of the request. The
	 * classic checkout calls it first: WooCommerce may create the account and
	 * log the shopper in before it recalculates the totals and writes the
	 * order, and the order must keep the options the checkout was checked with.
	 */
	public function pin_customer(): void {
		$this->pinned = get_current_user_id();
	}

	/**
	 * Why each group applies to a product (or its parent, for a variation) or
	 * not.
	 *
	 * `groups` has one entry per enabled group: the ones that apply first, in
	 * storefront order, then the others by menu_order. An entry is
	 * `{ group, applies, source, reason, item }`:
	 * - applies: `source` is `attached`, `all`, `product`, `category` or `tag`,
	 *   and `item` the product or term id named in the rule that matched (the
	 *   category in the rule, which may be an ancestor of the product's own).
	 * - doesn't apply: `reason` is `unsupported_type`, `scope_none`,
	 *   `not_in_rules`, `excluded_product`, `excluded_category` or
	 *   `excluded_tag`, with `item` the excluding rule's id. Reasons are an open
	 *   list: show an unknown one as a plain "doesn't apply". A customer role
	 *   rule is not a reason: the group applies here for some customers
	 *   (Group::role_rule() says which).
	 *
	 * `disabled` lists the disabled groups by menu_order; they apply nowhere.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array{supported: bool, groups: array<int, array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}>, disabled: Group[]}
	 */
	public function explain( \WC_Product $product ): array {
		$parent    = $this->parent_of( $product );
		$supported = null !== $parent && $this->is_supported( $parent );

		return [
			'supported' => $supported,
			'groups'    => null === $parent ? $this->entries( false, static fn(): array => [ [], [] ], '__return_empty_array' ) : $this->product_entries( $parent, $supported ),
			'disabled'  => $this->disabled_groups(),
		];
	}

	/**
	 * The explain() result for a product id, read from the post meta and term
	 * caches without loading a product object, for listing many products
	 * (prime the caches first: _prime_post_caches()). Not memoized.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array{supported: bool, groups: array<int, array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}>, disabled: Group[]}
	 */
	public function explain_id( int $product_id ): array {
		$type = (string) \WC_Product_Factory::get_product_type( $product_id );
		if ( 'variation' === $type ) {
			$product_id = (int) wp_get_post_parent_id( $product_id );
			$type       = (string) \WC_Product_Factory::get_product_type( $product_id );
		}
		$supported = '' !== $type && $this->supports_type( $type );

		return [
			'supported' => $supported,
			'groups'    => $this->entries(
				$supported,
				function () use ( $product_id ): array {
					$ids      = [ $product_id ];
					$attached = array_flip( $this->repository->attached_group_ids_for_id( $product_id ) );
					foreach ( $this->translations->translation_ids( $product_id, 'product' ) as $other_id ) {
						$status = $other_id === $product_id ? false : get_post_status( $other_id );
						if ( false !== $status && ! in_array( $status, [ 'trash', 'auto-draft' ], true ) ) {
							$ids[]     = $other_id;
							$attached += array_flip( $this->repository->attached_group_ids_for_id( $other_id ) );
						}
					}
					return [ $ids, $attached ];
				},
				fn(): array => $this->term_ids(
					wc_get_product_term_ids( $product_id, 'product_cat' ),
					wc_get_product_term_ids( $product_id, 'product_tag' )
				)
			),
			'disabled'  => $this->disabled_groups(),
		];
	}

	/**
	 * Whether the product type can carry options.
	 *
	 * @param \WC_Product $product Parent product.
	 */
	public function is_supported( \WC_Product $product ): bool {
		return $this->supports_type( $product->get_type() );
	}

	/**
	 * Whether a product type can carry options.
	 *
	 * @param string $type Product type name.
	 */
	public function supports_type( string $type ): bool {
		/**
		 * Filters the product types that can carry option groups.
		 *
		 * @param string[] $types Product type names.
		 */
		$types = (array) apply_filters( 'wpm_pcf_supported_product_types', [ 'simple', 'variable' ] );
		return in_array( $type, $types, true );
	}

	/**
	 * Clears the memo (after a product or group changes mid-request).
	 */
	public function reset(): void {
		$this->memo          = [];
		$this->customer_memo = [];
		$this->disabled      = null;
		$this->pinned        = null;
		$this->translations->reset();
	}

	/**
	 * The shopper's groups and the ones their role rules leave out, memoized
	 * per customer and parent product.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array{groups: Group[], skipped: int[]}
	 */
	private function for_customer( \WC_Product $product ): array {
		$groups = $this->groups_for_product( $product );
		if ( null === $this->role_check || [] === $groups ) {
			return [
				'groups'  => $groups,
				'skipped' => [],
			];
		}

		$customer = $this->customer_id();
		$id       = $this->parent_of( $product )?->get_id() ?? 0;
		if ( ! isset( $this->customer_memo[ $customer ][ $id ] ) ) {
			$kept    = [];
			$skipped = [];
			foreach ( $groups as $group ) {
				$rule = $group->role_rule();
				if ( null === $rule || call_user_func( $this->role_check, $rule, $customer ) ) {
					$kept[] = $group;
				} else {
					$skipped[] = $group->id;
				}
			}
			$this->customer_memo[ $customer ][ $id ] = [
				'groups'  => $kept,
				'skipped' => $skipped,
			];
		}
		return $this->customer_memo[ $customer ][ $id ];
	}

	/**
	 * Entries of a product object.
	 *
	 * @param \WC_Product $product   Parent product.
	 * @param bool        $supported Whether its type can carry options.
	 * @return array<int, array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}>
	 */
	private function product_entries( \WC_Product $product, bool $supported ): array {
		return $this->entries(
			$supported,
			function () use ( $product ): array {
				$ids      = [ $product->get_id() ];
				$attached = array_flip( $this->repository->attached_group_ids( $product ) );
				foreach ( $this->translations_of( $product ) as $translation ) {
					$ids[]     = $translation->get_id();
					$attached += array_flip( $this->repository->attached_group_ids( $translation ) );
				}
				return [ $ids, $attached ];
			},
			fn(): array => $this->term_ids( $product->get_category_ids(), $product->get_tag_ids() )
		);
	}

	/**
	 * The one matching routine: an entry per enabled group (see explain()).
	 * Nothing is looked up without an enabled group; terms only when a group
	 * that isn't attached has scope `all` or `rules`.
	 *
	 * @param bool     $supported Whether the product type can carry options.
	 * @param callable $product   Returns `[ int[] $product_ids, array<int, int> $attached ]`: the product id with its translations, and the attached group ids as keys.
	 * @param callable $terms     Returns `{ categories, tags }`: the product's term ids as sets, categories with ancestors.
	 * @return array<int, array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}>
	 */
	private function entries( bool $supported, callable $product, callable $terms ): array {
		$enabled = $this->repository->enabled_groups();
		if ( [] === $enabled ) {
			return [];
		}
		if ( ! $supported ) {
			return array_map( fn( Group $group ): array => $this->skipped( $group, 'unsupported_type' ), $enabled );
		}

		[ $product_ids, $attached ] = $product();
		$product_terms              = null;
		$by_attachment              = [];
		$by_rule                    = [];
		$others                     = [];

		foreach ( $enabled as $group ) {
			if ( isset( $attached[ $group->id ] ) ) {
				$by_attachment[] = $this->applies( $group, 'attached' );
				continue;
			}
			$scope = (string) ( $group->assignment['scope'] ?? 'none' );
			if ( 'all' !== $scope && 'rules' !== $scope ) {
				$others[] = $this->skipped( $group, 'scope_none' );
				continue;
			}
			$product_terms = $product_terms ?? $terms();
			$entry         = $this->match_global( $group, $scope, $product_ids, $product_terms );
			if ( $entry['applies'] ) {
				$by_rule[] = $entry;
			} else {
				$others[] = $entry;
			}
		}

		return array_merge( $by_attachment, $by_rule, $others );
	}

	/**
	 * Global match: in scope and not excluded.
	 *
	 * @param Group                                                       $group       Group.
	 * @param string                                                      $scope       `all` or `rules`.
	 * @param int[]                                                       $product_ids Parent product id and its translations.
	 * @param array{categories: array<int, bool>, tags: array<int, bool>} $terms       Product term ids (categories with ancestors).
	 * @return array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}
	 */
	private function match_global( Group $group, string $scope, array $product_ids, array $terms ): array {
		$source = 'all';
		$item   = null;
		if ( 'rules' === $scope ) {
			$match = $this->list_match( $group->assignment['include'] ?? [], $product_ids, $terms );
			if ( null === $match ) {
				return $this->skipped( $group, 'not_in_rules' );
			}
			[ $source, $item ] = $match;
		}

		$excluded = $this->list_match( $group->assignment['exclude'] ?? [], $product_ids, $terms );
		if ( null !== $excluded ) {
			return $this->skipped( $group, 'excluded_' . $excluded[0], $excluded[1] );
		}
		return $this->applies( $group, $source, $item );
	}

	/**
	 * The first rule of an include or exclude list that the product matches:
	 * products, then categories, then tags.
	 *
	 * @param mixed                                                       $rules       List: products, categories, tags.
	 * @param int[]                                                       $product_ids Parent product id and its translations.
	 * @param array{categories: array<int, bool>, tags: array<int, bool>} $terms       Product term ids.
	 * @return array{0: string, 1: int}|null `product`, `category` or `tag`, and the rule's id.
	 */
	private function list_match( $rules, array $product_ids, array $terms ): ?array {
		if ( ! is_array( $rules ) ) {
			return null;
		}
		foreach ( (array) ( $rules['products'] ?? [] ) as $rule_id ) {
			if ( in_array( (int) $rule_id, $product_ids, true ) ) {
				return [ 'product', (int) $rule_id ];
			}
		}
		foreach ( (array) ( $rules['categories'] ?? [] ) as $term_id ) {
			if ( isset( $terms['categories'][ (int) $term_id ] ) ) {
				return [ 'category', (int) $term_id ];
			}
		}
		foreach ( (array) ( $rules['tags'] ?? [] ) as $term_id ) {
			if ( isset( $terms['tags'][ (int) $term_id ] ) ) {
				return [ 'tag', (int) $term_id ];
			}
		}
		return null;
	}

	/**
	 * An entry for a group that applies.
	 *
	 * @param Group    $group  Group.
	 * @param string   $source Why it applies.
	 * @param int|null $item   Rule id that matched.
	 * @return array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}
	 */
	private function applies( Group $group, string $source, ?int $item = null ): array {
		return [
			'group'   => $group,
			'applies' => true,
			'source'  => $source,
			'reason'  => null,
			'item'    => $item,
		];
	}

	/**
	 * An entry for a group that doesn't apply.
	 *
	 * @param Group    $group  Group.
	 * @param string   $reason Why not.
	 * @param int|null $item   Rule id that excluded the product.
	 * @return array{group: Group, applies: bool, source: ?string, reason: ?string, item: ?int}
	 */
	private function skipped( Group $group, string $reason, ?int $item = null ): array {
		return [
			'group'   => $group,
			'applies' => false,
			'source'  => null,
			'reason'  => $reason,
			'item'    => $item,
		];
	}

	/**
	 * Disabled groups, by menu_order.
	 *
	 * @return Group[]
	 */
	private function disabled_groups(): array {
		if ( null === $this->disabled ) {
			$this->disabled = array_values( array_filter( $this->repository->all(), static fn( Group $group ): bool => ! $group->enabled ) );
		}
		return $this->disabled;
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
	 * Category ids (with every ancestor) and tag ids, as sets, each with its
	 * translations.
	 *
	 * @param array<int, int|string> $category_ids The product's category ids.
	 * @param array<int, int|string> $tag_ids      The product's tag ids.
	 * @return array{categories: array<int, bool>, tags: array<int, bool>}
	 */
	private function term_ids( array $category_ids, array $tag_ids ): array {
		$categories = [];
		foreach ( $category_ids as $term_id ) {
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
		foreach ( $tag_ids as $term_id ) {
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
