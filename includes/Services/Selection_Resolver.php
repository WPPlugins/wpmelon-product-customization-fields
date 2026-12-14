<?php
/**
 * Server-side evaluation of option input.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Fields\Computed_Field;
use WPMelon\PCF\Fields\Field_Type_Registry;
use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Model\Schema_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * The single place where submitted or stored option values become trusted data.
 *
 * Its evaluate() method normalizes each value with its field type, evaluates conditions,
 * drops hidden fields, checks required fields and type rules, and (given a base
 * price) computes the price lines. Add-to-cart validation, cart item data, cart
 * pricing, one-time fees, cart display and order meta all call it, so they can
 * never disagree.
 *
 * Conditions may read condition sources (Pro: the product's attributes).
 * context() builds their values for a product and the variation attributes
 * the shopper picked; every caller passes the same picks (the add-to-cart
 * request's, or the cart item's `variation`), so visibility can't differ
 * between adding, pricing and ordering.
 *
 * Rules other code adds to a valid value (`wpm_pcf_validate_value`, Pro's
 * choice limits and date rules) are told the moment: adding to the cart,
 * checkout, or stored values. A rule that depends on the clock refuses only
 * at the first two, so a cart left overnight never loses its option prices.
 */
class Selection_Resolver {

	/**
	 * Values being added to the cart (classic, AJAX, Store API, order again).
	 */
	public const MOMENT_ADD_TO_CART = 'add_to_cart';

	/**
	 * A cart line checked before payment (Cart_Handler::check_cart_items()).
	 */
	public const MOMENT_CHECKOUT = 'checkout';

	/**
	 * Values read back from the cart or an order: pricing, display, order lines.
	 */
	public const MOMENT_STORED = 'stored';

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
	 * Condition sources: name => fn( \WC_Product $product, ?array $chosen ): ?array.
	 *
	 * @var array<string, callable>
	 */
	private array $sources;

	/**
	 * Request-local memo of evaluate() results.
	 *
	 * @var array<string, Selection>
	 */
	private array $memo = [];

	/**
	 * Request-local memo of requires_choices() results, keyed by customer
	 * (`all` for every customer) and product id.
	 *
	 * @var array<string, bool>
	 */
	private array $choices_memo = [];

	/**
	 * Constructor.
	 *
	 * @param Assignment_Resolver     $assignment   Group assignment.
	 * @param Field_Type_Registry     $types        Field types.
	 * @param Condition_Evaluator     $conditions   Conditions.
	 * @param Price_Calculator        $prices       Prices.
	 * @param Translations            $translations WPML / Polylang strings.
	 * @param array<string, callable> $sources      Condition sources (`wpm_pcf_condition_sources`).
	 */
	public function __construct( Assignment_Resolver $assignment, Field_Type_Registry $types, Condition_Evaluator $conditions, Price_Calculator $prices, Translations $translations, array $sources = [] ) {
		$this->assignment   = $assignment;
		$this->types        = $types;
		$this->conditions   = $conditions;
		$this->prices       = $prices;
		$this->translations = $translations;
		$this->sources      = $sources;
	}

	/**
	 * Condition source values for a product: [ source => [ key => value or list ] ].
	 * Empty without sources (Free).
	 *
	 * @param \WC_Product              $product Product or variation.
	 * @param array<mixed, mixed>|null $chosen  Variation attributes picked in WooCommerce's form
	 *                                          (`attribute_<slug>` => value): [] when nothing is
	 *                                          picked, null when not known.
	 * @return array<string, array<string, mixed>>|null Null when a source needs picks that aren't known.
	 */
	public function context( \WC_Product $product, ?array $chosen = [] ): ?array {
		$context = [];
		foreach ( $this->sources as $name => $provider ) {
			$values = call_user_func( $provider, $product, $chosen );
			if ( null === $values ) {
				return null;
			}
			if ( is_array( $values ) ) {
				$context[ $name ] = $values;
			}
		}
		return $context;
	}

