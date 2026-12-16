<?php
/**
 * Option selections on order line items.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Order;

use WPMelon\PCF\Cart\Cart_Fees;
use WPMelon\PCF\Cart\Cart_Handler;
use WPMelon\PCF\Fields\Computed_Field;
use WPMelon\PCF\Fields\File_Field;
use WPMelon\PCF\Fields\Text_Field;
use WPMelon\PCF\Fields\Unlinked_Value;
use WPMelon\PCF\Plugin;
use WPMelon\PCF\Services\Plain_Text;
use WPMelon\PCF\Services\Upload_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the selections to the order line item when the order is created
 * (classic and block checkout both fire
 * `woocommerce_checkout_create_order_line_item`):
 *
 * - one visible meta per filled field, key = field label, value = display
 *   value + price, e.g. "Premium (+€4.50)". WooCommerce shows these in the
 *   admin order view, emails, My Account and most invoice plugins;
 * - one hidden `_wpm_pcf` snapshot with ids, labels, raw values, amounts,
 *   the price spec of each part (a formula's expression) and the price
 *   basis, for support, "Order again" and future features. Its amounts are
 *   as the merchant set them; `display_factor` is the price filter's
 *   conversion that the visible amounts include (1 without one).
 *
 * A computed line (price formula) has no value of its own: its visible meta
 * is the amount alone, e.g. "Glass cut to size: €27.00".
 *
 * The visible meta holds plain text. WooCommerce displays item meta through
 * wp_kses_post(), so display_meta_value() escapes our values first; values of
 * Unlinked_Value fields (email, URL, phone, time) are also kept away from
 * make_clickable() (Plain_Text::without_links()).
 *
 * Uploaded files move from pending to order storage here; file lines carry
 * the file's name, MIME type and size in the snapshot (customers only ever
 * see the name).
 *
 * One-time fees (Cart_Fees) become WooCommerce fee items on their own; each
 * gets a hidden `_wpm_pcf_fee` meta naming the product, group and field it
 * came from. The line's visible meta marks the amount as a one-time fee.
 */
class Order_Item_Handler {

	/**
	 * Hidden snapshot meta key.
	 */
	public const META = '_wpm_pcf';

