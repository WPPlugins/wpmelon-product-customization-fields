<?php
/**
 * Imports option groups from the JSON export.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Fields\Content_Element;
use WPMelon\PCF\Fields\Field_Type_Registry;
use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Group_Repository;
use WPMelon\PCF\Model\Schema_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a `wpm-pcf-groups` file (already decoded from JSON by the REST API;
 * nothing here unserializes) into new, disabled groups placed after the
 * existing ones.
 *
 * Every group goes through Schema_Sanitizer and Group_Repository::save(),
 * exactly like an admin save. Assignment ids are kept only when the product,
 * category or tag exists here and matches the file's `refs`; a `rules` group
 * left without any include becomes scope `none`. Groups are never attached to
 * products, and the file's `attachments` and `media` are not read. The import
 * is all or nothing: when a save fails, the groups it created are deleted.
 *
 * Pro's import between sites builds on check(), prepare() and matches_here()
 * with its own limits and matching.
 */
class Group_Importer {

	public const MAX_BYTES  = 2097152; // 2 MB.
	public const MAX_GROUPS = 50;

	private const LISTS = [
		'products'   => null,
		'categories' => 'product_cat',
		'tags'       => 'product_tag',
	];

	/**
	 * Group storage.
	 *
	 * @var Group_Repository
	 */
	private Group_Repository $repository;

	/**
	 * Input sanitizer.
	 *
	 * @var Schema_Sanitizer
	 */
	private Schema_Sanitizer $sanitizer;

	/**
	 * Reports what pauses a group (unknown price types and operators).
	 *
	 * @var Selection_Resolver
	 */
	private Selection_Resolver $resolver;

	/**
	 * Field types.
	 *
	 * @var Field_Type_Registry
	 */
	private Field_Type_Registry $types;

	/**
	 * Constructor.
	 *
	 * @param Group_Repository    $repository Group storage.
	 * @param Schema_Sanitizer    $sanitizer  Input sanitizer.
	 * @param Selection_Resolver  $resolver   Selection resolver.
	 * @param Field_Type_Registry $types      Field types.
	 */
	public function __construct( Group_Repository $repository, Schema_Sanitizer $sanitizer, Selection_Resolver $resolver, Field_Type_Registry $types ) {
		$this->repository = $repository;
		$this->sanitizer  = $sanitizer;
		$this->resolver   = $resolver;
		$this->types      = $types;
	}

	/**
	 * Checks the file, in this order: size, format, version, group list.
	 *
	 * @param mixed $data       Decoded file.
	 * @param int   $bytes      Size of the request body.
	 * @param int   $max_bytes  Largest file.
	 * @param int   $max_groups Most groups in one file.
	 */
	public function check( $data, int $bytes, int $max_bytes = self::MAX_BYTES, int $max_groups = self::MAX_GROUPS ): ?\WP_Error {
		if ( $bytes > $max_bytes ) {
			return new \WP_Error(
				'wpm_pcf_import_too_large',
				/* translators: %s: largest file size, e.g. "2 MB". */
				sprintf( __( 'The file is larger than %s.', 'wpmelon-product-customization-fields' ), size_format( $max_bytes ) ),
				[ 'status' => 413 ]
			);
		}

		$version = is_array( $data ) ? ( $data['format_version'] ?? null ) : null;
		if ( ! is_array( $data ) || Group_Exporter::FORMAT !== ( $data['format'] ?? null ) || ! is_int( $version ) || $version < 1 ) {
			return new \WP_Error(
				'wpm_pcf_import_format',
				__( 'This is not an option groups file from WPMelon Product Customization Fields.', 'wpmelon-product-customization-fields' ),
				[ 'status' => 400 ]
			);
		}

		$schema = $data['schema_version'] ?? Group::SCHEMA_VERSION;
		if ( $version > Group_Exporter::FORMAT_VERSION || ( is_int( $schema ) && $schema > Group::SCHEMA_VERSION ) ) {
			return new \WP_Error(
				'wpm_pcf_import_newer',
				__( 'This file was made by a newer version. Update the plugin and try again.', 'wpmelon-product-customization-fields' ),
				[ 'status' => 400 ]
			);
		}

		$groups = $data['groups'] ?? null;
		if ( ! is_array( $groups ) || array_values( $groups ) !== $groups || count( $groups ) < 1 || count( $groups ) > $max_groups ) {
			return new \WP_Error(
				'wpm_pcf_import_groups',
				sprintf(
					/* translators: %d: maximum number of groups in one file. */
					__( 'The file must contain between 1 and %d option groups.', 'wpmelon-product-customization-fields' ),
					$max_groups
				),
				[ 'status' => 400 ]
			);
		}
		foreach ( $groups as $index => $group ) {
			if ( ! is_array( $group ) ) {
				return new \WP_Error(
					'wpm_pcf_import_groups',
					sprintf(
						/* translators: %d: position of the group in the file, starting at 1. */
						__( 'Group %d in the file is not valid.', 'wpmelon-product-customization-fields' ),
						$index + 1
					),
					[ 'status' => 400 ]
				);
			}
		}
		return null;
	}

