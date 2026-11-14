<?php
/**
 * Builds the JSON export of option groups.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Group_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Turns stored groups into the `wpm-pcf-groups` file (format version 1, see
 * _files/docs/import-export-format.md). Fields and assignment are exported
 * exactly as stored, including keys Free doesn't own; group post ids are not.
 * `refs` describes every product, category and tag id of the assignment so an
 * import on another site can check or match them; `attachments` lists the
 * products each group is attached to and `media` the images its choices use
 * (Pro imports both; Free ignores them).
 */
class Group_Exporter {

	public const FORMAT         = 'wpm-pcf-groups';
	public const FORMAT_VERSION = 1;

	/**
	 * Group storage.
	 *
	 * @var Group_Repository
	 */
	private Group_Repository $repository;

	/**
	 * Translation adapter (attachments are listed in the default language).
	 *
	 * @var Translations
	 */
	private Translations $translations;

	/**
	 * Constructor.
	 *
	 * @param Group_Repository $repository   Group storage.
	 * @param Translations     $translations Translation adapter.
	 */
	public function __construct( Group_Repository $repository, Translations $translations ) {
		$this->repository   = $repository;
		$this->translations = $translations;
	}

	/**
	 * The export file, as an array ready for JSON.
	 *
	 * @param int[]|null $ids Group ids, in list order; null for every group (enabled and disabled).
	 * @return array<string, mixed>
	 */
	public function export( ?array $ids = null ): array {
		$groups = $this->repository->all();
		if ( null !== $ids ) {
			$wanted = array_flip( array_map( 'intval', $ids ) );
			$groups = array_values( array_filter( $groups, static fn( Group $group ): bool => isset( $wanted[ $group->id ] ) ) );
		}

		$attached = $this->attachments( array_map( static fn( Group $group ): int => $group->id, $groups ) );
		$media    = [];
		$entries  = [];
		foreach ( $groups as $group ) {
			$entries[] = $this->group( $group, $attached[ $group->id ] ?? [] );
			$this->collect_media( $group->fields, $media );
		}

		return [
			'format'         => self::FORMAT,
			'format_version' => self::FORMAT_VERSION,
			'schema_version' => Group::SCHEMA_VERSION,
			'generator'      => [
				'plugin'  => 'wpmelon-product-customization-fields',
				'version' => WPM_PCF_VERSION,
				'edition' => defined( 'WPM_PCF_PRO' ) ? 'pro' : 'free',
			],
			'exported_at'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'groups'         => $entries,
			// An empty list stays a JSON object, like refs.
			'media'          => [] === $media ? new \stdClass() : $media,
		];
	}

	/**
	 * One group of the file.
	 *
	 * @param Group                            $group       Stored group.
	 * @param array<int, array<string, mixed>> $attachments Products it is attached to.
	 * @return array<string, mixed>
	 */
	private function group( Group $group, array $attachments ): array {
		$group = $this->repository->ensure_uid( $group );

		return [
			'uid'         => $group->uid,
			'title'       => $group->title,
			'enabled'     => $group->enabled,
			'menu_order'  => $group->menu_order,
			'fields'      => $group->fields,
			'assignment'  => $group->assignment,
			'refs'        => $this->refs( $group->assignment ),
			'attachments' => $attachments,
		];
	}

	/**
	 * The products each group is attached to (`_wpm_pcf_groups`), as
	 * `{ id, sku, slug, name }`. Products of every language are read; each is
	 * listed once, as its default-language product, since an attachment on any
	 * translation applies to all of them.
	 *
	 * @param int[] $group_ids Exported groups.
	 * @return array<int, array<int, array<string, mixed>>> Group id => entries.
	 */
	private function attachments( array $group_ids ): array {
		if ( [] === $group_ids ) {
			return [];
		}
		$wanted = array_flip( $group_ids );

		$product_ids = get_posts(
			[
				'post_type'      => 'product',
				'post_status'    => [ 'publish', 'future', 'draft', 'pending', 'private' ],
				'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Only products carrying an attachment, a short list.
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => Group_Repository::PRODUCT_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Export only, on the merchant's click.
				// Every language: get_posts() suppresses filters by default, which stops WPML's language filter; Polylang reads `lang`.
				'lang'           => '',
			]
		);

		$found = [];
		foreach ( $product_ids as $product_id ) {
			$product = wc_get_product( (int) $product_id );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$groups = array_values( array_filter( $this->repository->attached_group_ids( $product ), static fn( int $id ): bool => isset( $wanted[ $id ] ) ) );
			if ( [] === $groups ) {
				continue;
			}

			$main_id = $this->translations->default_language_id( $product->get_id(), 'product' );
			$main    = $main_id === $product->get_id() ? $product : wc_get_product( $main_id );
			if ( ! $main instanceof \WC_Product || 'trash' === $main->get_status() ) {
				$main = $product;
			}
			foreach ( $groups as $group_id ) {
				$found[ $group_id ][ $main->get_id() ] = [ 'id' => $main->get_id() ] + $this->product_ref( $main );
			}
		}

		return array_map( 'array_values', $found );
	}

