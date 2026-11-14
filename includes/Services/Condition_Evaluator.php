<?php
/**
 * Conditional visibility.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Fields\Number_Field;

defined( 'ABSPATH' ) || exit;

/**
 * Decides which fields of a group are visible for a set of values.
 *
 * Rules (mirrored by assets/src/frontend/conditions.ts, pinned by
 * tests/shared/condition-cases.json):
 * - A field without conditions is visible.
 * - `conditions` = { action: show|hide, match: all|any, rules: [{ field, operator, value }] }.
 *   The rules are combined with `match`; `show` shows the field when they pass,
 *   `hide` hides it when they pass.
 * - A rule can only reference an EARLIER field of the same group, so there are
 *   no cycles. A reference to an unknown or later field reads as empty.
 * - A hidden field's value counts as empty for every field after it.
 * - Built-in operators: equals, not_equals, empty, not_empty. For multi-choice
 *   values `equals` means "includes". Text compares case-insensitively, numbers
 *   numerically.
 * - Number operators (number fields only, enforced by the sanitizer):
 *   greater_than, less_than, at_least (>=), at_most (<=). Both sides are read
 *   like the number field reads input ('.' or ',' decimals, no exponent); an
 *   empty, non-numeric or list value, or a non-numeric rule value, fails all four.
 * - A rule may read a condition source instead of a field: `<source>:<key>`
 *   (Pro: `attribute:pa_colour`). Its values come from the context,
 *   [ source => [ key => value or list ] ], seeded before the first field; a
 *   key the context doesn't have reads as empty. Source values and the rule
 *   value of a source rule compare lowercased, so text matches
 *   case-insensitively in lists too. A source nobody registered pauses the
 *   group upstream (Selection_Resolver::unsupported_reasons()).
 *
 * Pure: no WordPress calls.
 */
class Condition_Evaluator {

	/**
	 * Operators: fn( mixed $value, mixed $rule_value ): bool. $value is null when empty.
	 *
	 * @var array<string, callable>
	 */
	private array $operators;

	/**
	 * Registered condition sources (from `wpm_pcf_condition_sources`).
	 *
	 * @var array<string, bool>
	 */
	private array $sources;

	/**
	 * Constructor.
	 *
	 * @param array<string, callable> $extra_operators Additional operators (from `wpm_pcf_condition_operators`).
	 * @param string[]                $sources         Names of the registered condition sources.
	 */
	public function __construct( array $extra_operators = [], array $sources = [] ) {
		$this->operators = array_merge( $extra_operators, self::builtin_operators() );
		$this->sources   = array_fill_keys( array_map( 'strval', $sources ), true );
	}

	/**
	 * Built-in operators. They always win over filtered ones of the same name.
	 *
	 * @return array<string, callable>
	 */
	public static function builtin_operators(): array {
		return [
			'equals'       => [ self::class, 'equals' ],
			'not_equals'   => static fn( $value, $rule_value ): bool => ! self::equals( $value, $rule_value ),
			'empty'        => static fn( $value ): bool => self::is_empty( $value ),
			'not_empty'    => static fn( $value ): bool => ! self::is_empty( $value ),
			'greater_than' => static fn( $value, $rule_value ): bool => self::compare( $value, $rule_value, static fn( float $a, float $b ): bool => $a > $b ),
			'less_than'    => static fn( $value, $rule_value ): bool => self::compare( $value, $rule_value, static fn( float $a, float $b ): bool => $a < $b ),
			'at_least'     => static fn( $value, $rule_value ): bool => self::compare( $value, $rule_value, static fn( float $a, float $b ): bool => $a >= $b ),
			'at_most'      => static fn( $value, $rule_value ): bool => self::compare( $value, $rule_value, static fn( float $a, float $b ): bool => $a <= $b ),
		];
	}

	/**
	 * Operators that compare numbers. They apply to number fields only.
	 *
	 * @return string[]
	 */
	public static function number_operators(): array {
		return [ 'greater_than', 'less_than', 'at_least', 'at_most' ];
	}

	/**
	 * Whether an operator is known.
	 *
	 * @param string $operator Operator name.
	 */
	public function supports( string $operator ): bool {
		return isset( $this->operators[ $operator ] );
	}

	/**
	 * Whether a condition source is registered.
	 *
	 * @param string $source Source name, e.g. `attribute`.
	 */
	public function supports_source( string $source ): bool {
		return isset( $this->sources[ $source ] );
	}

	/**
	 * The source a rule target reads (`attribute` for `attribute:pa_colour`),
	 * or null for a field id (field ids can't contain `:`).
	 *
	 * @param string $target Rule target.
	 */
	public static function source_of( string $target ): ?string {
		$colon = strpos( $target, ':' );
		return false === $colon ? null : substr( $target, 0, $colon );
	}

