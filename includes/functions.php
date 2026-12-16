<?php
/**
 * Public functions for other plugins and custom code.
 *
 * Their names, parameters and return values are a public contract: extend
 * them, never change them.
 *
 * @package WPMelon\PCF
 */

defined( 'ABSPATH' ) || exit;

/**
 * A customer's answer to one field, from an order line.
 *
 * Example: `$name = wpm_pcf_get_item_value( $item, 'f_abc123' );`
 *
 * Reads what was saved when the order was placed, so it works for old orders
 * too, whatever happened to the option group since. Later hand edits of the
 * order line's visible options don't change it.
 *
 * - `value`: text, numbers, dates (2026-12-24) and times as saved; the option
 *   ID for a choice; a list of option IDs for checkboxes; an internal token,
 *   not a link, for a file.
 * - `display`: what the order shows, without the price: the choice's label
 *   (checkbox labels joined with ", "), the formatted date, the file's name.
 *
 * Both are plain text: escape them for the place you print them in.
 *
 * @param mixed    $item     Order line (`WC_Order_Item_Product`), e.g. from `$order->get_items()`.
 * @param string   $field_id Field ID, shown at the bottom of the field's settings.
 * @param string   $format   'value' (default) or 'display'; anything else reads as 'value'.
 * @param int|null $group_id Option group ID, for two groups that share a field ID (a duplicated or imported group keeps them); null for the first match.
 * @return string|string[]|null Null when the line has no answer for the field: left empty, hidden by a condition, or not on this product.
 */
function wpm_pcf_get_item_value( mixed $item, string $field_id, string $format = 'value', ?int $group_id = null ): string|array|null {
	if ( ! $item instanceof \WC_Order_Item_Product ) {
		return null;
	}
	$line = \WPMelon\PCF\Order\Order_Item_Handler::field_line( $item, $field_id, $group_id );
	if ( null === $line ) {
		return null;
	}
	if ( 'display' !== $format ) {
		$value = $line['value'] ?? null;
		return is_string( $value ) || is_array( $value ) ? $value : null;
	}

	$display = $line['display'] ?? null;
	if ( ! is_string( $display ) ) {
		return null;
	}
	// Customer text is literal; option labels are stored with entities ("Size &lt;10"), which the order shows decoded.
	$type = \WPMelon\PCF\Plugin::instance()->field_types()->get( is_string( $line['type'] ?? null ) ? $line['type'] : '' );
	return $type instanceof \WPMelon\PCF\Fields\Text_Field ? $display : html_entity_decode( $display, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}
