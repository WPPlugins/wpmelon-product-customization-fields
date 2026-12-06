<?php
/**
 * Sanitizes option group payloads from the admin.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Model;

use WPMelon\PCF\Fields\Abstract_Field_Type;
use WPMelon\PCF\Fields\Computed_Field;
use WPMelon\PCF\Fields\Content_Element;
use WPMelon\PCF\Fields\Field_Type;
use WPMelon\PCF\Fields\Field_Type_Registry;
use WPMelon\PCF\Fields\Number_Field;
use WPMelon\PCF\Services\Condition_Evaluator;
use WPMelon\PCF\Services\Price_Calculator;

defined( 'ABSPATH' ) || exit;

/**
 * Turns admin input into the canonical group schema (see Group and
 * _files/docs/phase-0-plan.md §2).
 *
 * Contract:
 * - Keys this class does not own are kept (deep-sanitized as plain text, so a
 *   formula's `<` survives), so saving a group in Free never destroys data
 *   written by Pro (formula specs, image ids, ...). A field type this install
 *   doesn't know keeps its price and its options. A known type's `settings`
 *   keep the keys it doesn't own (Pro's choice limits and date rules).
 * - Field and option ids are kept when valid and unique, generated otherwise.
 * - A condition rule may only reference an earlier field of the same group
 *   that is not a content element (heading, paragraph) or a computed field
 *   (price formula); other rules are dropped. This makes cycles impossible. Number operators (greater_than,
 *   less_than, at_least, at_most) are dropped on fields of other known types;
 *   their rule value is a canonical number ('' when it is not one).
 * - A rule may instead read a condition source, `<source>:<key>` (Pro:
 *   `attribute:pa_colour`). It is kept whether or not the source is
 *   registered, so a save in Free keeps Pro's rules: the key goes through
 *   sanitize_title() (an empty key drops the rule) and number operators are
 *   dropped.
 * - The assignment keeps its customer role rule, `roles: { mode, list }`,
 *   whether or not Pro is active, so a Free save keeps Pro's rule: the mode
 *   is `all`, `include` or `exclude` (anything else becomes `all`), the list
 *   plain-text role slugs (`@guest` for shoppers who aren't logged in). A
 *   group with an `include` or `exclude` rule pauses without Pro
 *   (Selection_Resolver::unsupported_reasons()).
 * - Defaults must be valid values for their field, or they become null.
 * - `wpm_pcf_sanitize_field` lets the owner of a field type (Pro) clean its
 *   own keys from the raw input; `wpm_pcf_validate_fields` reports problems
 *   that block a save (validate_fields()) and pause a group already saved
 *   (Selection_Resolver::unsupported_reasons()).
 */
class Schema_Sanitizer {

	public const MAX_FIELDS  = 100;
	public const MAX_OPTIONS = 200;
	public const MAX_RULES   = 20;
	public const MAX_IDS     = 1000;
	public const SCOPES      = [ 'all', 'rules', 'none' ];
	public const ROLE_MODES  = [ 'all', 'include', 'exclude' ];
	public const MAX_ROLES   = 100;

	private const FIELD_KEYS  = [ 'id', 'type', 'label', 'description', 'required', 'default', 'placeholder', 'price', 'options', 'settings', 'conditions' ];
	private const OPTION_KEYS = [ 'id', 'label', 'price', 'color' ];
	private const ID_PATTERN  = '/^[A-Za-z0-9_-]{1,40}$/';

	/**
	 * Field types.
	 *
	 * @var Field_Type_Registry
	 */
	private Field_Type_Registry $types;

	/**
	 * Constructor.
	 *
	 * @param Field_Type_Registry $types Field types.
	 */
	public function __construct( Field_Type_Registry $types ) {
		$this->types = $types;
	}

	/**
	 * Group title. Falls back to "Untitled group".
	 *
	 * @param mixed $title Raw title.
	 */
	public function sanitize_title( $title ): string {
		$clean = is_scalar( $title ) ? Abstract_Field_Type::sanitize_line( (string) $title ) : '';
		return '' === $clean ? __( 'Untitled group', 'wpmelon-product-customization-fields' ) : $clean;
	}