	/**
	 * Hidden meta on fee items created from a one-time fee.
	 */
	public const FEE_META = '_wpm_pcf_fee';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'add_line_item_meta' ], 10, 4 );
		add_action( 'woocommerce_checkout_create_order_fee_item', [ $this, 'add_fee_item_meta' ], 10, 3 );
		add_action( 'woocommerce_checkout_order_created', [ $this, 'claim_files' ] );
		add_filter( 'woocommerce_hidden_order_itemmeta', [ $this, 'hide_snapshot' ] );
		add_filter( 'woocommerce_order_item_display_meta_value', [ $this, 'display_meta_value' ], 10, 3 );
		add_filter( 'woocommerce_order_again_cart_item_data', [ $this, 'order_again' ], 10, 2 );
	}

	/**
	 * Adds the visible meta and the snapshot to a new line item.
	 *
	 * @param mixed $item          Order line item.
	 * @param mixed $cart_item_key Cart item key.
	 * @param mixed $values        Cart item.
	 * @param mixed $order         Order being created.
	 */
	public function add_line_item_meta( $item, $cart_item_key, $values, $order = null ): void {
		if ( ! $item instanceof \WC_Order_Item_Product || ! is_array( $values ) || ! ( $values['data'] ?? null ) instanceof \WC_Product ) {
			return;
		}
		$raw = Cart_Handler::stored_values( $values );
		if ( [] === $raw ) {
			return;
		}

		$product   = $values['data'];
		$base      = $this->plugin->cart_pricing()->base_price( $product );
		$selection = $this->plugin->selections()->evaluate( $product, $raw, $base, true, Cart_Handler::quantity( $values ), $this->plugin->selections()->item_context( $values ) );
		$display   = $this->plugin->price_display();
		$factor    = $this->plugin->cart_pricing()->display_factor( $product );
		$lines     = [];
		$stored    = $selection->values;
		$order_id  = $order instanceof \WC_Order ? $order->get_id() : 0;

		foreach ( $selection->lines as $line ) {
			$type = $this->plugin->field_types()->get( (string) $line['type'] );
			// Visible amounts are converted like the line; the snapshot keeps them unconverted.
			$amount = (float) $line['amount'] * $factor;
			$once   = (float) $line['once'] * $factor;
			$text   = $type instanceof Computed_Field
				? $display->amount_text( $product, $amount, $once )
				: (string) $line['display'] . $display->amount_suffix( $product, $amount, $once, $display->notes( $line ) );
			$item->add_meta_data( (string) $line['label'], $text );
			$entry = [
				'group_id' => (int) $line['group_id'],
				'field_id' => (string) $line['field_id'],
				'type'     => (string) $line['type'],
				'label'    => (string) $line['label'],
				'value'    => $line['value'],
				'display'  => (string) $line['display'],
				'text'     => $text,
				'amount'   => wc_format_decimal( (float) $line['amount'] ),
				'once'     => wc_format_decimal( (float) $line['once'] ),
				'parts'    => array_map(
					static fn( array $part ): array => [
						'option_id' => $part['option_id'],
						'label'     => (string) $part['label'],
						'amount'    => wc_format_decimal( (float) $part['amount'] ),
						'charge'    => (string) $part['charge'],
						'spec'      => (array) $part['spec'],
					],
					(array) $line['parts']
				),
			];

			if ( $type instanceof File_Field ) {
				$record   = $type->record( $line['value'] );
				$attached = null === $record ? null : $this->plugin->uploads()->attach_to_order( $line['value'], $order_id );
				if ( null !== $attached ) {
					// The order's own file (a copy when the token already belonged to another order).
					$entry['value']                                   = $attached;
					$stored[ $line['group_id'] ][ $line['field_id'] ] = $attached;
					$entry['file']                                    = [
						'token' => $attached,
						'name'  => (string) $record['name'],
						'mime'  => (string) $record['mime'],
						'size'  => (int) $record['size'],
					];
				}
			}
			$lines[] = $entry;
		}

		$item->add_meta_data(
			self::META,
			[
				'v'                  => 1,
				'values'             => $stored,
				'lines'              => $lines,
				'base'               => wc_format_decimal( $base ),
				'total'              => wc_format_decimal( $selection->total ),
				'once'               => wc_format_decimal( $selection->once ),
				'prices_include_tax' => wc_prices_include_tax(),
				'display_factor'     => wc_format_decimal( $factor ),
			],
			true
		);
	}

	/**
	 * Records where a one-time fee came from on its order fee item.
	 *
	 * @param mixed $item    Order fee item.
	 * @param mixed $fee_key Cart fee key.
	 * @param mixed $fee     Cart fee (Cart_Fees sets its origin in Cart_Fees::PROP).
	 */
	public function add_fee_item_meta( $item, $fee_key, $fee ): void {
		$origin = is_object( $fee ) ? ( $fee->{Cart_Fees::PROP} ?? null ) : null;
		if ( ! $item instanceof \WC_Order_Item_Fee || ! is_array( $origin ) ) {
			return;
		}
		$item->add_meta_data(
			self::FEE_META,
			[
				'v'          => 1,
				'product_id' => (int) ( $origin['product_id'] ?? 0 ),
				'group_id'   => (int) ( $origin['group_id'] ?? 0 ),
				'field_id'   => (string) ( $origin['field_id'] ?? '' ),
			],
			true
		);
	}

	/**
	 * Tells upload storage which order the new order's files belong to, once
	 * the classic checkout has saved it (its line items are created before the
	 * order has an id).
	 *
	 * @param mixed $order Order.
	 */
	public function claim_files( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$tokens = [];
		foreach ( $order->get_items() as $item ) {
			$tokens = array_merge( $tokens, array_keys( self::files_of( $item ) ) );
		}
		if ( [] !== $tokens ) {
			$this->plugin->uploads()->claim_for_order( $tokens, $order->get_id() );
		}
	}

	/**
	 * Uploaded files of an order line item: token => name, mime, size.
	 *
	 * @param \WC_Order_Item $item Order item.
	 * @return array<string, array<string, mixed>>
	 */
	public static function files_of( \WC_Order_Item $item ): array {
		$snapshot = $item->get_meta( self::META );
		$files    = [];
		foreach ( is_array( $snapshot ) ? (array) ( $snapshot['lines'] ?? [] ) : [] as $line ) {
			$file = is_array( $line ) ? ( $line['file'] ?? null ) : null;
			if ( is_array( $file ) && Upload_Service::is_token( $file['token'] ?? null ) ) {
				$files[ (string) $file['token'] ] = $file;
			}
		}
		return $files;
	}

	/**
	 * The snapshot line of a field on an order line item.
	 *
	 * @param \WC_Order_Item_Product $item     Order line item.
	 * @param string                 $field_id Field ID.
	 * @param int|null               $group_id Group ID, or null for the first line with that field.
	 * @return array<string, mixed>|null
	 */
	public static function field_line( \WC_Order_Item_Product $item, string $field_id, ?int $group_id = null ): ?array {
		$snapshot = $item->get_meta( self::META );
		foreach ( is_array( $snapshot ) ? (array) ( $snapshot['lines'] ?? [] ) : [] as $line ) {
			if ( is_array( $line ) && ( $line['field_id'] ?? null ) === $field_id && ( null === $group_id || ( $line['group_id'] ?? null ) === $group_id ) ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * Escapes our visible meta for display. WooCommerce runs the result through
	 * wpautop(), make_clickable() and wp_kses_post() (admin order view, My
	 * Account, emails); escaped text cannot become an element there, and the
	 * plain-text emails decode `&lt;`, `&gt;` and `&amp;` back.
	 *
	 * A meta is ours when its key and value match a snapshot line; a value the
	 * merchant edited afterwards is left to WooCommerce. WooCommerce passes the
	 * meta rawurldecode()d, so a stored "%20" would read as a space: the
	 * snapshot's own text is shown instead.
	 *
	 * WooCommerce runs make_clickable() on this value, and wc_display_item_meta()
	 * runs it again; values of Unlinked_Value fields carry an empty element that
	 * keeps both from finding an address or a URL.
	 *
	 * @param mixed $display_value Value after wp_kses_post().
	 * @param mixed $meta          Meta (WC_Meta_Data: key, value).
	 * @param mixed $item          Order item.
	 * @return mixed
	 */
	public function display_meta_value( $display_value, $meta, $item ) {
		$line = $this->snapshot_line( $item, $meta );
		return null === $line ? $display_value : $this->line_html( $line );
	}

	/**
	 * The snapshot line a visible meta belongs to, matched by key and value
	 * (as stored, or as WooCommerce rawurldecode()s them for display).
	 *
	 * @param mixed $item Order item.
	 * @param mixed $meta Meta or formatted meta (key, value).
	 * @return array<string, mixed>|null
	 */
	private function snapshot_line( $item, $meta ): ?array {
		if ( ! $item instanceof \WC_Order_Item_Product || ! is_object( $meta ) || ! is_string( $meta->key ?? null ) || ! is_string( $meta->value ?? null ) ) {
			return null;
		}
		$snapshot = $item->get_meta( self::META );
		foreach ( is_array( $snapshot ) ? (array) ( $snapshot['lines'] ?? [] ) : [] as $line ) {
			if ( ! is_array( $line ) || ! is_string( $line['label'] ?? null ) || ! is_string( $line['text'] ?? null ) ) {
				continue;
			}
			if ( in_array( $meta->key, [ $line['label'], rawurldecode( $line['label'] ) ], true ) && in_array( $meta->value, [ $line['text'], rawurldecode( $line['text'] ) ], true ) ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * A snapshot line's visible text as HTML text content.
	 *
	 * @param array<string, mixed> $line Snapshot line.
	 */
	private function line_html( array $line ): string {
		$type = $this->plugin->field_types()->get( (string) ( $line['type'] ?? '' ) );
		// Customer text (text, textarea, email, URL, phone) is literal; option labels keep their entities.
		$html = Plain_Text::to_html( (string) $line['text'], $type instanceof Text_Field );
		return $type instanceof Unlinked_Value ? Plain_Text::without_links( $html ) : $html;
	}

	/**
	 * Snapshot values with each file token replaced by a fresh copy (the
	 * original token stays when its file is gone; validation then asks for a
	 * new upload).
	 *
	 * @param array<string, mixed> $snapshot Line item snapshot.
	 * @return array<mixed, mixed>
	 */
	private function copy_files( array $snapshot ): array {
		$values = (array) $snapshot['values'];
		foreach ( (array) ( $snapshot['lines'] ?? [] ) as $line ) {
			$file = is_array( $line ) ? ( $line['file'] ?? null ) : null;
			if ( ! is_array( $file ) || ! isset( $values[ $line['group_id'] ?? '' ][ $line['field_id'] ?? '' ] ) ) {
				continue;
			}
			$copy = $this->plugin->uploads()->copy_for_cart(
				$file['token'] ?? null,
				[
					'name'     => $file['name'] ?? '',
					'mime'     => $file['mime'] ?? '',
					'group_id' => $line['group_id'],
					'field_id' => $line['field_id'],
				]
			);
			if ( null !== $copy ) {
				$values[ $line['group_id'] ][ $line['field_id'] ] = $copy;
			}
		}
		return $values;
	}

	/**
	 * The variation attributes an order line was bought with, as WooCommerce
	 * rebuilds them for "Order again" (`attribute_<slug>` => value).
	 *
	 * @param \WC_Order_Item_Product $item Order line item.
	 * @return array<string, string>
	 */
	private static function bought_attributes( \WC_Order_Item_Product $item ): array {
		$attributes = [];
		foreach ( $item->get_meta_data() as $meta ) {
			$key   = (string) $meta->key;
			$value = is_scalar( $meta->value ) ? (string) $meta->value : '';
			if ( taxonomy_is_product_attribute( $key ) ) {
				$attributes[ 'attribute_' . sanitize_title( $key ) ] = sanitize_title( $value );
			} elseif ( meta_is_product_attribute( $key, $value, $item->get_product_id() ) ) {
				$attributes[ 'attribute_' . sanitize_title( $key ) ] = html_entity_decode( wc_clean( $value ), ENT_QUOTES, get_bloginfo( 'charset' ) );
			}
		}
		return $attributes;
	}

	/**
	 * Keeps the snapshot and the fee origin out of the admin item meta list.
	 *
	 * @param mixed $keys Hidden meta keys.
	 * @return mixed
	 */
	public function hide_snapshot( $keys ) {
		if ( is_array( $keys ) ) {
			$keys[] = self::META;
			$keys[] = self::FEE_META;
		}
		return $keys;
	}

	/**
	 * "Order again" re-adds the line with its selections, re-evaluated against
	 * the current groups and the variation attributes the line was bought with.
	 * Each uploaded file is copied to a new upload in the
	 * current session, so the new order owns its own file. WooCommerce then runs add-to-cart validation (which
	 * rejects the line when a required field is now missing) but not
	 * `woocommerce_add_cart_item_data`, so only clean values are passed on.
	 *
	 * @param mixed $cart_item_data Cart item data.
	 * @param mixed $item           Order line item.
	 * @return mixed
	 */
	public function order_again( $cart_item_data, $item ) {
		if ( ! is_array( $cart_item_data ) || ! $item instanceof \WC_Order_Item_Product ) {
			return $cart_item_data;
		}
		$snapshot = $item->get_meta( self::META );
		$product  = $item->get_product();
		if ( ! is_array( $snapshot ) || ! is_array( $snapshot['values'] ?? null ) || ! $product instanceof \WC_Product ) {
			return $cart_item_data;
		}

		$selections = $this->plugin->selections();
		$values     = $selections->evaluate( $product, $this->copy_files( $snapshot ), null, false, 1.0, $selections->context( $product, self::bought_attributes( $item ) ) ?? [] )->values;
		if ( [] !== $values ) {
			$cart_item_data[ Cart_Handler::KEY ] = [
				'v'      => 1,
				'values' => $values,
			];
		}
		return $cart_item_data;
	}
}
