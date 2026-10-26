<?php
/**
 * Sanitizes option group payloads from the admin.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Model;

use WPMelon\PCF\Fields\Content_Element;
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
 * - Keys this class does not own are kept (deep-sanitized), so saving a group
 *   in Free never destroys data written by Pro (formula specs, image ids, ...).
 * - Field and option ids are kept when valid and unique, generated otherwise.
 * - A condition rule may only reference an earlier field of the same group
 *   that is not a content element (heading, paragraph); other rules are
 *   dropped. This makes cycles impossible. Number operators (greater_than,
 *   less_than, at_least, at_most) are dropped on fields of other known types;
 *   their rule value is a canonical number ('' when it is not one).
 * - Defaults must be valid values for their field, or they become null.
 */
class Schema_Sanitizer {

	public const MAX_FIELDS  = 100;
	public const MAX_OPTIONS = 200;
	public const MAX_RULES   = 20;
	public const MAX_IDS     = 1000;
	public const SCOPES      = [ 'all', 'rules', 'none' ];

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
		$clean = is_scalar( $title ) ? sanitize_text_field( (string) $title ) : '';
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
			// A content element has no value, so no rule may depend on it.
			if ( ! $this->types->get( (string) $field['type'] ) instanceof Content_Element ) {
				$earlier[ $field['id'] ] = (string) $field['type'];
			}
		}
		return $clean;
	}

	/**
	 * Assignment rules. Defaults to scope `none`.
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
		$is_choice = $type ? $type->is_choice() : is_array( $raw['options'] ?? null );

		$id = $this->unique_id( $raw['id'] ?? '', 'f', $seen );

		$label = is_scalar( $raw['label'] ?? null ) ? sanitize_text_field( (string) $raw['label'] ) : '';
		if ( '' === $label ) {
			$label = $type ? $type->label() : __( 'Option', 'wpmelon-product-customization-fields' );
		}

		$field = [
			'id'          => $id,
			'type'        => $type_name,
			'label'       => $label,
			'description' => is_scalar( $raw['description'] ?? null ) ? sanitize_textarea_field( (string) $raw['description'] ) : '',
			'required'    => ! empty( $raw['required'] ) && 'false' !== $raw['required'],
			'placeholder' => is_scalar( $raw['placeholder'] ?? null ) ? sanitize_text_field( (string) $raw['placeholder'] ) : '',
			'price'       => $is_choice ? [
				'type'   => 'none',
				'amount' => '0',
			] : $this->sanitize_price( $raw['price'] ?? null ),
			'options'     => $is_choice ? $this->sanitize_options( $raw['options'] ?? [], $type_name ) : [],
			'settings'    => $type
				? $type->sanitize_settings( is_array( $raw['settings'] ?? null ) ? $raw['settings'] : [] )
				: $this->deep_sanitize( is_array( $raw['settings'] ?? null ) ? $raw['settings'] : [] ),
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

		// Keep keys owned by other code (Pro), deep-sanitized.
		foreach ( $raw as $key => $value ) {
			if ( is_string( $key ) && ! in_array( $key, self::FIELD_KEYS, true ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) ) {
				$field[ $key ] = $this->deep_sanitize( $value );
			}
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

			$label = is_scalar( $raw['label'] ?? null ) ? sanitize_text_field( (string) $raw['label'] ) : '';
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
			if ( ! isset( $earlier[ $target ] ) ) {
				continue;
			}
			$operator = is_scalar( $rule['operator'] ?? null ) ? (string) preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $rule['operator'] ) ) : '';
			if ( '' === $operator ) {
				continue;
			}
			$raw_value = is_scalar( $rule['value'] ?? null ) ? (string) $rule['value'] : '';
			if ( in_array( $operator, Condition_Evaluator::number_operators(), true ) ) {
				// A field type this install doesn't know (Pro, deactivated) keeps its rules.
				$type = $this->types->get( $earlier[ $target ] );
				if ( null !== $type && ! $type instanceof Number_Field ) {
					continue;
				}
				$value = Number_Field::parse_number( sanitize_text_field( $raw_value ) ) ?? '';
			} else {
				$value = in_array( $operator, [ 'empty', 'not_empty' ], true ) ? '' : sanitize_text_field( $raw_value );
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
	 * Sanitizes a value of unknown shape: strings as text, numbers and booleans
	 * as they are, arrays recursively (string keys sanitized).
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
			return sanitize_text_field( $value );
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
}
