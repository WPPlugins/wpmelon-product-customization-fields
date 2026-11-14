<?php
/**
 * Storage for option groups: CPT + JSON post meta.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Model;

defined( 'ABSPATH' ) || exit;

/**
 * The only class that reads or writes option group posts and their meta.
 *
 * Fields and assignment rules are JSON strings in post meta, never in
 * post_content (kses and revisions would mangle JSON). Every write bumps a
 * version counter that keys the object-cache entry for the enabled groups.
 */
class Group_Repository {

	public const POST_TYPE       = 'wpm_pcf_group';
	public const META_FIELDS     = '_wpm_pcf_fields';
	public const META_ASSIGNMENT = '_wpm_pcf_assignment';
	public const META_UID        = '_wpm_pcf_uid';
	public const UID_PATTERN     = '/^g_[A-Za-z0-9_-]{1,40}$/';
	public const VERSION_OPTION  = 'wpm_pcf_groups_version';
	public const PRODUCT_META    = '_wpm_pcf_groups';
	private const CACHE_GROUP    = 'wpm_pcf';

	/**
	 * Request-local memo of enabled groups.
	 *
	 * @var Group[]|null
	 */
	private ?array $enabled_memo = null;

	/**
	 * Registers the CPT. Not public, no core UI: the React screen owns editing.
	 */
	public static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			[
				'labels'              => [
					'name'          => __( 'Option groups', 'wpmelon-product-customization-fields' ),
					'singular_name' => __( 'Option group', 'wpmelon-product-customization-fields' ),
				],
				'public'              => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'query_var'           => false,
				'rewrite'             => false,
				'can_export'          => true,
				'supports'            => [ 'title' ],
				'capabilities'        => [
					'edit_post'          => 'manage_woocommerce',
					'read_post'          => 'manage_woocommerce',
					'delete_post'        => 'manage_woocommerce',
					'edit_posts'         => 'manage_woocommerce',
					'edit_others_posts'  => 'manage_woocommerce',
					'delete_posts'       => 'manage_woocommerce',
					'publish_posts'      => 'manage_woocommerce',
					'read_private_posts' => 'manage_woocommerce',
					'create_posts'       => 'manage_woocommerce',
				],
				'map_meta_cap'        => false,
			]
		);
	}

	/**
	 * Enabled groups, ordered by menu_order then ID. Cached per request and in
	 * the object cache (keyed by the version counter).
	 *
	 * @return Group[]
	 */
	public function enabled_groups(): array {
		if ( null !== $this->enabled_memo ) {
			return $this->enabled_memo;
		}

		$cache_key = 'enabled_' . $this->version();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			$this->enabled_memo = array_map( [ Group::class, 'from_array' ], $cached );
			return $this->enabled_memo;
		}

		$groups = $this->query( [ 'publish' ] );
		wp_cache_set(
			$cache_key,
			array_map(
				static fn( Group $group ) => $group->to_array(),
				$groups
			),
			self::CACHE_GROUP
		);

		$this->enabled_memo = $groups;
		return $groups;
	}

	/**
	 * Every group, enabled or not, for the admin screen.
	 *
	 * @return Group[]
	 */
	public function all(): array {
		return $this->query( [ 'publish', 'draft' ] );
	}

	/**
	 * Finds a group by post ID (any status).
	 *
	 * @param int $id Post ID.
	 */
	public function find( int $id ): ?Group {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		return $this->hydrate( $post );
	}

	/**
	 * Inserts or updates a group. Input must already be sanitized. The group's
	 * uid is kept when it is valid and no other group uses it; otherwise the
	 * group gets a new one (new groups, copies, clashes on import).
	 *
	 * @param Group $group Group to save; its id is updated on insert.
	 * @return Group The saved group.
	 * @throws \RuntimeException When WordPress refuses the write.
	 */
	public function save( Group $group ): Group {
		$previous = $group->id > 0 ? $this->find( $group->id ) : null;
		$uid      = $this->available_uid( $group->uid, $group->id );
		$postarr  = [
			'post_type'   => self::POST_TYPE,
			'post_title'  => $group->title,
			'post_status' => $group->enabled ? 'publish' : 'draft',
			'menu_order'  => $group->menu_order,
		];

		if ( $group->id > 0 ) {
			$postarr['ID'] = $group->id;
			$result        = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$result = wp_insert_post( wp_slash( $postarr ), true );
		}

		if ( is_wp_error( $result ) ) {
			throw new \RuntimeException( esc_html( $result->get_error_message() ) );
		}

		$group->id = (int) $result;
		update_post_meta( $group->id, self::META_FIELDS, wp_slash( (string) wp_json_encode( $group->fields ) ) );
		update_post_meta( $group->id, self::META_ASSIGNMENT, wp_slash( (string) wp_json_encode( $group->assignment ) ) );
		update_post_meta( $group->id, self::META_UID, $uid );

		$this->bump_version();

		$saved = $this->find( $group->id );
		if ( null === $saved ) {
			throw new \RuntimeException( 'Saved group could not be read back.' );
		}

		/**
		 * Fires after a group is inserted or updated (WPML string registration listens).
		 *
		 * @param Group      $saved    The group as stored.
		 * @param Group|null $previous The group before this save, null for a new group.
		 */
		do_action( 'wpm_pcf_group_saved', $saved, $previous );

		return $saved;
	}

	/**
	 * Gives a group saved before uids existed its uid, without a full save (the
	 * schema is untouched, so no `wpm_pcf_group_saved`).
	 *
	 * @param Group $group Stored group.
	 * @return Group The same group, with its uid.
	 */
	public function ensure_uid( Group $group ): Group {
		if ( '' !== $group->uid || $group->id <= 0 ) {
			return $group;
		}
		$group->uid = $this->available_uid( '', $group->id );
		update_post_meta( $group->id, self::META_UID, $group->uid );
		$this->bump_version();
		return $group;
	}

	/**
	 * Id of the group that uses a uid, or null.
	 *
	 * @param string $uid Uid.
	 */
	public function uid_owner( string $uid ): ?int {
		if ( '' === $uid ) {
			return null;
		}
		// Group counts are small and all() reads the primed meta cache: no meta query.
		foreach ( $this->all() as $group ) {
			if ( $group->uid === $uid ) {
				return $group->id;
			}
		}
		return null;
	}

	/**
	 * Generates a uid, e.g. `g_k2m9q7xa`.
	 */
	public static function generate_uid(): string {
		return 'g_' . strtolower( wp_generate_password( 8, false, false ) );
	}

	/**
	 * Permanently deletes a group.
	 *
	 * @param int $id Post ID.
	 */
	public function delete( int $id ): bool {
		$group = $this->find( $id );
		if ( null === $group ) {
			return false;
		}
		$deleted = (bool) wp_delete_post( $id, true );
		$this->bump_version();

		if ( $deleted ) {
			/**
			 * Fires after a group is permanently deleted (WPML string removal listens).
			 *
			 * @param Group $group The deleted group.
			 */
			do_action( 'wpm_pcf_group_deleted', $group );
		}
		return $deleted;
	}

	/**
	 * Copies a group. The copy starts disabled and is placed last.
	 *
	 * @param int $id Source post ID.
	 */
	public function duplicate( int $id ): ?Group {
		$source = $this->find( $id );
		if ( null === $source ) {
			return null;
		}

		$copy = new Group(
			0,
			/* translators: %s: name of the option group being copied. */
			sprintf( __( '%s (copy)', 'wpmelon-product-customization-fields' ), $source->title ),
			false,
			$this->next_menu_order(),
			$source->fields,
			$source->assignment
		);

		return $this->save( $copy );
	}

	/**
	 * Applies a new order: menu_order follows the position in $ids.
	 *
	 * @param int[] $ids Group IDs in their new order.
	 */
	public function reorder( array $ids ): void {
		$position = 0;
		foreach ( $ids as $id ) {
			$group = $this->find( (int) $id );
			if ( null === $group ) {
				continue;
			}
			if ( $group->menu_order !== $position ) {
				wp_update_post(
					[
						'ID'         => $group->id,
						'menu_order' => $position,
					]
				);
			}
			++$position;
		}
		$this->bump_version();
	}

	/**
	 * The menu_order a new group should get (after every existing group).
	 */
	public function next_menu_order(): int {
		$max = 0;
		foreach ( $this->all() as $group ) {
			$max = max( $max, $group->menu_order + 1 );
		}
		return $max;
	}

	/**
	 * Group IDs attached on a product's edit screen, in stored order.
	 *
	 * @param \WC_Product $product Parent product.
	 * @return int[]
	 */
	public function attached_group_ids( \WC_Product $product ): array {
		return self::group_ids( $product->get_meta( self::PRODUCT_META, true ) );
	}

	/**
	 * Group IDs attached to a product, read by id from the post meta cache
	 * without loading a product object (catalog overview over many products).
	 *
	 * @param int $product_id Parent product id.
	 * @return int[]
	 */
	public function attached_group_ids_for_id( int $product_id ): array {
		return self::group_ids( get_post_meta( $product_id, self::PRODUCT_META, true ) );
	}

	/**
	 * Stored attachment meta as a list of group ids.
	 *
	 * @param mixed $ids Stored value.
	 * @return int[]
	 */
	private static function group_ids( $ids ): array {
		if ( ! is_array( $ids ) ) {
			return [];
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Increments the cache version. Called on every write, and on core post
	 * hooks so imports and other writers also invalidate.
	 */
	public function bump_version(): void {
		update_option( self::VERSION_OPTION, $this->version() + 1, true );
		$this->enabled_memo = null;
	}

	/**
	 * Forgets the request-local memo (tests, long-running processes).
	 */
	public function reset(): void {
		$this->enabled_memo = null;
	}

	/**
	 * Bumps the version when a group post changes outside this class.
	 *
	 * @param int $post_id Post ID.
	 */
	public function maybe_bump_for_post( int $post_id ): void {
		if ( self::POST_TYPE === get_post_type( $post_id ) ) {
			$this->bump_version();
		}
	}

	/**
	 * The uid a group may keep: its own when valid and unused by another group,
	 * a new one otherwise.
	 *
	 * @param string $uid      Requested uid.
	 * @param int    $group_id The group's id (0 when new).
	 */
	private function available_uid( string $uid, int $group_id ): string {
		if ( preg_match( self::UID_PATTERN, $uid ) ) {
			$owner = $this->uid_owner( $uid );
			if ( null === $owner || $owner === $group_id ) {
				return $uid;
			}
		}
		do {
			$uid = self::generate_uid();
		} while ( null !== $this->uid_owner( $uid ) );
		return $uid;
	}

	/**
	 * Current cache version.
	 */
	private function version(): int {
		return (int) get_option( self::VERSION_OPTION, 1 );
	}

	/**
	 * Runs the group query.
	 *
	 * @param string[] $statuses Post statuses.
	 * @return Group[]
	 */
	private function query( array $statuses ): array {
		// get_posts() keeps the SQL filters off (other plugins must not hide or
		// reorder groups), as before with WP_Query and suppress_filters.
		$posts = get_posts(
			[
				'post_type'              => self::POST_TYPE,
				'post_status'            => $statuses,
				'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Group counts are small (tens); the cap only guards against runaway data.
				'orderby'                => [
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				],
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => true,
			]
		);

		return array_map( [ $this, 'hydrate' ], $posts );
	}

	/**
	 * Builds a Group from its post.
	 *
	 * @param \WP_Post $post Group post.
	 */
	private function hydrate( \WP_Post $post ): Group {
		$fields     = json_decode( (string) get_post_meta( $post->ID, self::META_FIELDS, true ), true );
		$assignment = json_decode( (string) get_post_meta( $post->ID, self::META_ASSIGNMENT, true ), true );

		return new Group(
			(int) $post->ID,
			(string) $post->post_title,
			'publish' === $post->post_status,
			(int) $post->menu_order,
			is_array( $fields ) ? array_values( $fields ) : [],
			is_array( $assignment ) ? array_replace_recursive( Group::default_assignment(), $assignment ) : Group::default_assignment(),
			(string) get_post_meta( $post->ID, self::META_UID, true )
		);
	}
}