	/**
	 * What an import would create, with the warnings for each group. Saves nothing.
	 *
	 * @param mixed $data  Decoded file.
	 * @param int   $bytes Size of the request body.
	 * @return array<int, array{group: Group, warnings: array<int, array{code: string, message: string}>}>|\WP_Error
	 */
	public function plan( $data, int $bytes ) {
		$error = $this->check( $data, $bytes );
		if ( null !== $error ) {
			return $error;
		}

		$menu_order = $this->repository->next_menu_order();
		$plan       = [];
		foreach ( $data['groups'] as $index => $raw ) {
			$plan[] = $this->plan_group( $raw, $menu_order + $index );
		}
		return $plan;
	}

	/**
	 * Imports the file.
	 *
	 * @param mixed $data  Decoded file.
	 * @param int   $bytes Size of the request body.
	 * @return array<int, array{group: Group, warnings: array<int, array{code: string, message: string}>}>|\WP_Error
	 *         The plan, each group as saved.
	 */
	public function import( $data, int $bytes ) {
		$plan = $this->plan( $data, $bytes );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$created = [];
		try {
			foreach ( $plan as $i => $entry ) {
				$plan[ $i ]['group'] = $this->repository->save( $entry['group'] );
				$created[]           = $plan[ $i ]['group']->id;
			}
		} catch ( \RuntimeException $e ) {
			foreach ( $created as $id ) {
				$this->repository->delete( $id );
			}
			return new \WP_Error(
				'wpm_pcf_import_failed',
				/* translators: %s: error message from WordPress. */
				sprintf( __( 'Nothing was imported: %s', 'wpmelon-product-customization-fields' ), $e->getMessage() ),
				[ 'status' => 500 ]
			);
		}
		return $plan;
	}

	/**
	 * One group: sanitized like an admin save, disabled, with its warnings.
	 *
	 * @param array<string, mixed> $raw        Group from the file.
	 * @param int                  $menu_order Position after the existing groups.
	 * @return array{group: Group, warnings: array<int, array{code: string, message: string}>}
	 */
	private function plan_group( array $raw, int $menu_order ): array {
		$entry    = $this->prepare( $raw, $menu_order );
		$group    = $entry['group'];
		$warnings = $entry['warnings'];

		$owner = '' === $group->uid ? null : $this->repository->uid_owner( $group->uid );
		$found = null === $owner ? null : $this->repository->find( $owner );
		if ( null !== $found ) {
			$warnings[] = $this->warning(
				'uid_exists',
				/* translators: %s: name of the group already on this site. */
				sprintf( __( 'Already on this site as “%s”. It is imported as a copy.', 'wpmelon-product-customization-fields' ), $found->title )
			);
		}

		return [
			'group'    => $group,
			'warnings' => $warnings,
		];
	}

