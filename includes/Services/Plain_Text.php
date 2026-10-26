<?php
/**
 * Plain text in WooCommerce's HTML surfaces.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Escapes stored plain text for the places where WooCommerce treats item data
 * and item meta as HTML (cart and checkout rows, the Store API, order item
 * meta in the admin, My Account and emails). WooCommerce runs those values
 * through wp_kses_post(), which would turn an unclosed `<img src=…` typed by a
 * customer into a real element; escaped text stays text.
 *
 * Only `&`, `<` and `>` are encoded (no numeric entities): plain-text emails
 * decode exactly these back (WC_Email::$plain_search) and drop any other
 * entity.
 *
 * Customer text (text and textarea values) is literal, so an entity the
 * customer typed ("&lt;") is encoded again and shows as typed. Merchant text
 * (option labels) is stored the way sanitize_text_field() leaves it ("Size
 * &lt;10"), so its existing entities are kept.
 */
final class Plain_Text {

	/**
	 * Plain text as HTML text content.
	 *
	 * @param string $text    Plain text.
	 * @param bool   $literal True for customer text: existing entities are encoded too.
	 */
	public static function to_html( string $text, bool $literal = false ): string {
		return htmlspecialchars( $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8', $literal );
	}

	/**
	 * Escaped text that make_clickable() leaves alone: an empty `<span>` before
	 * every "@" and inside every "://". make_clickable() looks for an address
	 * or a URL in each run of text between tags, so it finds neither; browsers
	 * show and copy the same text, and plain-text emails strip the tags.
	 *
	 * @param string $html Text escaped by to_html().
	 */
	public static function without_links( string $html ): string {
		return str_replace( [ '@', '://' ], [ '<span></span>@', ':<span></span>//' ], $html );
	}
}