	/**
	 * Visibility of every field.
	 *
	 * @param array<int, array<string, mixed>> $fields  Field schemas in group order.
	 * @param array<string, mixed>             $values  Normalized values keyed by field id (missing = empty).
	 * @param array<string, mixed>             $context Condition source values: [ source => [ key => value or list ] ].
	 * @return array<string, bool> Field id => visible.
	 */
	public function visibility( array $fields, array $values, array $context = [] ): array {
		$visible   = [];
		$effective = self::seed( $context ); // Values as dependents see them: hidden fields read as empty.

		foreach ( $fields as $field ) {
			$id       = (string) $field['id'];
			$is_shown = $this->passes( $field['conditions'] ?? null, $effective );

			$visible[ $id ]   = $is_shown;
			$effective[ $id ] = $is_shown ? ( $values[ $id ] ?? null ) : null;
		}

		return $visible;
	}

	/**
	 * Evaluates one field's conditions against the effective values so far.
	 *
	 * @param mixed                $conditions Conditions block or null.
	 * @param array<string, mixed> $effective  Effective values of earlier fields.
	 */
	private function passes( $conditions, array $effective ): bool {
		if ( ! is_array( $conditions ) || empty( $conditions['rules'] ) || ! is_array( $conditions['rules'] ) ) {
			return true;
		}

		$match   = 'any' === ( $conditions['match'] ?? 'all' ) ? 'any' : 'all';
		$results = [];
		foreach ( $conditions['rules'] as $rule ) {
			$results[] = $this->rule_passes( is_array( $rule ) ? $rule : [], $effective );
		}

		$passed = 'any' === $match ? in_array( true, $results, true ) : ! in_array( false, $results, true );
		return 'hide' === ( $conditions['action'] ?? 'show' ) ? ! $passed : $passed;
	}

	/**
	 * Evaluates one rule. Unknown operators fail (the group is paused upstream).
	 *
	 * @param array<string, mixed> $rule      Rule: field, operator, value.
	 * @param array<string, mixed> $effective Effective values of earlier fields.
	 */
	private function rule_passes( array $rule, array $effective ): bool {
		$operator = (string) ( $rule['operator'] ?? '' );
		if ( ! isset( $this->operators[ $operator ] ) ) {
			return false;
		}
		$target     = (string) ( $rule['field'] ?? '' );
		$rule_value = $rule['value'] ?? null;
		if ( null !== self::source_of( $target ) && is_scalar( $rule_value ) ) {
			$rule_value = mb_strtolower( trim( (string) $rule_value ) );
		}
		return (bool) call_user_func( $this->operators[ $operator ], $effective[ $target ] ?? null, $rule_value );
	}

	/**
	 * Effective values of the condition sources: `<source>:<key>` => value,
	 * lowercased (a list item by item), empty as null.
	 *
	 * @param array<string, mixed> $context Condition source values.
	 * @return array<string, mixed>
	 */
	private static function seed( array $context ): array {
		$seeded = [];
		foreach ( $context as $source => $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}
			foreach ( $values as $key => $value ) {
				if ( is_array( $value ) ) {
					$value = array_values( array_map( static fn( $item ): string => mb_strtolower( trim( (string) $item ) ), array_filter( $value, 'is_scalar' ) ) );
				} elseif ( is_scalar( $value ) ) {
					$value = mb_strtolower( trim( (string) $value ) );
				} else {
					$value = null;
				}
				$seeded[ $source . ':' . $key ] = self::is_empty( $value ) ? null : $value;
			}
		}
		return $seeded;
	}

	/**
	 * `equals`: option id membership for lists, numeric compare for numbers,
	 * case-insensitive compare for text. An empty value equals nothing.
	 *
	 * @param mixed $value      Field value (null when empty).
	 * @param mixed $rule_value Value from the rule.
	 */
	public static function equals( $value, $rule_value ): bool {
		if ( self::is_empty( $value ) || ! is_scalar( $rule_value ) ) {
			return false;
		}
		$target = trim( (string) $rule_value );
		if ( is_array( $value ) ) {
			return in_array( $target, array_map( 'strval', $value ), true );
		}
		$actual = trim( (string) $value );
		if ( is_numeric( $actual ) && is_numeric( $target ) ) {
			return abs( (float) $actual - (float) $target ) < 1e-9;
		}
		return mb_strtolower( $actual ) === mb_strtolower( $target );
	}

	/**
	 * Number comparison. False unless both the value and the rule value are
	 * numbers (an empty value never compares).
	 *
	 * @param mixed    $value      Field value (null when empty).
	 * @param mixed    $rule_value Value from the rule.
	 * @param callable $test       fn( float $value, float $rule_value ): bool.
	 */
	private static function compare( $value, $rule_value, callable $test ): bool {
		$actual = is_array( $value ) ? null : Number_Field::parse_number( $value );
		$target = Number_Field::parse_number( $rule_value );
		if ( null === $actual || null === $target ) {
			return false;
		}
		return (bool) $test( (float) $actual, (float) $target );
	}

	/**
	 * Whether a value is empty (null, '' or an empty list).
	 *
	 * @param mixed $value Value.
	 */
	public static function is_empty( $value ): bool {
		return null === $value || '' === $value || [] === $value;
	}
}
