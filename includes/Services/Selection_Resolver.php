<?php
/**
 * Server-side evaluation of option input.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Fields\Field_Type_Registry;
use WPMelon\PCF\Model\Group;

defined( 'ABSPATH' ) || exit;

/**
 * The single place where submitted or stored option values become trusted data.
 *
 * Its evaluate() method normalizes each value with its field type, evaluates conditions,
 * drops hidden fields, checks required fields and type rules, and (given a base
 * price) computes the price lines. Add-to-cart validation, cart item data, cart
 * pricing, one-time fees, cart display and order meta all call it, so they can
 * never disagree.
 */
class Selection_Resolver {

	/**
	 * Group assignment.
	 *
	 * @var Assignment_Resolver
	 */
	private Assignment_Resolver $assignment;

	/**
	 * Field types.
	 *
	 * @var Field_Type_Registry
	 */
	private Field_Type_Registry $types;

	/**
	 * Conditions.
	 *
	 * @var Condition_Evaluator
	 */
	private Condition_Evaluator $conditions;

	/**
	 * Prices.
	 *
	 * @var Price_Calculator
	 */
	private Price_Calculator $prices;

	/**
	 * WPML / Polylang strings.
	 *
	 * @var Translations
	 */
	private Translations $translations;

	/**
	 * Request-local memo of evaluate() results.
	 *
	 * @var array<string, Selection>
	 */
	private array $memo = [];

	/**
	 * Request-local memo of requires_choices() results, keyed by product id.
	 *
	 * @var array<int, bool>
	 */
	private array $choices_memo = [];

	/**
	 * Constructor.
	 *
	 * @param Assignment_Resolver $assignment Group assignment.
	 * @param Field_Type_Registry $types      Field types.
	 * @param Condition_Evaluator $conditions Conditions.
	 * @param Price_Calculator    $prices       Prices.
	 * @param Translations        $translations WPML / Polylang strings.
	 */
	public function __construct( Assignment_Resolver $assignment, Field_Type_Registry $types, Condition_Evaluator $conditions, Price_Calculator $prices, Translations $translations ) {
		$this->assignment   = $assignment;
		$this->types        = $types;
		$this->conditions   = $conditions;
		$this->prices       = $prices;
		$this->translations = $translations;
	}

	/**
	 * Groups that render and charge for a product: applicable and not paused,
	 * with their customer-facing strings in the current language (every label
	 * on the product page, in the cart and on the order comes from here).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Group[]
	 */
	public function groups_for( \WC_Product $product ): array {
		return array_map(
			[ $this->translations, 'translate' ],
			array_values(
				array_filter(
					$this->assignment->groups_for_product( $product ),
					fn( Group $group ): bool => [] === $this->unsupported_reasons( $group ) && [] !== $this->fields_of( $group )
				)
			)
		);
	}

	/**
	 * Why a group cannot be evaluated by this install (empty when it can). A
	 * group with an unknown price type or condition operator is paused: charging
	 * an unknown price as zero, or guessing a condition, is worse than not
	 * offering the options at all. Unknown field types are skipped instead.
	 *
	 * @param Group $group Group.
	 * @return string[] Machine-readable reasons, e.g. `price_type:formula`.
	 */
	public function unsupported_reasons( Group $group ): array {
		$reasons = [];
		foreach ( $this->fields_of( $group ) as $field ) {
			$specs = [ $field['price'] ?? [] ];
			foreach ( (array) ( $field['options'] ?? [] ) as $option ) {
				$specs[] = $option['price'] ?? [];
			}
			foreach ( $specs as $spec ) {
				$type = is_array( $spec ) ? (string) ( $spec['type'] ?? 'none' ) : 'none';
				if ( ! $this->prices->supports( $type ) ) {
					$reasons[ 'price_type:' . $type ] = true;
				}
			}
			foreach ( (array) ( $field['conditions']['rules'] ?? [] ) as $rule ) {
				$operator = (string) ( $rule['operator'] ?? '' );
				if ( ! $this->conditions->supports( $operator ) ) {
					$reasons[ 'operator:' . $operator ] = true;
				}
			}
		}
		return array_keys( $reasons );
	}