	/**
	 * A group of the file, sanitized like an admin save and disabled, with its
	 * warnings; whether its uid is already here is not checked. Assignment ids
	 * go through `$matcher`: the id to use here, or null when it isn't found
	 * (dropped and listed in `unmatched`, include and exclude together).
	 *
	 * @param array<string, mixed> $raw        Group from the file.
	 * @param int                  $menu_order Position.
	 * @param callable|null        $matcher    `fn( string $kind, int $id, array $ref ): ?int`: the kind of list (`products`, `categories`, `tags`), the file's id and its ref => the id here. Default: the same id when it matches_here().
	 * @return array{group: Group, warnings: array<int, array{code: string, message: string}>, unmatched: array<string, array<int, array{id: int, ref: array<string, mixed>}>>}
	 */
	public function prepare( array $raw, int $menu_order, ?callable $matcher = null ): array {
		$fields     = $this->sanitizer->sanitize_fields( $raw['fields'] ?? [] );
		$assignment = $this->sanitizer->sanitize_assignment( $raw['assignment'] ?? null );
		$refs       = is_array( $raw['refs'] ?? null ) ? $raw['refs'] : [];
		$uid        = is_string( $raw['uid'] ?? null ) ? $raw['uid'] : '';
		$matcher    = $matcher ?? fn( string $kind, int $id, array $ref ): ?int => $this->matches_here( $kind, $id, $ref ) ? $id : null;

		$warnings = $this->sanitizer_warnings( is_array( $raw['fields'] ?? null ) ? $raw['fields'] : [], $fields );

		[ $assignment, $dropped, $scope_changed, $unmatched ] = $this->check_assignment( $assignment, $refs, $matcher );
		foreach ( $dropped as $list => $count ) {
			if ( $count > 0 ) {
				$warnings[] = $this->warning( 'assignment_' . $list, $this->not_found_message( $list, $count ) );
			}
		}
		if ( $scope_changed ) {
			$warnings[] = $this->warning(
				'scope_none',
				__( 'Where it appears was changed to “Only where attached”: none of its products, categories or tags were found on this site.', 'wpmelon-product-customization-fields' )
			);
		}

		$group = new Group( 0, $this->sanitizer->sanitize_title( $raw['title'] ?? '' ), false, $menu_order, $fields, $assignment, $uid );

		$invalid = $this->sanitizer->validate_fields( $fields );
		if ( null !== $invalid ) {
			$warnings[] = $this->warning(
				'invalid_fields',
				/* translators: %s: what is wrong, e.g. "“Glass cut to size”: Unknown function “sqrt”." */
				sprintf( __( '%s Kept, but the group stays paused until it is fixed.', 'wpmelon-product-customization-fields' ), $invalid->get_error_message() )
			);
		}

		$pro = $this->pro_warning( $group );
		if ( null !== $pro ) {
			$warnings[] = $pro;
		}

		return [
			'group'     => $group,
			'warnings'  => $warnings,
			'unmatched' => $unmatched,
		];
	}

	/**
	 * Keeps the ids `$matcher` finds here (by default: the same id, when its
	 * SKU, else slug, matches the file's ref for products; its slug for terms).
	 * A `rules` group without any include left becomes `none`.
	 *
	 * @param array<string, mixed> $assignment Sanitized assignment.
	 * @param array<string, mixed> $refs       The file's refs.
	 * @param callable             $matcher    Finds the id here (see prepare()).
	 * @return array{0: array<string, mixed>, 1: array<string, int>, 2: bool, 3: array<string, array<int, array{id: int, ref: array<string, mixed>}>>}
	 *         Assignment, ids dropped per list, scope changed, the ids not found.
	 */
	private function check_assignment( array $assignment, array $refs, callable $matcher ): array {
		$dropped   = array_fill_keys( array_keys( self::LISTS ), 0 );
		$unmatched = array_fill_keys( array_keys( self::LISTS ), [] );
		foreach ( [ 'include', 'exclude' ] as $side ) {
			foreach ( array_keys( self::LISTS ) as $list ) {
				$list_refs = is_array( $refs[ $list ] ?? null ) ? $refs[ $list ] : [];
				$kept      = [];
				foreach ( $assignment[ $side ][ $list ] as $id ) {
					$ref   = $list_refs[ $id ] ?? null;
					$local = is_array( $ref ) ? $matcher( $list, $id, $ref ) : null;
					if ( is_int( $local ) && $local > 0 ) {
						$kept[] = $local;
						continue;
					}
					++$dropped[ $list ];
					$unmatched[ $list ][ $id ] = [
						'id'  => $id,
						'ref' => is_array( $ref ) ? $ref : [],
					];
				}
				// Two ids of the file may name the same product here.
				$assignment[ $side ][ $list ] = array_values( array_unique( $kept ) );
			}
		}

		$scope_changed = false;
		if ( 'rules' === $assignment['scope'] && [] === array_merge( ...array_values( $assignment['include'] ) ) ) {
			$assignment['scope'] = 'none';
			$scope_changed       = true;
		}
		return [ $assignment, $dropped, $scope_changed, array_map( 'array_values', $unmatched ) ];
	}