	/**
	 * Adds the images a group's choices use (`image_id`, Pro's image swatch) to
	 * the file's media list: `{ url, filename, alt, mime }` by attachment id.
	 * Ids that aren't an image here are left out.
	 *
	 * @param array<int, mixed>                    $fields Stored fields.
	 * @param array<string, array<string, string>> $media  Media list, by attachment id.
	 */
	private function collect_media( array $fields, array &$media ): void {
		foreach ( $fields as $field ) {
			$options = is_array( $field ) && is_array( $field['options'] ?? null ) ? $field['options'] : [];
			foreach ( $options as $option ) {
				$id = is_array( $option ) ? ( $option['image_id'] ?? null ) : null;
				$id = is_int( $id ) ? $id : ( is_string( $id ) && ctype_digit( $id ) ? (int) $id : 0 );
				if ( $id <= 0 || isset( $media[ (string) $id ] ) || ! wp_attachment_is_image( $id ) ) {
					continue;
				}
				$url = (string) wp_get_attachment_url( $id );
				if ( '' === $url ) {
					continue;
				}
				$file = get_attached_file( $id );

				$media[ (string) $id ] = [
					'url'      => $url,
					'filename' => wp_basename( is_string( $file ) && '' !== $file ? $file : (string) wp_parse_url( $url, PHP_URL_PATH ) ),
					'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
					'mime'     => (string) get_post_mime_type( $id ),
				];
			}
		}
	}

	/**
	 * SKU, slug and name of a product, as refs and attachments list them.
	 *
	 * @param \WC_Product $product Product.
	 * @return array{sku: string, slug: string, name: string}
	 */
	private function product_ref( \WC_Product $product ): array {
		return [
			'sku'  => (string) $product->get_sku( 'edit' ),
			'slug' => (string) $product->get_slug( 'edit' ),
			'name' => self::plain( $product->get_name( 'edit' ) ),
		];
	}

	/**
	 * A stored name as plain text: WordPress keeps `&` in term names (and in
	 * titles saved by users without unfiltered_html) as `&amp;`.
	 *
	 * @param string $name Stored name.
	 */
	private static function plain( string $name ): string {
		return html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * SKU, slug and name of each product, slug and name of each category and
	 * tag in the assignment. Ids that no longer exist here get no entry.
	 *
	 * @param array<string, mixed> $assignment Stored assignment.
	 * @return array<string, mixed> List => id => ref; an empty list is an object.
	 */
	private function refs( array $assignment ): array {
		$ids = [
			'products'   => [],
			'categories' => [],
			'tags'       => [],
		];
		foreach ( [ 'include', 'exclude' ] as $side ) {
			foreach ( array_keys( $ids ) as $list ) {
				foreach ( (array) ( $assignment[ $side ][ $list ] ?? [] ) as $id ) {
					$ids[ $list ][ (int) $id ] = true;
				}
			}
		}

		$refs = [
			'products'   => [],
			'categories' => [],
			'tags'       => [],
		];
		foreach ( array_keys( $ids['products'] ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof \WC_Product && 'trash' !== $product->get_status() ) {
				$refs['products'][ (string) $id ] = $this->product_ref( $product );
			}
		}
		foreach ( [
			'categories' => 'product_cat',
			'tags'       => 'product_tag',
		] as $list => $taxonomy ) {
			foreach ( array_keys( $ids[ $list ] ) as $id ) {
				$term = get_term( $id, $taxonomy );
				if ( $term instanceof \WP_Term ) {
					$refs[ $list ][ (string) $id ] = [
						'slug' => $term->slug,
						'name' => self::plain( $term->name ),
					];
				}
			}
		}

		// Empty lists stay JSON objects, like the documented format.
		return array_map( static fn( array $entries ) => [] === $entries ? new \stdClass() : $entries, $refs );
	}
}
