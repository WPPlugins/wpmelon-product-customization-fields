<?php
/**
 * Result of evaluating option input for a product.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Outcome of Selection_Resolver::evaluate().
 */
final class Selection {

	/**
	 * Clean values of visible, filled, valid fields: [group_id => [field_id => value]].
	 * This is what the cart stores.
	 *
	 * @var array<int, array<string, string|string[]>>
	 */
	public array $values = [];

	/**
	 * Validation errors: group_id, field_id, label, message.
	 *
	 * @var array<int, array{group_id: int, field_id: string, label: string, message: string}>
	 */
	public array $errors = [];

	/**
	 * One line per stored value, with its unit amount (`amount`) and its
	 * once-per-line amount (`once`); only when a base price was given.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $lines = [];

	/**
	 * Sum of the line amounts charged per unit (what the line's unit price includes).
	 *
	 * @var float
	 */
	public float $total = 0.0;

	/**
	 * Sum of the line amounts charged once per cart line (one-time fees).
	 *
	 * @var float
	 */
	public float $once = 0.0;

	/**
	 * True when stored input no longer matches the current groups (a group,
	 * field or visibility changed since it was added to the cart).
	 *
	 * @var bool
	 */
	public bool $stale = false;

	/**
	 * True when stale because a group the line has values for doesn't apply to
	 * this customer (its customer role rule leaves them out): the shopper logged
	 * in or out since adding it.
	 *
	 * @var bool
	 */
	public bool $account_changed = false;

	/**
	 * Whether there are no errors.
	 */
	public function is_valid(): bool {
		return [] === $this->errors;
	}
}