	/**
	 * Fields of known types, in group order.
	 *
	 * @param Group $group Group.
	 * @return array<int, array<string, mixed>>
	 */
	public function fields_of( Group $group ): array {
		return array_values(
			array_filter(
				$group->fields,
				fn( array $field ): bool => $this->types->has( (string) ( $field['type'] ?? '' ) )
			)
		);
	}

	/**
	 * Whether the product has at least one required field that is visible with
	 * the default values. Shop loops and blocks then link to the product page
	 * ("Select options") instead of adding it to the cart directly.
	 *
	 * @param \WC_Product $product Product.
	 */
	public function requires_choices( \WC_Product $product ): bool {
		$id = $product->get_id();
		if ( ! isset( $this->choices_memo[ $id ] ) ) {
			$this->choices_memo[ $id ] = $this->compute_requires_choices( $product );
		}
		return $this->choices_memo[ $id ];
	}

	/**
	 * Uncached requires_choices().
	 *
	 * @param \WC_Product $product Product.
	 */
	private function compute_requires_choices( \WC_Product $product ): bool {
		foreach ( $this->groups_for( $product ) as $group ) {
			$fields   = $this->fields_of( $group );
			$defaults = [];
			foreach ( $fields as $field ) {
				$defaults[ $field['id'] ] = $field['default'] ?? null;
			}
			$visible = $this->conditions->visibility( $fields, $defaults );
			foreach ( $fields as $field ) {
				if ( ! empty( $field['required'] ) && ! empty( $visible[ $field['id'] ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Evaluates option input for a product.
	 *
	 * @param \WC_Product         $product Product or variation being bought.
	 * @param array<mixed, mixed> $raw     Input: [group_id => [field_id => value]] (unslashed).
	 * @param float|null          $base    Base unit price for price lines; null skips pricing.
	 * @param bool                $stored  True for values read back from the cart (stale detection).
	 */
	public function evaluate( \WC_Product $product, array $raw, ?float $base = null, bool $stored = false ): Selection {
		$key = $this->translations->language() . '|' . $product->get_id() . '|' . md5( (string) wp_json_encode( [ $raw, $base, $stored ] ) );
		if ( isset( $this->memo[ $key ] ) ) {
			return $this->memo[ $key ];
		}

		$selection = new Selection();
		$groups    = $this->groups_for( $product );
		$known     = [];

		foreach ( $groups as $group ) {
			$known[ (string) $group->id ] = true;
			$group_raw                    = is_array( $raw[ $group->id ] ?? null ) ? $raw[ $group->id ] : [];
			$this->evaluate_group( $group, $group_raw, $base, $stored, $selection );
		}

		if ( $stored ) {
			foreach ( $raw as $group_id => $group_raw ) {
				if ( ! isset( $known[ (string) $group_id ] ) && ! empty( $group_raw ) ) {
					$selection->stale = true;
				}
			}
		}

		$selection->total = $this->prices->round( $selection->total );
		$selection->once  = $this->prices->round( $selection->once );

		$this->memo[ $key ] = $selection;
		return $selection;
	}

	/**
	 * Clears the memo (tests, or after groups change mid-request).
	 */
	public function reset(): void {
		$this->memo         = [];
		$this->choices_memo = [];
		$this->assignment->reset();
	}

	/**
	 * Evaluates one group into $selection.
	 *
	 * @param Group               $group     Group.
	 * @param array<mixed, mixed> $group_raw Raw values keyed by field id.
	 * @param float|null          $base      Base unit price, or null.
	 * @param bool                $stored    Stored-values mode.
	 * @param Selection           $selection Result being built.
	 */
	private function evaluate_group( Group $group, array $group_raw, ?float $base, bool $stored, Selection $selection ): void {
		$fields     = $this->fields_of( $group );
		$normalized = [];
		$field_ids  = [];

		foreach ( $fields as $field ) {
			$type                       = $this->types->get( (string) $field['type'] );
			$field_ids[ $field['id'] ]  = true;
			$normalized[ $field['id'] ] = null === $type ? null : $type->normalize( $group_raw[ $field['id'] ] ?? null, $field );
		}

		if ( $stored ) {
			foreach ( $group_raw as $field_id => $value ) {
				if ( ! isset( $field_ids[ (string) $field_id ] ) && null !== $value && '' !== $value ) {
					$selection->stale = true;
				}
			}
		}

		$visible = $this->conditions->visibility( $fields, $normalized );

		foreach ( $fields as $field ) {
			$id    = (string) $field['id'];
			$value = $normalized[ $id ];

			if ( empty( $visible[ $id ] ) ) {
				// Hidden fields are ignored. A stored value for a now-hidden field means the
				// group changed after the item was added.
				if ( $stored && null !== $value ) {
					$selection->stale = true;
				}
				continue;
			}

			if ( null === $value ) {
				if ( ! empty( $field['required'] ) ) {
					$selection->errors[] = $this->error( $group, $field, __( 'This field is required.', 'wpmelon-product-customization-fields' ) );
				}
				continue;
			}

			$type    = $this->types->get( (string) $field['type'] );
			$message = null === $type ? null : $type->validate( $value, $field );
			if ( null !== $message ) {
				$selection->errors[] = $this->error( $group, $field, $message );
				continue;
			}

			$selection->values[ $group->id ][ $id ] = $value;

			if ( null !== $base && null !== $type ) {
				$line               = $this->line( $group, $field, $value, $base );
				$selection->lines[] = $line;
				$selection->total  += $line['amount'];
				$selection->once   += $line['once'];
			}
		}
	}

	/**
	 * Price and display line for one valid value. `amount` is the per-unit
	 * charge, `once` the charge once per cart line; each part says which
	 * (`charge`).
	 *
	 * @param Group                $group Group.
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]      $value Valid value.
	 * @param float                $base  Base unit price.
	 * @return array<string, mixed>
	 */
	private function line( Group $group, array $field, $value, float $base ): array {
		$type   = $this->types->get( (string) $field['type'] );
		$parts  = [];
		$amount = 0.0;
		$once   = 0.0;

		foreach ( null === $type ? [] : $type->selected_prices( $value, $field ) as $price ) {
			$part_amount = $this->prices->amount(
				$price['price'],
				$base,
				[
					'value' => $value,
					'field' => $field,
				]
			);
			$charge      = Price_Calculator::charge( $price['price'] );
			$parts[]     = [
				'option_id' => $price['option_id'],
				'label'     => $price['label'],
				'amount'    => $part_amount,
				'charge'    => $charge,
			];
			if ( Price_Calculator::CHARGE_LINE === $charge ) {
				$once += $part_amount;
			} else {
				$amount += $part_amount;
			}
		}

		return [
			'group_id' => $group->id,
			'field_id' => (string) $field['id'],
			'type'     => (string) $field['type'],
			'label'    => (string) $field['label'],
			'value'    => $value,
			'display'  => null === $type ? '' : $type->display_value( $value, $field ),
			'amount'   => $this->prices->round( $amount ),
			'once'     => $this->prices->round( $once ),
			'parts'    => $parts,
		];
	}

	/**
	 * Builds an error entry.
	 *
	 * @param Group                $group   Group.
	 * @param array<string, mixed> $field   Field schema.
	 * @param string               $message Message.
	 * @return array{group_id: int, field_id: string, label: string, message: string}
	 */
	private function error( Group $group, array $field, string $message ): array {
		return [
			'group_id' => $group->id,
			'field_id' => (string) $field['id'],
			'label'    => (string) $field['label'],
			'message'  => $message,
		];
	}
}