	/**
	 * Whether an id of the file names the same product or term here: it
	 * exists (a product not in the trash) and its SKU, else slug, matches the
	 * ref for products; its slug for terms.
	 *
	 * @param string               $kind `products`, `categories` or `tags`.
	 * @param int                  $id   Product or term id.
	 * @param array<string, mixed> $ref  Its ref in the file.
	 */
	public function matches_here( string $kind, int $id, array $ref ): bool {
		if ( ! array_key_exists( $kind, self::LISTS ) ) {
			return false;
		}
		$taxonomy = self::LISTS[ $kind ];
		$slug     = is_scalar( $ref['slug'] ?? null ) ? (string) $ref['slug'] : '';

		if ( null !== $taxonomy ) {
			$term = get_term( $id, $taxonomy );
			return '' !== $slug && $term instanceof \WP_Term && $term->slug === $slug;
		}

		$product = wc_get_product( $id );
		if ( ! $product instanceof \WC_Product || 'trash' === $product->get_status() ) {
			return false;
		}
		$sku = is_scalar( $ref['sku'] ?? null ) ? (string) $ref['sku'] : '';
		if ( '' !== $sku ) {
			return $product->get_sku( 'edit' ) === $sku;
		}
		return '' !== $slug && $product->get_slug( 'edit' ) === $slug;
	}

	/**
	 * Fields, choices and condition rules the sanitizer dropped. The raw list is
	 * walked the way the sanitizer walks it, so position i matches clean field i.
	 *
	 * @param array<int|string, mixed>         $raw_fields Fields from the file.
	 * @param array<int, array<string, mixed>> $fields     Sanitized fields.
	 * @return array<int, array{code: string, message: string}>
	 */
	private function sanitizer_warnings( array $raw_fields, array $fields ): array {
		$walked = array_values(
			array_filter(
				array_slice( array_values( $raw_fields ), 0, Schema_Sanitizer::MAX_FIELDS ),
				'is_array'
			)
		);

		$options = 0;
		$rules   = 0;
		foreach ( $fields as $i => $field ) {
			$raw  = $walked[ $i ] ?? [];
			$type = $this->types->get( (string) $field['type'] );
			if ( ! $type instanceof Content_Element && ( $type ? $type->is_choice() : is_array( $raw['options'] ?? null ) ) ) {
				$options += max( 0, ( is_array( $raw['options'] ?? null ) ? count( $raw['options'] ) : 0 ) - count( $field['options'] ) );
			}
			$raw_rules = is_array( $raw['conditions']['rules'] ?? null ) ? count( $raw['conditions']['rules'] ) : 0;
			$rules    += max( 0, $raw_rules - count( $field['conditions']['rules'] ?? [] ) );
		}

		$warnings = [];
		$dropped  = count( $raw_fields ) - count( $fields );
		if ( $dropped > 0 ) {
			$warnings[] = $this->warning(
				'fields_dropped',
				sprintf(
					/* translators: 1: number of fields, 2: maximum number of fields in a group. */
					_n( '%1$d field was dropped: it was not valid, or the group had more than %2$d fields.', '%1$d fields were dropped: they were not valid, or the group had more than %2$d fields.', $dropped, 'wpmelon-product-customization-fields' ),
					$dropped,
					Schema_Sanitizer::MAX_FIELDS
				)
			);
		}
		if ( $options > 0 ) {
			$warnings[] = $this->warning(
				'options_dropped',
				sprintf(
					/* translators: 1: number of choices, 2: maximum number of choices in a field. */
					_n( '%1$d choice was dropped: it was not valid, or the field had more than %2$d choices.', '%1$d choices were dropped: they were not valid, or a field had more than %2$d choices.', $options, 'wpmelon-product-customization-fields' ),
					$options,
					Schema_Sanitizer::MAX_OPTIONS
				)
			);
		}
		if ( $rules > 0 ) {
			$warnings[] = $this->warning(
				'rules_dropped',
				sprintf(
					/* translators: %d: number of condition rules. */
					_n( '%d condition rule was dropped: a rule can only check a field above it, and not a heading or paragraph.', '%d condition rules were dropped: a rule can only check a field above it, and not a heading or paragraph.', $rules, 'wpmelon-product-customization-fields' ),
					$rules
				)
			);
		}
		return $warnings;
	}