	/**
	 * Field list.
	 *
	 * @param mixed $fields Raw field list.
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize_fields( $fields ): array {
		if ( ! is_array( $fields ) ) {
			return [];
		}

		$clean   = [];
		$seen    = [];
		$earlier = []; // Field id => field type.
		foreach ( array_slice( array_values( $fields ), 0, self::MAX_FIELDS ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}
			$field   = $this->sanitize_field( $raw, $seen, $earlier );
			$clean[] = $field;
			// A content element has no value and a computed one no input, so no rule may depend on them.
			$type = $this->types->get( (string) $field['type'] );
			if ( ! $type instanceof Content_Element && ! $type instanceof Computed_Field ) {
				$earlier[ $field['id'] ] = (string) $field['type'];
			}
		}
		return $clean;
	}

	/**
	 * Problems that block saving these (sanitized) fields, from
	 * `wpm_pcf_validate_fields`, or null. Free reports none itself.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields.
	 */
	public function validate_fields( array $fields ): ?\WP_Error {
		$problems = self::problems( $fields );
		if ( [] === $problems ) {
			return null;
		}

		$labels = array_column( $fields, 'label', 'id' );
		$first  = $problems[0];
		return new \WP_Error(
			'wpm_pcf_invalid_fields',
			sprintf(
				/* translators: 1: field label, 2: what is wrong with it. */
				__( '“%1$s”: %2$s', 'wpmelon-product-customization-fields' ),
				(string) ( $labels[ $first['field_id'] ] ?? $first['field_id'] ),
				$first['message']
			),
			[
				'status' => 400,
				'fields' => $problems,
			]
		);
	}

	/**
	 * Problems reported by `wpm_pcf_validate_fields` for a field list: each a
	 * field id and a translated message.
	 *
	 * @param array<int, array<string, mixed>> $fields Sanitized fields.
	 * @return array<int, array{field_id: string, message: string}>
	 */
	public static function problems( array $fields ): array {
		/**
		 * Filters the problems that block saving a group's fields (and pause a
		 * group already saved with them).
		 *
		 * @param array<int, array{field_id: string, message: string}> $problems Problems so far.
		 * @param array<int, array<string, mixed>>                     $fields   Sanitized fields.
		 */
		$problems = apply_filters( 'wpm_pcf_validate_fields', [], $fields );
		$clean    = [];
		foreach ( is_array( $problems ) ? $problems : [] as $problem ) {
			if ( is_array( $problem ) && is_scalar( $problem['field_id'] ?? null ) && is_scalar( $problem['message'] ?? null ) ) {
				$clean[] = [
					'field_id' => (string) $problem['field_id'],
					'message'  => (string) $problem['message'],
				];
			}
		}
		return $clean;
	}

	/**
	 * Assignment rules. Defaults to scope `none`; `roles` only when it was sent.
	 *
	 * @param mixed $assignment Raw assignment.
	 * @return array<string, mixed>
	 */
	public function sanitize_assignment( $assignment ): array {
		$clean = Group::default_assignment();
		if ( ! is_array( $assignment ) ) {
			return $clean;
		}

		$scope          = (string) ( $assignment['scope'] ?? 'none' );
		$clean['scope'] = in_array( $scope, self::SCOPES, true ) ? $scope : 'none';

		foreach ( [ 'include', 'exclude' ] as $side ) {
			foreach ( [ 'products', 'categories', 'tags' ] as $list ) {
				$clean[ $side ][ $list ] = $this->id_list( $assignment[ $side ][ $list ] ?? [] );
			}
		}

		if ( is_array( $assignment['roles'] ?? null ) ) {
			$mode           = $assignment['roles']['mode'] ?? 'all';
			$clean['roles'] = [
				'mode' => is_string( $mode ) && in_array( $mode, self::ROLE_MODES, true ) ? $mode : 'all',
				'list' => $this->role_list( $assignment['roles']['list'] ?? [] ),
			];
		}
		return $clean;
	}

	/**
	 * Generates a random schema id, e.g. `f_k2m9q7xa`.
	 *
	 * @param string $prefix `f` for fields, `o` for options.
	 */
	public static function generate_id( string $prefix ): string {
		return $prefix . '_' . strtolower( wp_generate_password( 8, false, false ) );
	}

