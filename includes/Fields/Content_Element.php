<?php
/**
 * Content element contract.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A field type that only shows text on the product page (heading, paragraph).
 *
 * It has no input, no value and no price, is never required, and never
 * reaches the cart or the order. It can be shown or hidden by conditions, but
 * no condition can depend on it (the sanitizer drops such rules).
 */
interface Content_Element extends Field_Type {

	/**
	 * The element's markup, escaped (rendered inside the field wrapper).
	 *
	 * @param array<string, mixed> $field Field schema.
	 */
	public function render_element( array $field ): string;
}
