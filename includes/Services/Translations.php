<?php
/**
 * WPML and Polylang: option strings and translated products and terms.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Fields\Abstract_Field_Type;
use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Group_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * The one adapter between option groups and a translation plugin.
 *
 * - Customer-facing strings (field labels, descriptions, placeholders, choice
 *   labels, heading and paragraph text) are registered under stable names
 *   built from group, field and option ids, in the context "WPMelon Product Customization Fields".
 *   WPML stores registrations: they are made when a group is saved, and
 *   removed with the field, option or group. Polylang keeps them for one
 *   request only: they are made when its Strings screen loads. Both screens
 *   also register every group, which catches groups saved before the plugin
 *   was active.
 * - translate() returns a copy of a group with those strings in the current
 *   language. Only the storefront reads translated groups; the admin always
 *   reads and edits the originals.
 * - translation_ids() expands a product, category or tag id to the ids of its
 *   translations, so assignment treats a product and its translations as one.
 * - default_language_query() lists products in the default language only, and
 *   default_language_terms() terms.
 * - default_language_slugs() and default_language_slug() map term slugs in any
 *   language to the default language's (rules on product attributes compare
 *   the default-language slug, so they match on every translation).
 *
 * Without WPML or Polylang every method returns at once: no filter runs and
 * groups come back unchanged.
 */
class Translations {

	public const CONTEXT  = 'WPMelon Product Customization Fields';
	public const WPML     = 'wpml';
	public const POLYLANG = 'polylang';

	/**
	 * Translatable field keys. A paragraph's label only names it in the admin.
	 */
	private const FIELD_KEYS = [ 'label', 'description', 'placeholder' ];

	/**
	 * End of the screen id of each plugin's string list. WPML's menu slug is a
	 * file path, so its screen id is that path without ".php".
	 */
	private const STRING_SCREENS = [
		self::POLYLANG => '_page_mlang_strings',
		self::WPML     => 'wpml-string-translation/menu/string-translation',
	];

	/**
	 * Group storage.
	 *
	 * @var Group_Repository
	 */
	private Group_Repository $repository;

	/**
	 * Detected plugin, kept once init has run (a theme may filter it).
	 *
	 * @var string|null
	 */
	private ?string $plugin = null;

	/**
	 * Request-local memo of translated groups, keyed by language and group id.
	 *
	 * @var array<string, Group>
	 */
	private array $groups = [];

	/**
	 * Request-local memo of translation id sets, keyed by type and id.
	 *
	 * @var array<string, int[]>
	 */
	private array $ids = [];

	/**
	 * Request-local memo of default-language slugs, keyed by taxonomy and term id.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $slugs = [];

	/**
	 * Request-local memo of WPML's language codes.
	 *
	 * @var string[]|null
	 */
	private ?array $languages = null;

