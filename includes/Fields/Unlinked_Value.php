<?php
/**
 * Marker for values that are never shown as links.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A field type whose values are shown as plain text on orders (admin order
 * screen, My Account, thank-you page, emails), never as links. WooCommerce
 * runs make_clickable() on order item meta after every display filter, which
 * turns an email address or a URL into a link; Order_Item_Handler shows these
 * values through Plain_Text::without_links().
 */
interface Unlinked_Value {
}