	/**
	 * One field.
	 *
	 * @param array<string, mixed>  $raw     Raw field.
	 * @param array<string, bool>   $seen    Field ids already used (updated).
	 * @param array<string, string> $earlier Fields before this one: id => type.
	 * @return array<string, mixed>
	 */
	private function sanitize_field( array $raw, array &$seen, array $earlier ): array {
		$type_name = is_scalar( $raw['type'] ?? null ) ? sanitize_key( (string) $raw['type'] ) : '';
		$type_name = '' === $type_name ? 'text' : $type_name;
		$type      = $this->types->get( $type_name );
		$is_choice = null !== $type && $type->is_choice();

		$id = $this->unique_id( $raw['id'] ?? '', 'f', $seen );

		$label = is_scalar( $raw['label'] ?? null ) ? Abstract_Field_Type::sanitize_line( (string) $raw['label'] ) : '';
		if ( '' === $label ) {
			$label = $type ? $type->label() : __( 'Option', 'wpmelon-product-customization-fields' );
		}

		$field = [
			'id'          => $id,
			'type'        => $type_name,
			'label'       => $label,
			'description' => is_scalar( $raw['description'] ?? null ) ? Abstract_Field_Type::sanitize_lines( (string) $raw['description'] ) : '',
			'required'    => ! empty( $raw['required'] ) && 'false' !== $raw['required'],
			'placeholder' => is_scalar( $raw['placeholder'] ?? null ) ? Abstract_Field_Type::sanitize_line( (string) $raw['placeholder'] ) : '',
			'price'       => $is_choice ? [
				'type'   => 'none',
				'amount' => '0',
			] : $this->sanitize_price( $raw['price'] ?? null ),
			// An unknown type (Pro, inactive) keeps both: only Pro knows which it uses.
			'options'     => $is_choice || null === $type ? $this->sanitize_options( $raw['options'] ?? [], $type_name ) : [],
			'settings'    => $this->sanitize_settings( $type, is_array( $raw['settings'] ?? null ) ? $raw['settings'] : [] ),
			'conditions'  => $this->sanitize_conditions( $raw['conditions'] ?? null, $earlier ),
		];

		$field['default'] = $this->sanitize_default( $raw['default'] ?? null, $field );

		if ( $type instanceof Content_Element ) {
			// Text only: never required, never priced, no options or default.
			$field['required']    = false;
			$field['placeholder'] = '';
			$field['price']       = [
				'type'   => 'none',
				'amount' => '0',
			];
			$field['options']     = [];
			$field['default']     = null;
		}

		if ( $type instanceof Computed_Field ) {
			// No input: never required, no placeholder, options or default; the price is its own.
			$field['required']    = false;
			$field['placeholder'] = '';
			$field['options']     = [];
			$field['default']     = null;
		}

		// Keep keys owned by other code (Pro), deep-sanitized.
		foreach ( $raw as $key => $value ) {
			if ( is_string( $key ) && ! in_array( $key, self::FIELD_KEYS, true ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) ) {
				$field[ $key ] = $this->deep_sanitize( $value );
			}
		}

		/**
		 * Filters a sanitized field, so the owner of its type (Pro) can clean
		 * its own keys from the raw input. The id and type can't change.
		 *
		 * @param array<string, mixed> $field Sanitized field.
		 * @param array<string, mixed> $raw   Field as received (unslashed).
		 */
		$filtered = apply_filters( 'wpm_pcf_sanitize_field', $field, $raw );
		if ( is_array( $filtered ) && ( $filtered['id'] ?? null ) === $field['id'] && ( $filtered['type'] ?? null ) === $field['type'] ) {
			$field = $filtered;
		}

		return $field;
	}

	/**
	 * Price spec: { type, amount } plus any extra keys a custom type uses.
	 * `charge` is kept only as `line` (once per cart line) on a priced spec;
	 * without it the spec is charged per item.
	 *
	 * @param mixed $price Raw price.
	 * @return array<string, mixed>
	 */
	private function sanitize_price( $price ): array {
		if ( ! is_array( $price ) ) {
			return [
				'type'   => 'none',
				'amount' => '0',
			];
		}

		$type   = is_scalar( $price['type'] ?? null ) ? (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $price['type'] ) ) : '';
		$type   = '' === $type ? 'none' : $type;
		$amount = '0';
		if ( 'none' !== $type ) {
			// Locale-independent: the admin app sends dot decimals; a comma decimal is accepted too.
			$amount = Number_Field::parse_number( $price['amount'] ?? '' ) ?? '0';
		}

