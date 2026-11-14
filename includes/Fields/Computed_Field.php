<?php
/**
 * Computed field contract.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A field whose value the server computes: it has no customer input, so it
 * is charged whenever it is visible (Pro's price formula).
 *
 * Its normalize() never returns null, whatever is posted. It is never
 * required and has no default or placeholder (the sanitizer forces these).
 * Conditions can hide it, but no condition can depend on it (the sanitizer
 * drops such rules). The product page renders its wrapper without a label; in
 * the cart and on the order its line shows the amount alone.
 */
interface Computed_Field extends Field_Type {

	/**
	 * Whether the product page's live total shows this field's amount on its
	 * own row (otherwise it counts in "Options").
	 *
	 * @param array<string, mixed> $field Field schema.
	 */
	public function shows_amount( array $field ): bool;
}
