<?php
/**
 * Option group value object.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Model;

defined( 'ABSPATH' ) || exit;

/**
 * One option group: a titled, ordered list of fields plus assignment rules.
 *
 * Fields are kept as sanitized schema arrays (see Schema_Sanitizer), not as
 * objects: the schema is the contract shared with the admin app, the storefront
 * runtime and Pro.
 */
final class Group {

	public const SCHEMA_VERSION = 1;

	/**
	 * Post ID (0 for an unsaved group).
	 *
	 * @var int
	 */
	public int $id;

	/**
	 * Group name (admin-facing).
	 *
	 * @var string
	 */
	public string $title;

	/**
	 * Enabled groups render on the storefront; disabled ones never do.
	 *
	 * @var bool
	 */
	public bool $enabled;

	/**
	 * Sort position among groups.
	 *
	 * @var int
	 */
	public int $menu_order;

	/**
	 * Sanitized field schemas, in display order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $fields;

	/**
	 * Sanitized assignment rules: scope + include/exclude lists, and `roles`
	 * (`{ mode, list }`, only when saved) for who sees the group.
	 *
	 * @var array<string, mixed>
	 */
	public array $assignment;

	/**
	 * Stable id that follows the group across sites (`g_` + random id); empty
	 * until the repository saves the group. Never reused by two groups of a site.
	 *
	 * @var string
	 */
	public string $uid;

	/**
	 * Constructor.
	 *
	 * @param int                              $id         Post ID.
	 * @param string                           $title      Group name.
	 * @param bool                             $enabled    Enabled flag.
	 * @param int                              $menu_order Sort position.
	 * @param array<int, array<string, mixed>> $fields     Field schemas.
	 * @param array<string, mixed>             $assignment Assignment rules.
	 * @param string                           $uid        Stable cross-site id ('' for a new one).
	 */
	public function __construct( int $id, string $title, bool $enabled, int $menu_order, array $fields, array $assignment, string $uid = '' ) {
		$this->id         = $id;
		$this->title      = $title;
		$this->enabled    = $enabled;
		$this->menu_order = $menu_order;
		$this->fields     = $fields;
		$this->assignment = $assignment;
		$this->uid        = $uid;
	}

	/**
	 * The group's customer role rule, `{ mode: include|exclude, list: string[] }`
	 * (`@guest` stands for shoppers who aren't logged in), or null when everyone
	 * sees the group (no rule, or mode `all`). Pro enforces it
	 * (`wpm_pcf_role_check`); without Pro a group with one is paused.
	 *
	 * @return array{mode: string, list: string[]}|null
	 */
	public function role_rule(): ?array {
		$roles = $this->assignment['roles'] ?? null;
		if ( ! is_array( $roles ) || ! in_array( $roles['mode'] ?? 'all', [ 'include', 'exclude' ], true ) ) {
			return null;
		}
		return [
			'mode' => (string) $roles['mode'],
			'list' => array_values( array_filter( (array) ( $roles['list'] ?? [] ), 'is_string' ) ),
		];
	}

	/**
	 * Default assignment for a new group: applies nowhere until attached on a product
	 * or given a scope.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_assignment(): array {
		return [
			'scope'   => 'none',
			'include' => [
				'products'   => [],
				'categories' => [],
				'tags'       => [],
			],
			'exclude' => [ // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- assignment schema key, not a query argument.
				'products'   => [],
				'categories' => [],
				'tags'       => [],
			],
		];
	}

	/**
	 * Finds a field by id.
	 *
	 * @param string $field_id Field id.
	 * @return array<string, mixed>|null
	 */
	public function field( string $field_id ): ?array {
		foreach ( $this->fields as $field ) {
			if ( $field['id'] === $field_id ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * Array form used by the REST API and the object cache.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return [
			'id'             => $this->id,
			'uid'            => $this->uid,
			'title'          => $this->title,
			'enabled'        => $this->enabled,
			'menu_order'     => $this->menu_order,
			'schema_version' => self::SCHEMA_VERSION,
			'fields'         => $this->fields,
			'assignment'     => $this->assignment,
		];
	}

	/**
	 * Rebuilds a group from to_array() output.
	 *
	 * @param array<string, mixed> $data Array form.
	 */
	public static function from_array( array $data ): Group {
		return new self(
			(int) ( $data['id'] ?? 0 ),
			(string) ( $data['title'] ?? '' ),
			(bool) ( $data['enabled'] ?? false ),
			(int) ( $data['menu_order'] ?? 0 ),
			is_array( $data['fields'] ?? null ) ? $data['fields'] : [],
			is_array( $data['assignment'] ?? null ) ? $data['assignment'] : self::default_assignment(),
			(string) ( $data['uid'] ?? '' )
		);
	}
}