	/**
	 * Condition source values for a cart line (or the cart item an order line is made from).
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return array<string, array<string, mixed>>
	 */
	public function item_context( array $item ): array {
		$product = $item['data'] ?? null;
		if ( ! $product instanceof \WC_Product ) {
			return [];
		}
		return $this->context( $product, is_array( $item['variation'] ?? null ) ? $item['variation'] : [] ) ?? [];
	}

	/**
	 * Groups that render and charge for a product: applicable, seen by the
	 * shopper (Assignment_Resolver::groups_for_customer()) and not paused, with
	 * their customer-facing strings in the current language (every label on the
	 * product page, in the cart and on the order comes from here).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Group[]
	 */
	public function groups_for( \WC_Product $product ): array {
		return $this->usable( $this->assignment->groups_for_customer( $product ) );
	}

	/**
	 * The groups of groups_for() for every customer: customer role rules ignored
	 * (the catalog overview, which counts what a product offers to anyone).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Group[]
	 */
	public function product_groups( \WC_Product $product ): array {
		return $this->usable( $this->assignment->groups_for_product( $product ) );
	}

	/**
	 * The groups that aren't paused and have fields, translated.
	 *
	 * @param Group[] $groups Applicable groups.
	 * @return Group[]
	 */
	private function usable( array $groups ): array {
		return array_map(
			[ $this->translations, 'translate' ],
			array_values(
				array_filter(
					$groups,
					fn( Group $group ): bool => [] === $this->unsupported_reasons( $group ) && [] !== $this->fields_of( $group )
				)
			)
		);
	}