	/**
	 * Constructor.
	 *
	 * @param Group_Repository $repository Group storage.
	 */
	public function __construct( Group_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Registers hooks. Each callback returns at once without a translation plugin.
	 */
	public function register(): void {
		add_action( 'wpm_pcf_group_saved', [ $this, 'register_strings' ], 10, 2 );
		add_action( 'wpm_pcf_group_deleted', [ $this, 'unregister_strings' ] );
		add_action( 'current_screen', [ $this, 'register_on_strings_screen' ] );
	}

	/**
	 * The active translation plugin: `wpml`, `polylang` or '' (none). Polylang
	 * is checked first because it also answers some WPML hooks.
	 */
	public function plugin(): string {
		if ( null !== $this->plugin ) {
			return $this->plugin;
		}

		$detected = '';
		if ( function_exists( 'pll_register_string' ) && function_exists( 'pll__' ) ) {
			$detected = self::POLYLANG;
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$detected = self::WPML;
		}

		/**
		 * Filters the translation plugin option strings and assignment work with.
		 *
		 * @param string $plugin `wpml`, `polylang`, or '' to turn the integration off.
		 */
		$plugin = apply_filters( 'wpm_pcf_translation_plugin', $detected );
		$plugin = in_array( $plugin, [ self::WPML, self::POLYLANG ], true ) ? $plugin : '';

		if ( did_action( 'init' ) ) {
			$this->plugin = $plugin;
		}
		return $plugin;
	}

	/**
	 * Customer-facing strings of a group: stable name => original text. Empty
	 * strings are left out.
	 *
	 * @param Group $group Group.
	 * @return array<string, string>
	 */
	public static function strings( Group $group ): array {
		$strings = [];
		self::map_strings(
			$group,
			static function ( string $name, string $text ) use ( &$strings ): string {
				$strings[ $name ] = $text;
				return $text;
			}
		);
		return $strings;
	}

	/**
	 * WPML: registers a saved group's strings and removes those its previous
	 * version had and it no longer has (deleted fields and options, emptied
	 * texts). A string whose text changed keeps its name; WPML marks its
	 * translations as needing an update.
	 *
	 * @param Group      $group    Saved group.
	 * @param Group|null $previous The group before this save, null for a new group.
	 */
	public function register_strings( Group $group, ?Group $previous = null ): void {
		$this->reset(); // Translated copies of the old version are stale.
		if ( self::WPML !== $this->plugin() ) {
			return;
		}
		$strings = self::strings( $group );
		foreach ( $strings as $name => $text ) {
			do_action( 'wpml_register_single_string', self::CONTEXT, $name, $text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		}
		if ( null !== $previous ) {
			$this->unregister_names( array_keys( array_diff_key( self::strings( $previous ), $strings ) ) );
		}
	}

	/**
	 * WPML: removes a deleted group's strings and their translations.
	 *
	 * @param Group $group Deleted group.
	 */
	public function unregister_strings( Group $group ): void {
		$this->reset();
		if ( self::WPML !== $this->plugin() ) {
			return;
		}
		$this->unregister_names( array_keys( self::strings( $group ) ) );
	}

	/**
	 * Registers every group's strings when the plugin's string list loads.
	 * Polylang lists only the strings registered during that request; for WPML
	 * this catches groups saved before it was active.
	 *
	 * @param \WP_Screen $screen Current admin screen.
	 */
	public function register_on_strings_screen( $screen ): void {
		$plugin = $this->plugin();
		if ( '' === $plugin || ! $screen instanceof \WP_Screen || ! str_ends_with( (string) $screen->id, self::STRING_SCREENS[ $plugin ] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		foreach ( $this->repository->all() as $group ) {
			foreach ( self::strings( $group ) as $name => $text ) {
				if ( self::POLYLANG === $plugin ) {
					pll_register_string( $name, $text, self::CONTEXT, str_ends_with( $name, '-description' ) );
				} else {
					do_action( 'wpml_register_single_string', self::CONTEXT, $name, $text ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
				}
			}
		}
	}

	/**
	 * A copy of the group with its strings in the current language. Each
	 * translation is sanitized like the original it replaces; an empty one
	 * falls back to the original.
	 *
	 * @param Group $group Group as stored.
	 */
	public function translate( Group $group ): Group {
		$plugin = $this->plugin();
		if ( '' === $plugin ) {
			return $group;
		}

		$key = $this->language() . '|' . $group->id;
		if ( ! isset( $this->groups[ $key ] ) ) {
			$fields               = self::map_strings(
				$group,
				fn( string $name, string $text ): string => $this->translate_string( $plugin, $name, $text )
			);
			$this->groups[ $key ] = new Group( $group->id, $group->title, $group->enabled, $group->menu_order, $fields, $group->assignment );
		}
		return $this->groups[ $key ];
	}

	/**
	 * The id and the ids of its translations, in every language.
	 *
	 * @param int    $id   Product or term id.
	 * @param string $type `product`, or the term's taxonomy (`product_cat`, `product_tag`, `pa_colour`).
	 * @return int[]
	 */
	public function translation_ids( int $id, string $type ): array {
		$plugin = $this->plugin();
		if ( '' === $plugin || $id <= 0 ) {
			return [ $id ];
		}

		$key = $type . '|' . $id;
		if ( isset( $this->ids[ $key ] ) ) {
			return $this->ids[ $key ];
		}

		if ( self::POLYLANG === $plugin ) {
			$found = 'product' === $type ? pll_get_post_translations( $id ) : pll_get_term_translations( $id );
		} else {
			$found = [];
			foreach ( $this->wpml_languages() as $language ) {
				$found[] = apply_filters( 'wpml_object_id', $id, $type, false, $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			}
		}

		$ids = [ $id ];
		foreach ( (array) $found as $other ) {
			if ( is_numeric( $other ) && (int) $other > 0 ) {
				$ids[] = (int) $other;
			}
		}

		$this->ids[ $key ] = array_values( array_unique( $ids ) );
		return $this->ids[ $key ];
	}

	/**
	 * The id of the default-language translation of a product or term: the
	 * one the catalog overview lists and an import matches. The id itself
	 * without a plugin, or when it has no translation in that language.
	 *
	 * @param int    $id   Product or term id.
	 * @param string $type `product`, `product_cat` or `product_tag`.
	 */
	public function default_language_id( int $id, string $type ): int {
		$found = $this->find_default_id( $id, $type );
		return $found > 0 ? $found : $id;
	}

	/**
	 * Slugs of terms and of their translations, mapped to the slug of the
	 * term's default-language translation: slug => default-language slug,
	 * only where the two differ. Every translation's slug is a key, not only
	 * the given term's, because WPML's "Adjust IDs" makes get_term() hand back
	 * the current language's translation (WooCommerce then reads `rot` for a
	 * French product in a German request). A term with no default-language
	 * translation maps nothing. Empty without a plugin, with no term read.
	 *
	 * @param int[]  $term_ids Term ids.
	 * @param string $taxonomy Their taxonomy.
	 * @return array<string, string>
	 */
	public function default_language_slugs( array $term_ids, string $taxonomy ): array {
		$plugin = $this->plugin();
		if ( '' === $plugin ) {
			return [];
		}

		$own = static fn(): bool => true;
		if ( self::WPML === $plugin ) {
			// Each id reads its own term, not the current language's translation.
			add_filter( 'wpml_disable_term_adjust_id', $own, PHP_INT_MAX ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		}
		try {
			$slugs    = [];
			$defaults = [];
			foreach ( $term_ids as $id ) {
				$id = (int) $id;
				if ( $id <= 0 ) {
					continue;
				}
				$key = $taxonomy . '|' . $id;
				if ( ! isset( $this->slugs[ $key ] ) ) {
					$this->slugs[ $key ] = [ '' => '' ];
					$default_id          = $this->find_default_id( $id, $taxonomy );
					$default             = $default_id > 0 ? self::term_slug( $default_id, $taxonomy ) : '';
					if ( '' !== $default ) {
						$this->slugs[ $key ] = [ '' => $default ];
						foreach ( $this->translation_ids( $id, $taxonomy ) as $other ) {
							$slug = self::term_slug( $other, $taxonomy );
							if ( '' !== $slug && $slug !== $default ) {
								$this->slugs[ $key ][ $slug ] = $default;
							}
						}
					}
				}
				// Key '' keeps the term's default-language slug.
				$defaults[ $this->slugs[ $key ][''] ] = true;
				$slugs                               += $this->slugs[ $key ];
			}
			// A slug that is itself a default-language slug of one of the terms is never mapped
			// (two languages can share a slug: Polylang Pro, or "rose" in English and French).
			return array_diff_key( $slugs, $defaults, [ '' => true ] );
		} finally {
			if ( self::WPML === $plugin ) {
				remove_filter( 'wpml_disable_term_adjust_id', $own, PHP_INT_MAX ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			}
		}
	}

	/**
	 * The default-language slug of a term given by its slug in any language
	 * (a rule value picked in another language). The slug itself without a
	 * plugin, when a default-language term has it, for an unknown slug, or a
	 * term with no default-language translation.
	 *
	 * @param string $slug     Term slug.
	 * @param string $taxonomy Taxonomy.
	 */
	public function default_language_slug( string $slug, string $taxonomy ): string {
		if ( '' === $slug || '' === $this->plugin() ) {
			return $slug;
		}
		$args = [
			'taxonomy'   => $taxonomy,
			'slug'       => $slug,
			'hide_empty' => false,
			'number'     => 1,
		];
		// A default-language term with this slug wins: the value is already right.
		if ( [] !== $this->terms_in( $this->default_language(), $args ) ) {
			return $slug;
		}
		$terms = $this->terms_in( '', $args );
		$term  = $terms[0] ?? null;
		if ( ! $term instanceof \WP_Term ) {
			return $slug;
		}
		return $this->default_language_slugs( [ $term->term_id ], $taxonomy )[ $term->slug ] ?? $term->slug;
	}

	/**
	 * Current language code ('' without a plugin, or when none is set).
	 */
	public function language(): string {
		$plugin = $this->plugin();
		if ( self::POLYLANG === $plugin ) {
			$language = pll_current_language();
		} elseif ( self::WPML === $plugin ) {
			$language = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		} else {
			return '';
		}
		return is_string( $language ) ? $language : '';
	}

	/**
	 * Default language code ('' without a plugin).
	 */
	public function default_language(): string {
		$plugin = $this->plugin();
		if ( self::POLYLANG === $plugin ) {
			$language = pll_default_language();
		} elseif ( self::WPML === $plugin ) {
			$language = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		} else {
			return '';
		}
		return is_string( $language ) ? $language : '';
	}

	/**
	 * Runs a product query limited to the default language, so a product and
	 * its translations are listed once (catalog overview). WPML filters
	 * queries by its current language: it is switched to the default for the
	 * query, then back. Polylang reads the `lang` query var. Without a plugin
	 * the query runs as given.
	 *
	 * @param array<string, mixed> $args WP_Query arguments.
	 */
	public function default_language_query( array $args ): \WP_Query {
		$plugin  = $this->plugin();
		$default = '' === $plugin ? '' : $this->default_language();
		if ( '' === $default ) {
			return new \WP_Query( $args );
		}
		if ( self::POLYLANG === $plugin ) {
			$args['lang'] = $default;
			return new \WP_Query( $args );
		}

		$current = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		do_action( 'wpml_switch_language', $default ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		try {
			return new \WP_Query( $args );
		} finally {
			// Null restores the language WPML had before the first switch.
			do_action( 'wpml_switch_language', is_string( $current ) && '' !== $current ? $current : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		}
	}

	/**
	 * Terms from get_terms() limited to the default language, so the editor offers each
	 * term once, in the language rules are written in. Without a plugin the
	 * query runs as given.
	 *
	 * @param array<string, mixed> $args get_terms() arguments.
	 * @return \WP_Term[]
	 */
	public function default_language_terms( array $args ): array {
		return $this->terms_in( '' === $this->plugin() ? '' : $this->default_language(), $args );
	}

	/**
	 * Forgets the memos (tests, or after groups change mid-request).
	 */
	public function reset(): void {
		$this->plugin    = null;
		$this->groups    = [];
		$this->ids       = [];
		$this->slugs     = [];
		$this->languages = null;
	}

	/**
	 * The default-language translation's id, or 0 when there is none.
	 *
	 * @param int    $id   Product or term id.
	 * @param string $type `product`, or the term's taxonomy.
	 */
	private function find_default_id( int $id, string $type ): int {
		$plugin  = $this->plugin();
		$default = '' === $plugin || $id <= 0 ? '' : $this->default_language();
		if ( '' === $default ) {
			return 0;
		}

		if ( self::POLYLANG === $plugin ) {
			$set   = 'product' === $type ? pll_get_post_translations( $id ) : pll_get_term_translations( $id );
			$found = is_array( $set ) ? ( $set[ $default ] ?? null ) : null;
		} else {
			$found = apply_filters( 'wpml_object_id', $id, $type, false, $default ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		}
		return is_numeric( $found ) && (int) $found > 0 ? (int) $found : 0;
	}

	/**
	 * Terms from get_terms() in one language ('' = every language when a plugin is active,
	 * or no plugin). Polylang reads the `lang` argument; WPML filters term
	 * queries by its current language, so it is switched for the query, then back.
	 *
	 * @param string               $language Language code, or '' for all.
	 * @param array<string, mixed> $args     get_terms() arguments.
	 * @return \WP_Term[]
	 */
	private function terms_in( string $language, array $args ): array {
		$plugin = $this->plugin();
		if ( self::POLYLANG === $plugin ) {
			$args['lang'] = $language;
		}
		if ( self::WPML === $plugin ) {
			$current = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			do_action( 'wpml_switch_language', '' === $language ? 'all' : $language ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		}
		try {
			$terms = get_terms( $args );
		} finally {
			if ( self::WPML === $plugin ) {
				// Null restores the language WPML had before the first switch.
				do_action( 'wpml_switch_language', isset( $current ) && is_string( $current ) && '' !== $current ? $current : null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			}
		}
		return is_array( $terms ) ? array_values( array_filter( $terms, static fn( $term ): bool => $term instanceof \WP_Term ) ) : [];
	}

	/**
	 * A term's slug, '' when it doesn't exist.
	 *
	 * @param int    $id       Term id.
	 * @param string $taxonomy Taxonomy.
	 */
	private static function term_slug( int $id, string $taxonomy ): string {
		$term = get_term( $id, $taxonomy );
		return $term instanceof \WP_Term ? (string) $term->slug : '';
	}

	/**
	 * Walks a group's translatable strings and returns its fields with each
	 * replaced by `$map( $name, $text )`.
	 *
	 * Names: `group-{group}-field-{field}-{label|description|placeholder}` and
	 * `group-{group}-field-{field}-option-{option}-label`.
	 *
	 * @param Group                            $group Group.
	 * @param callable(string, string): string $map   Replacement for one string.
	 * @return array<int, array<string, mixed>>
	 */
	private static function map_strings( Group $group, callable $map ): array {
		$fields = $group->fields;
		foreach ( $fields as &$field ) {
			if ( ! is_array( $field ) || ! is_scalar( $field['id'] ?? null ) ) {
				continue;
			}
			$prefix = sprintf( 'group-%d-field-%s-', $group->id, (string) $field['id'] );

			foreach ( self::FIELD_KEYS as $key ) {
				if ( 'label' === $key && 'paragraph' === ( $field['type'] ?? '' ) ) {
					continue;
				}
				if ( is_string( $field[ $key ] ?? null ) && '' !== trim( $field[ $key ] ) ) {
					$field[ $key ] = $map( $prefix . $key, $field[ $key ] );
				}
			}

			if ( ! is_array( $field['options'] ?? null ) ) {
				continue;
			}
			foreach ( $field['options'] as &$option ) {
				if ( is_array( $option ) && is_scalar( $option['id'] ?? null ) && is_string( $option['label'] ?? null ) && '' !== trim( $option['label'] ) ) {
					$option['label'] = $map( $prefix . 'option-' . (string) $option['id'] . '-label', $option['label'] );
				}
			}
			unset( $option );
		}
		unset( $field );
		return $fields;
	}

	/**
	 * One string in the current language, sanitized like its original.
	 *
	 * @param string $plugin Active plugin.
	 * @param string $name   Stable name.
	 * @param string $text   Original text.
	 */
	private function translate_string( string $plugin, string $name, string $text ): string {
		$translated = self::POLYLANG === $plugin
			? pll__( $text )
			: apply_filters( 'wpml_translate_single_string', $text, self::CONTEXT, $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.

		if ( ! is_string( $translated ) || $translated === $text ) {
			return $text;
		}
		$translated = str_ends_with( $name, '-description' ) ? Abstract_Field_Type::sanitize_lines( $translated ) : Abstract_Field_Type::sanitize_line( $translated );
		return '' === trim( $translated ) ? $text : $translated;
	}

	/**
	 * WPML: removes strings by name, with their translations.
	 *
	 * @param string[] $names String names.
	 */
	private function unregister_names( array $names ): void {
		if ( ! function_exists( 'icl_unregister_string' ) ) {
			return;
		}
		foreach ( $names as $name ) {
			icl_unregister_string( self::CONTEXT, $name );
		}
	}

	/**
	 * WPML's active language codes.
	 *
	 * @return string[]
	 */
	private function wpml_languages(): array {
		if ( null === $this->languages ) {
			$languages       = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			$this->languages = is_array( $languages ) ? array_map( 'strval', array_keys( $languages ) ) : [];
		}
		return $this->languages;
	}
}