	/**
	 * Field types, price types and operators this install doesn't know. They
	 * are kept; the paused and skipped rules of Selection_Resolver apply.
	 *
	 * @param Group $group Sanitized group.
	 * @return array{code: string, message: string}|null
	 */
	private function pro_warning( Group $group ): ?array {
		$names  = [];
		$paused = false;
		foreach ( $this->resolver->unsupported_reasons( $group ) as $reason ) {
			[ $kind, $name ] = array_pad( explode( ':', $reason, 2 ), 2, '' );
			// A field that needs fixing is reported by plan_group() instead.
			if ( 'invalid_field' === $kind ) {
				continue;
			}
			$label = ucfirst( str_replace( '_', ' ', $name ) );
			if ( 'price_type' === $kind ) {
				/* translators: %s: name of a price type, e.g. "Formula". */
				$names[ $reason ] = sprintf( __( '%s price', 'wpmelon-product-customization-fields' ), $label );
			} elseif ( 'field_type' === $kind ) {
				// A required or priced field of an unknown type: named like the skipped ones below.
				$names[ $reason ] = $label;
			} elseif ( 'assignment' === $kind ) {
				$names[ $reason ] = __( 'Customer roles', 'wpmelon-product-customization-fields' );
			} else {
				/* translators: %s: name of a condition operator, e.g. "Contains". */
				$names[ $reason ] = sprintf( __( '“%s” condition', 'wpmelon-product-customization-fields' ), $label );
			}
			$paused = true;
		}
		$images = false;
		foreach ( $group->fields as $field ) {
			$type = (string) $field['type'];
			if ( ! $this->types->has( $type ) ) {
				$names[ 'field_type:' . $type ] = ucfirst( str_replace( '_', ' ', $type ) );
				foreach ( (array) ( $field['options'] ?? [] ) as $option ) {
					$images = $images || ( is_array( $option ) && ! empty( $option['image_id'] ) );
				}
			}
		}
		if ( [] === $names ) {
			return null;
		}

		$list = implode( ', ', $names );
		if ( $paused ) {
			/* translators: %s: comma-separated list of features, e.g. "Formula price, Image swatch". */
			$message = sprintf( __( 'Uses Pro features: %s. Kept, but the group stays paused until Pro is active.', 'wpmelon-product-customization-fields' ), $list );
		} else {
			/* translators: %s: comma-separated list of field types, e.g. "Image swatch". */
			$message = sprintf( __( 'Uses Pro features: %s. Kept, but those fields are skipped until Pro is active.', 'wpmelon-product-customization-fields' ), $list );
		}
		if ( $images ) {
			$message .= ' ' . __( 'Images are linked by their ID on the site they came from, so they may not match here.', 'wpmelon-product-customization-fields' );
		}
		return $this->warning( 'pro_features', $message );
	}

	/**
	 * "2 products not found on this site …".
	 *
	 * @param string $kind  products, categories or tags.
	 * @param int    $count Ids dropped.
	 */
	private function not_found_message( string $kind, int $count ): string {
		switch ( $kind ) {
			case 'categories':
				/* translators: %d: number of categories. */
				$text = _n( '%d category not found on this site, so it was removed from where the group appears.', '%d categories not found on this site, so they were removed from where the group appears.', $count, 'wpmelon-product-customization-fields' );
				break;
			case 'tags':
				/* translators: %d: number of tags. */
				$text = _n( '%d tag not found on this site, so it was removed from where the group appears.', '%d tags not found on this site, so they were removed from where the group appears.', $count, 'wpmelon-product-customization-fields' );
				break;
			default:
				/* translators: %d: number of products. */
				$text = _n( '%d product not found on this site, so it was removed from where the group appears.', '%d products not found on this site, so they were removed from where the group appears.', $count, 'wpmelon-product-customization-fields' );
		}
		return sprintf( $text, $count );
	}

	/**
	 * Warning entry.
	 *
	 * @param string $code    Machine-readable code.
	 * @param string $message Message for the merchant.
	 * @return array{code: string, message: string}
	 */
	private function warning( string $code, string $message ): array {
		return [
			'code'    => $code,
			'message' => $message,
		];
	}
}