		$clean = [
			'type'   => $type,
			'amount' => $amount,
		];
		if ( 'none' !== $type && Price_Calculator::CHARGE_LINE === ( $price['charge'] ?? null ) ) {
			$clean['charge'] = Price_Calculator::CHARGE_LINE;
		}
		foreach ( $price as $key => $value ) {
			if ( is_string( $key ) && 'charge' !== $key && ! isset( $clean[ $key ] ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) ) {
				$clean[ $key ] = $this->deep_sanitize( $value );
			}
		}
		return $clean;
	}

	/**
	 * A field's `settings`: a known type cleans its own keys, and keys it
	 * doesn't own (Pro's choice limits on a checkbox) are kept, deep-sanitized.
	 * A key the type returned is its own even when its value is null, so an
	 * invalid owned value never comes back as text. An unknown type keeps them
	 * all, deep-sanitized.
	 *
	 * @param Field_Type|null     $type     Field type, or null when this install doesn't know it.
	 * @param array<mixed, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	private function sanitize_settings( ?Field_Type $type, array $settings ): array {
		if ( null === $type ) {
			return $this->deep_sanitize( $settings );
		}
		$clean = $type->sanitize_settings( $settings );
		foreach ( $settings as $key => $value ) {
			if ( is_string( $key ) && ! array_key_exists( $key, $clean ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) ) {
				$clean[ $key ] = $this->deep_sanitize( $value );
			}
		}
		return $clean;
	}

	/**
	 * Options of a choice field.
	 *
	 * @param mixed  $options   Raw options.
	 * @param string $type_name Field type.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_options( $options, string $type_name ): array {
		if ( ! is_array( $options ) ) {
			return [];
		}

		$clean = [];
		$seen  = [];
		foreach ( array_slice( array_values( $options ), 0, self::MAX_OPTIONS ) as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			$label = is_scalar( $raw['label'] ?? null ) ? Abstract_Field_Type::sanitize_line( (string) $raw['label'] ) : '';
			if ( '' === $label ) {
				/* translators: %d: option position, starting at 1. */
				$label = sprintf( __( 'Option %d', 'wpmelon-product-customization-fields' ), count( $clean ) + 1 );
			}

			$option = [
				'id'    => $this->unique_id( $raw['id'] ?? '', 'o', $seen ),
				'label' => $label,
				'price' => $this->sanitize_price( $raw['price'] ?? null ),
			];

			$color = is_scalar( $raw['color'] ?? null ) ? sanitize_hex_color( (string) $raw['color'] ) : null;
			if ( 'color_swatch' === $type_name || $color ) {
				$option['color'] = $color ? $color : '#cccccc';
			}

			foreach ( $raw as $key => $value ) {
				if ( is_string( $key ) && ! in_array( $key, self::OPTION_KEYS, true ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) ) {
					$option[ $key ] = $this->deep_sanitize( $value );
				}
			}

			$clean[] = $option;
		}
		return $clean;
	}

	/**
	 * A default is kept only when it is a valid value for the field.
	 *
	 * @param mixed                $raw_default Raw default.
	 * @param array<string, mixed> $field       Sanitized field (without default).
	 * @return string|string[]|null
	 */
	private function sanitize_default( $raw_default, array $field ) {
		if ( null === $raw_default || '' === $raw_default || [] === $raw_default || 'file' === $field['type'] ) {
			return null;
		}

		$type = $this->types->get( (string) $field['type'] );
		if ( null === $type ) {
			$clean = $this->deep_sanitize( $raw_default );
			return is_string( $clean ) || is_array( $clean ) ? $clean : null;
		}

		$value = $type->normalize( $raw_default, $field );
		if ( null === $value || null !== $type->validate( $value, $field ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Conditions block, or null when there is no valid rule.
	 *
	 * @param mixed                 $conditions Raw conditions.
	 * @param array<string, string> $earlier    Fields before this one: id => type.
	 * @return array<string, mixed>|null
	 */
	private function sanitize_conditions( $conditions, array $earlier ): ?array {
		if ( ! is_array( $conditions ) || ! is_array( $conditions['rules'] ?? null ) ) {
			return null;
		}

		$rules = [];
		foreach ( array_slice( array_values( $conditions['rules'] ), 0, self::MAX_RULES ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$target = is_scalar( $rule['field'] ?? null ) ? (string) $rule['field'] : '';
			$source = self::rule_source( $target );
			if ( null !== $source ) {
				if ( '' === $source[1] ) {
					continue;
				}
				$target = $source[0] . ':' . $source[1];
			} elseif ( ! isset( $earlier[ $target ] ) ) {
				continue;
			}
			$operator = is_scalar( $rule['operator'] ?? null ) ? (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $rule['operator'] ) ) : '';
			if ( '' === $operator ) {
				continue;
			}
			$raw_value = is_scalar( $rule['value'] ?? null ) ? (string) $rule['value'] : '';
			if ( in_array( $operator, Condition_Evaluator::number_operators(), true ) ) {
				// A source is never a number field; a field type this install doesn't know (Pro, deactivated) keeps its rules.
				$type = null === $source ? $this->types->get( $earlier[ $target ] ) : null;
				if ( null !== $source || ( null !== $type && ! $type instanceof Number_Field ) ) {
					continue;
				}
				$value = Number_Field::parse_number( Abstract_Field_Type::sanitize_line( $raw_value ) ) ?? '';
			} else {
				$value = in_array( $operator, [ 'empty', 'not_empty' ], true ) ? '' : Abstract_Field_Type::sanitize_line( $raw_value );
			}
			$rules[] = [
				'field'    => $target,
				'operator' => $operator,
				'value'    => $value,
			];
		}

		if ( [] === $rules ) {
			return null;
		}

		return [
			'action' => 'hide' === ( $conditions['action'] ?? 'show' ) ? 'hide' : 'show',
			'match'  => 'any' === ( $conditions['match'] ?? 'all' ) ? 'any' : 'all',
			'rules'  => $rules,
		];
	}

	/**
	 * A condition source target split into [ source, sanitized key ], or null
	 * for a field id.
	 *
	 * @param string $target Rule target.
	 * @return array{0: string, 1: string}|null
	 */
	private static function rule_source( string $target ): ?array {
		if ( ! preg_match( '/^([a-z][a-z0-9_]{0,40}):(.*)$/s', $target, $match ) ) {
			return null;
		}
		return [ $match[1], sanitize_title( $match[2] ) ];
	}

	/**
	 * Keeps a valid, unused id or generates a new one.
	 *
	 * @param mixed               $raw    Raw id.
	 * @param string              $prefix Id prefix for generated ids.
	 * @param array<string, bool> $seen   Ids already used (updated).
	 */
	private function unique_id( $raw, string $prefix, array &$seen ): string {
		$id = is_scalar( $raw ) ? (string) $raw : '';
		while ( ! preg_match( self::ID_PATTERN, $id ) || isset( $seen[ $id ] ) ) {
			$id = self::generate_id( $prefix );
		}
		$seen[ $id ] = true;
		return $id;
	}

	/**
	 * Unique positive integers, capped.
	 *
	 * @param mixed $ids Raw ids.
	 * @return int[]
	 */
	private function id_list( $ids ): array {
		if ( ! is_array( $ids ) ) {
			return [];
		}
		$clean = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		return array_slice( $clean, 0, self::MAX_IDS );
	}

	/**
	 * Role slugs of a role rule, kept as written (`@guest` included), unique,
	 * capped. A slug that isn't a role here stays and matches nobody.
	 *
	 * @param mixed $roles Raw list.
	 * @return string[]
	 */
	private function role_list( $roles ): array {
		if ( ! is_array( $roles ) ) {
			return [];
		}
		$clean = [];
		foreach ( $roles as $role ) {
			$role = is_string( $role ) ? self::plain_text( $role ) : '';
			if ( '' !== $role ) {
				$clean[ $role ] = true;
			}
		}
		return array_slice( array_keys( $clean ), 0, self::MAX_ROLES );
	}

	/**
	 * Sanitizes a value of unknown shape (a key Free doesn't own): strings as
	 * plain text, numbers and booleans as they are, arrays recursively (string
	 * keys sanitized).
	 *
	 * @param mixed $value Raw value.
	 * @param int   $depth Recursion depth.
	 * @return mixed
	 */
	private function deep_sanitize( $value, int $depth = 0 ) {
		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return self::plain_text( $value );
		}
		if ( is_array( $value ) && $depth < 5 ) {
			$clean = [];
			foreach ( $value as $key => $item ) {
				$clean_key           = is_int( $key ) ? $key : sanitize_key( (string) $key );
				$clean[ $clean_key ] = $this->deep_sanitize( $item, $depth + 1 );
			}
			return $clean;
		}
		return null;
	}

	/**
	 * One line of plain text, kept as written: invalid UTF-8 and control
	 * characters are removed and tabs and line breaks become spaces, but `<`,
	 * `>` and `&` stay (a formula compares with `<`). Only used for keys Free
	 * doesn't own and never prints: their owner escapes its output.
	 *
	 * @param string $value Raw text.
	 */
	public static function plain_text( string $value ): string {
		$value = wp_check_invalid_utf8( $value, true );
		$value = (string) preg_replace( '/[\t\r\n]+/', ' ', $value );
		$value = (string) preg_replace( '/[\x00-\x1F\x7F\x{80}-\x{9F}]/u', '', $value );
		return trim( $value, Abstract_Field_Type::PHP_TRIM_CHARS );
	}
}
