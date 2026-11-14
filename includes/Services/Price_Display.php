<?php
/**
 * Option price display.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Turns option amounts (entered on the same tax basis as product prices) into
 * display amounts and plain-text labels.
 *
 * - The `shop` context follows "Display prices in the shop", the `cart`
 *   context follows "Display prices during cart and checkout".
 * - Amounts keep their sign: WooCommerce's tax helpers clamp negative prices
 *   to zero, so discounts are converted as absolute values.
 * - Text is plain (no HTML): block cart and checkout render item data as text.
 */
class Price_Display {

	/**
	 * Display amount of one unit amount, with the product's tax class.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param float       $amount  Amount on the price-entry basis.
	 * @param string      $context `shop` or `cart`.
	 */
	public function to_display( \WC_Product $product, float $amount, string $context = 'shop' ): float {
		if ( 0.0 === $amount ) {
			return 0.0;
		}
		$display = (float) wc_get_price_to_display(
			$product,
			[
				'price'           => abs( $amount ),
				'qty'             => 1,
				'display_context' => 'cart' === $context ? 'cart' : 'shop',
			]
		);
		return $amount < 0 ? -$display : $display;
	}

	/**
	 * Factor that converts entry-basis prices to display prices for a product
	 * (1.0 without taxes). The storefront preview multiplies by it, which is
	 * exact up to rounding because the tax maths is linear.
	 *
	 * @param \WC_Product $product Product or variation.
	 */
	public function display_ratio( \WC_Product $product ): float {
		$probe = 1000000.0;
		return round( $this->to_display( $product, $probe ) / $probe, 8 );
	}

	/**
	 * Plain-text money, e.g. "€4.50" or "-€2.25".
	 *
	 * @param float $amount Amount.
	 */
	public function money( float $amount ): string {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Signed plain-text money, e.g. "+€4.50" or "-€2.25".
	 *
	 * @param float $amount Amount.
	 */
	public function signed_money( float $amount ): string {
		return ( $amount < 0 ? '-' : '+' ) . $this->money( abs( $amount ) );
	}

	/**
	 * Plain-text suffix for an option or field price spec on the product page:
	 * " (+€4.50)", " (+10%)", " (+€5.00 one-time fee)" for a spec charged once
	 * per cart line, or "" when it costs nothing. Another type with a non-zero
	 * amount gets the text of `wpm_pcf_price_suffix` (Pro: " (+€0.50 per
	 * letter)"), or "" when nothing answers.
	 *
	 * @param \WC_Product          $product Product.
	 * @param array<string, mixed> $spec    Price spec.
	 */
	public function spec_suffix( \WC_Product $product, array $spec ): string {
		$type   = (string) ( $spec['type'] ?? 'none' );
		$amount = (float) ( $spec['amount'] ?? 0 );
		if ( 0.0 === $amount ) {
			return '';
		}
		if ( 'flat' === $type ) {
			$text = $this->signed_money( $this->to_display( $product, $amount ) );
		} elseif ( 'percent' === $type ) {
			$percent = ltrim( trim( (string) ( $spec['amount'] ?? '' ) ), '+-' );
			$text    = ( $amount < 0 ? '-' : '+' ) . wc_format_localized_decimal( $percent ) . '%';
		} elseif ( 'none' !== $type ) {
			/**
			 * Filters the text after a field's or option's label for a price type
			 * Free doesn't format (plain text, without the brackets; '' shows
			 * nothing). Only asked for a spec with a non-zero amount.
			 *
			 * @param string               $text    Text, '' by default.
			 * @param array<string, mixed> $spec    Price spec.
			 * @param \WC_Product          $product Product.
			 */
			$text = apply_filters( 'wpm_pcf_price_suffix', '', $spec, $product );
			return is_string( $text ) && '' !== $text ? ' (' . $text . ')' : '';
		} else {
			return '';
		}
		return ' (' . ( Price_Calculator::CHARGE_LINE === Price_Calculator::charge( $spec ) ? $this->once_text( $text ) : $text ) . ')';
	}

	/**
	 * Plain-text suffix for computed amounts in the cart or an order:
	 * " (+€4.50)", " (+€5.00 one-time fee)", both as " (+€4.50, +€5.00
	 * one-time fee)", or "" when both are zero. Notes follow the amounts
	 * (" (+€3.50, 12 letters)"); with no amount there is no suffix at all.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param float       $amount  Unit amount on the price-entry basis.
	 * @param float       $once    Once-per-line amount on the price-entry basis.
	 * @param string[]    $notes   Plain-text notes (notes()).
	 */
	public function amount_suffix( \WC_Product $product, float $amount, float $once = 0.0, array $notes = [] ): string {
		$parts = [];
		if ( 0.0 !== $amount ) {
			$parts[] = $this->signed_money( $this->to_display( $product, $amount, 'cart' ) );
		}
		if ( 0.0 !== $once ) {
			$parts[] = $this->once_text( $this->signed_money( $this->to_display( $product, $once, 'cart' ) ) );
		}
		return [] === $parts ? '' : ' (' . implode( ', ', array_merge( $parts, $notes ) ) . ')';
	}

	/**
	 * Notes shown after a line's amounts in the cart, checkout, order and
	 * emails, from `wpm_pcf_price_notes` (Pro: "12 letters"). Non-empty
	 * strings only.
	 *
	 * @param array<string, mixed> $line Line from Selection_Resolver::evaluate().
	 * @return string[]
	 */
	public function notes( array $line ): array {
		/**
		 * Filters the notes after a line's amounts: short plain-text strings,
		 * such as why the amount is what it is ("12 letters").
		 *
		 * @param string[]             $notes Notes, none by default.
		 * @param array<string, mixed> $line  Line: group_id, field_id, type, label, value, parts (each with its spec), amount, once.
		 */
		$notes = apply_filters( 'wpm_pcf_price_notes', [], $line );
		return is_array( $notes ) ? array_values( array_filter( $notes, static fn( $note ): bool => is_string( $note ) && '' !== $note ) ) : [];
	}

	/**
	 * Plain-text amounts of a computed line (a price formula) in the cart or an
	 * order, where the amount is the whole value: "€27.00", "-€2.00", "€5.00
	 * one-time fee", both as "€27.00, €5.00 one-time fee", or "€0.00".
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param float       $amount  Unit amount on the price-entry basis.
	 * @param float       $once    Once-per-line amount on the price-entry basis.
	 */
	public function amount_text( \WC_Product $product, float $amount, float $once = 0.0 ): string {
		$parts = [];
		if ( 0.0 !== $amount || 0.0 === $once ) {
			$parts[] = $this->money( $this->to_display( $product, $amount, 'cart' ) );
		}
		if ( 0.0 !== $once ) {
			$parts[] = $this->once_text( $this->money( $this->to_display( $product, $once, 'cart' ) ) );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Translated template for an amount charged once per cart line; the
	 * storefront runtime gets it too, for labels it rewrites.
	 */
	public static function once_template(): string {
		/* translators: %s: signed amount charged once per cart line, e.g. +€5.00 or +10%. */
		return __( '%s one-time fee', 'wpmelon-product-customization-fields' );
	}

	/**
	 * "+€5.00 one-time fee".
	 *
	 * @param string $amount Signed plain-text amount.
	 */
	private function once_text( string $amount ): string {
		return sprintf( self::once_template(), $amount );
	}
}