	/**
	 * Why a group cannot be evaluated by this install (empty when it can). A
	 * group with an unknown price type, condition operator or condition source
	 * (a rule on a product attribute without Pro) is paused: charging
	 * an unknown price as zero, or guessing a condition, is worse than not
	 * offering the options at all. Price types are checked on every field, so a
	 * field of an unknown type that carries one (a Pro price formula) pauses
	 * the group instead of being skipped. A field of an unknown type (a Pro
	 * image swatch) that is required or priced pauses it too: skipping it would
	 * take orders without the choice and without its charge. Optional, unpriced
	 * fields of unknown types are only skipped. A field that
	 * `wpm_pcf_validate_fields` reports (a formula that no longer checks out)
	 * pauses the group as well. So does a customer role rule nothing enforces
	 * (no `wpm_pcf_role_check`): showing wholesale-only options to everyone is
	 * worse than not showing them.
	 *
	 * @param Group $group Group.
	 * @return string[] Machine-readable reasons, e.g. `price_type:formula`, `field_type:image_swatch`, `condition_source:attribute`, `assignment:roles`, `invalid_field:f_k2m9q7xa`.
	 */
	public function unsupported_reasons( Group $group ): array {
		$reasons = [];
		foreach ( $group->fields as $field ) {
			$specs = [ $field['price'] ?? [] ];
			foreach ( (array) ( $field['options'] ?? [] ) as $option ) {
				$specs[] = $option['price'] ?? [];
			}
			$priced = false;
			foreach ( $specs as $spec ) {
				$type = is_array( $spec ) ? (string) ( $spec['type'] ?? 'none' ) : 'none';
				if ( ! $this->prices->supports( $type ) ) {
					$reasons[ 'price_type:' . $type ] = true;
				}
				$priced = $priced || 'none' !== $type;
			}
			$field_type = (string) ( $field['type'] ?? '' );
			if ( ( ! empty( $field['required'] ) || $priced ) && ! $this->types->has( $field_type ) ) {
				$reasons[ 'field_type:' . $field_type ] = true;
			}
		}
		foreach ( $this->fields_of( $group ) as $field ) {
			foreach ( (array) ( $field['conditions']['rules'] ?? [] ) as $rule ) {
				$operator = (string) ( $rule['operator'] ?? '' );
				if ( ! $this->conditions->supports( $operator ) ) {
					$reasons[ 'operator:' . $operator ] = true;
				}
				$source = Condition_Evaluator::source_of( (string) ( $rule['field'] ?? '' ) );
				if ( null !== $source && ! $this->conditions->supports_source( $source ) ) {
					$reasons[ 'condition_source:' . $source ] = true;
				}
			}
		}
		if ( null !== $group->role_rule() && ! $this->assignment->checks_roles() ) {
			$reasons['assignment:roles'] = true;
		}
		foreach ( Schema_Sanitizer::problems( $group->fields ) as $problem ) {
			$reasons[ 'invalid_field:' . $problem['field_id'] ] = true;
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
	 * the default values, the product's own attributes and no variation picked.
	 * Shop loops and blocks then link to the product page ("Select options")
	 * instead of adding it to the cart directly.
	 *
	 * @param \WC_Product $product        Product.
	 * @param bool        $every_customer True to ignore customer role rules (the catalog overview);
	 *                                    false for the shopper's groups.
	 */
	public function requires_choices( \WC_Product $product, bool $every_customer = false ): bool {
		$key = ( $every_customer ? 'all' : $this->assignment->customer_id() ) . '|' . $product->get_id();
		if ( ! isset( $this->choices_memo[ $key ] ) ) {
			$this->choices_memo[ $key ] = $this->compute_requires_choices( $product, $every_customer );
		}
		return $this->choices_memo[ $key ];
	}

	/**
	 * Uncached requires_choices().
	 *
	 * @param \WC_Product $product        Product.
	 * @param bool        $every_customer True to ignore customer role rules.
	 */
	private function compute_requires_choices( \WC_Product $product, bool $every_customer ): bool {
		$context = $this->context( $product, [] ) ?? [];
		foreach ( $every_customer ? $this->product_groups( $product ) : $this->groups_for( $product ) as $group ) {
			$fields   = $this->fields_of( $group );
			$defaults = [];
			foreach ( $fields as $field ) {
				$defaults[ $field['id'] ] = $field['default'] ?? null;
			}
			$visible = $this->conditions->visibility( $fields, $defaults, $context );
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
	 * @param \WC_Product          $product  Product or variation being bought.
	 * @param array<mixed, mixed>  $raw      Input: [group_id => [field_id => value]] (unslashed).
	 * @param float|null           $base     Base unit price for price lines; null skips pricing.
	 * @param bool                 $stored   True for values read back from the cart (stale detection).
	 * @param float                $quantity Quantity being added, or the cart line's (price types may use it).
	 * @param array<string, mixed> $context  Condition source values (context(), item_context()).
	 * @param string|null          $moment   Why the values are checked, for `wpm_pcf_validate_value`:
	 *                                       a MOMENT_* constant. Null: stored when $stored, else add to cart.
	 */
	public function evaluate( \WC_Product $product, array $raw, ?float $base = null, bool $stored = false, float $quantity = 1.0, array $context = [], ?string $moment = null ): Selection {
		$moment = $moment ?? ( $stored ? self::MOMENT_STORED : self::MOMENT_ADD_TO_CART );
		$key    = $this->translations->language() . '|' . $this->assignment->customer_id() . '|' . $product->get_id() . '|' . md5( (string) wp_json_encode( [ $raw, $base, $stored, $quantity, $context, $moment ] ) );
		if ( isset( $this->memo[ $key ] ) ) {
			return $this->memo[ $key ];
		}

		$selection = new Selection();
		$groups    = $this->groups_for( $product );
		$known     = [];

		foreach ( $groups as $group ) {
			$known[ (string) $group->id ] = true;
			$group_raw                    = is_array( $raw[ $group->id ] ?? null ) ? $raw[ $group->id ] : [];
			$this->evaluate_group( $product, $group, $group_raw, $base, $stored, $quantity, $context, $moment, $selection );
		}

		if ( $stored ) {
			$skipped = null;
			foreach ( $raw as $group_id => $group_raw ) {
				if ( ! isset( $known[ (string) $group_id ] ) && ! empty( $group_raw ) ) {
					$selection->stale = true;
					// A group that applies to the product but not to this customer: added under another account.
					$skipped                    = $skipped ?? $this->assignment->customer_skipped( $product );
					$selection->account_changed = $selection->account_changed || in_array( (int) $group_id, $skipped, true );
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
	 * @param \WC_Product          $product   Product or variation being checked.
	 * @param Group                $group     Group.
	 * @param array<mixed, mixed>  $group_raw Raw values keyed by field id.
	 * @param float|null           $base      Base unit price, or null.
	 * @param bool                 $stored    Stored-values mode.
	 * @param float                $quantity  Quantity.
	 * @param array<string, mixed> $context   Condition source values.
	 * @param string               $moment    A MOMENT_* constant.
	 * @param Selection            $selection Result being built.
	 */
	private function evaluate_group( \WC_Product $product, Group $group, array $group_raw, ?float $base, bool $stored, float $quantity, array $context, string $moment, Selection $selection ): void {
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

		$visible = $this->conditions->visibility( $fields, $normalized, $context );
		$amounts = []; // Field id => its amount, for price types that use earlier fields.

		foreach ( $fields as $field ) {
			$id    = (string) $field['id'];
			$value = $normalized[ $id ];
			$type  = $this->types->get( (string) $field['type'] );

			if ( empty( $visible[ $id ] ) ) {
				// Hidden fields are ignored. A stored value for a now-hidden field means the
				// group changed after the item was added; a computed field's value never
				// comes from the input.
				if ( $stored && null !== $value && ! $type instanceof Computed_Field ) {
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

			$message = null === $type ? null : $type->validate( $value, $field );
			if ( null === $message ) {
				$message = self::validate_value( $value, $field, $moment, $product );
			}
			if ( null !== $message ) {
				$selection->errors[] = $this->error( $group, $field, $message );
				continue;
			}

			$selection->values[ $group->id ][ $id ] = $value;

			if ( null !== $base && null !== $type ) {
				$line = $this->line(
					$group,
					$field,
					$value,
					$base,
					[
						'values'   => $selection->values[ $group->id ],
						'amounts'  => $amounts,
						'quantity' => $quantity,
					]
				);
				if ( ! is_finite( $line['amount'] ) || ! is_finite( $line['once'] ) ) {
					// Never charge a price that can't be computed (a formula overflowing on a huge number).
					$selection->errors[] = $this->error( $group, $field, __( 'The price of this option can’t be calculated. Check the values you entered.', 'wpmelon-product-customization-fields' ) );
					continue;
				}
				$amounts[ $id ]     = $this->prices->round( $line['amount'] + $line['once'] );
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
	 * @param string|string[]      $value   Valid value.
	 * @param float                $base    Base unit price.
	 * @param array<string, mixed> $context The group's visible values so far, the amounts of the
	 *                                      fields before this one (both keyed by field id), and
	 *                                      the quantity: for price types that use them (Pro's formula).
	 * @return array<string, mixed>
	 */
	private function line( Group $group, array $field, $value, float $base, array $context ): array {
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
				] + $context
			);
			$charge      = Price_Calculator::charge( $price['price'] );
			$parts[]     = [
				'option_id' => $price['option_id'],
				'label'     => $price['label'],
				'amount'    => $part_amount,
				'charge'    => $charge,
				'spec'      => $price['price'],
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
	 * A rule owned by other code (Pro's choice limits and date rules) on a
	 * value its type found valid: the filter's message, or null.
	 *
	 * @param string|string[]      $value   Valid value.
	 * @param array<string, mixed> $field   Field schema.
	 * @param string               $moment  A MOMENT_* constant.
	 * @param \WC_Product          $product Product or variation being checked.
	 */
	private static function validate_value( $value, array $field, string $moment, \WC_Product $product ): ?string {
		/**
		 * Filters the error for a value its field type found valid. Return a
		 * translated message to refuse it, or null.
		 *
		 * @param string|null          $message Error so far (null).
		 * @param string|string[]      $value   Normalized value.
		 * @param array<string, mixed> $field   Field schema.
		 * @param string               $moment  `add_to_cart` (classic, AJAX, Store API, order again), `checkout`
		 *                                      (Cart_Handler::check_cart_items(): the cart page and checkout) or
		 *                                      `stored` (prices, cart display, order lines: never refuse a value
		 *                                      that only a clock makes stale here).
		 * @param \WC_Product          $product The product or variation being checked: the one being added, or
		 *                                      the cart line's (`$item['data']`) at `checkout` and `stored`.
		 */
		$message = apply_filters( 'wpm_pcf_validate_value', null, $value, $field, $moment, $product );
		return is_string( $message ) && '' !== $message ? $message : null;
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
