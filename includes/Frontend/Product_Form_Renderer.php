<?php
/**
 * Option fields on the product page.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Frontend;

use WPMelon\PCF\Fields\Abstract_Choice_Field;
use WPMelon\PCF\Fields\Computed_Field;
use WPMelon\PCF\Fields\Content_Element;
use WPMelon\PCF\Fields\File_Field;
use WPMelon\PCF\Model\Group;
use WPMelon\PCF\Plugin;
use WPMelon\PCF\Services\Condition_Evaluator;
use WPMelon\PCF\Services\Price_Calculator;
use WPMelon\PCF\Services\Price_Display;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the option fields inside the add-to-cart form.
 *
 * `woocommerce_before_add_to_cart_button` fires for simple and variable
 * products in classic themes, the `add-to-cart-form` block and the Add to Cart
 * + Options block (which switches to a native form POST when it finds our
 * inputs). The markup works without JavaScript; the storefront runtime adds
 * conditional visibility, the live total and required hints. Everything it
 * needs is in the JSON block printed with the fields.
 */
class Product_Form_Renderer {

	/**
	 * Name of the posted values: wpm_pcf[<group_id>][<field_id>].
	 */
	public const INPUT = 'wpm_pcf';

	/**
	 * Hidden marker holding the product id of the rendered form.
	 */
	public const MARKER = 'wpm_pcf_product';

	/**
	 * Plugin.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Forms rendered so far per product id (unique DOM ids when a product renders twice).
	 *
	 * @var array<int, int>
	 */
	private array $instances = [];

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
		add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'output' ] );
	}

	/**
	 * Prints the fields for the global product.
	 */
	public function output(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$html = $this->render( $product );
		if ( '' === $html ) {
			return;
		}
		Frontend_Assets::enqueue( $product );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped where it is built.
	}

	/**
	 * Markup for a product's option fields ('' when it has none).
	 *
	 * @param \WC_Product $product Simple or variable product.
	 */
	public function render( \WC_Product $product ): string {
		$groups = $this->plugin->selections()->groups_for( $product );
		if ( [] === $groups ) {
			return '';
		}

		$product_id = $product->get_id();
		$instance   = ( $this->instances[ $product_id ] ?? 0 ) + 1;
		$prefix     = 'wpm-pcf-' . $product_id . ( $instance > 1 ? '-' . $instance : '' );

		$this->instances[ $product_id ] = $instance;
		$posted                         = self::posted_values( $product_id ) ?? self::start_values( $product );
		$context                        = $this->plugin->selections()->context( $product, self::chosen_attributes( $product ) ) ?? [];

		$html = sprintf(
			'<div class="wpm-pcf" data-wpm-pcf="%1$d"><input type="hidden" name="%2$s" value="%1$d" />',
			$product_id,
			esc_attr( self::MARKER )
		);

		foreach ( $groups as $group ) {
			$html .= $this->render_group( $product, $group, $posted, $prefix, $context );
		}

		$html .= '<div class="wpm-pcf-totals" aria-live="polite" hidden></div>';
		$html .= sprintf(
			'<script type="application/json" class="wpm-pcf-config">%s</script>',
			wp_json_encode( $this->config( $product, $groups, $context ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE )
		);

		return $html . '</div>';
	}

	/**
	 * Option values of the product form POST, when its marker names the
	 * expected product: [group_id => [field_id => raw value]] (unslashed, not
	 * yet normalized), or null when the POST is not for that product.
	 *
	 * Used to re-fill the form after a failed add-to-cart and by Cart_Handler
	 * when the product is added. WooCommerce's add-to-cart form has no nonce;
	 * every value is normalized and validated per field type before use, and
	 * escaped on output.
	 *
	 * @param int $expected_id Product (parent) id the form was rendered for.
	 * @return array<mixed, mixed>|null
	 */
	public static function posted_values( int $expected_id ): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- see above.
		if ( ! isset( $_POST[ self::MARKER ] ) || absint( $_POST[ self::MARKER ] ) !== $expected_id ) {
			return null;
		}
		$posted = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] ) ? wp_unslash( $_POST[ self::INPUT ] ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalized per field type.
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return is_array( $posted ) ? $posted : [];
	}

	/**
	 * Values the form starts with when nothing was posted for it, from
	 * `wpm_pcf_form_values` (Pro: the cart line being changed), or null for
	 * the field defaults. Same shape as posted_values(); each value is
	 * normalized by its field type before it is printed.
	 *
	 * @param \WC_Product $product Product whose options render.
	 * @return array<mixed, mixed>|null
	 */
	private static function start_values( \WC_Product $product ): ?array {
		/**
		 * Filters the values the option form starts with when nothing was
		 * posted for it: [group_id => [field_id => raw value]], or null for the
		 * field defaults. Values re-posted after a failed add-to-cart win.
		 *
		 * @param array<mixed, mixed>|null $values  Null (field defaults).
		 * @param \WC_Product              $product Product whose options render.
		 */
		$values = apply_filters( 'wpm_pcf_form_values', null, $product );
		return is_array( $values ) ? $values : null;
	}

	/**
	 * Variation attributes the form starts with, as WooCommerce preselects
	 * them (`wc_dropdown_variation_attribute_options()` reads the request):
	 * `attribute_*` from the URL or the re-posted form, over the product's
	 * defaults (`attribute_<slug>` => value). The storefront runtime reads the
	 * live picks; this only sets the visibility the page is printed with.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, string>
	 */
	private static function chosen_attributes( \WC_Product $product ): array {
		$chosen = [];
		foreach ( $product->get_default_attributes() as $name => $value ) {
			$chosen[ 'attribute_' . sanitize_title( (string) $name ) ] = (string) $value;
		}
		// What $_REQUEST holds (POST over GET), read explicitly.
		// phpcs:disable WordPress.Security.NonceVerification -- only read to preselect, like WooCommerce's selects; normalized by the condition source.
		foreach ( [ $_GET, $_POST ] as $request ) {
			foreach ( $request as $key => $value ) {
				if ( is_string( $key ) && str_starts_with( $key, 'attribute_' ) && is_scalar( $value ) ) {
					$chosen[ sanitize_title( $key ) ] = sanitize_text_field( wp_unslash( (string) $value ) );
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification
		return $chosen;
	}

	/**
	 * One group's fields.
	 *
	 * @param \WC_Product                         $product Product.
	 * @param Group                               $group   Group.
	 * @param array<mixed, mixed>|null            $posted  Re-posted or starting values, or null for defaults.
	 * @param string                              $prefix  DOM id prefix.
	 * @param array<string, array<string, mixed>> $context Condition source values.
	 */
	private function render_group( \WC_Product $product, Group $group, ?array $posted, string $prefix, array $context ): string {
		$types  = $this->plugin->field_types();
		$fields = $this->plugin->selections()->fields_of( $group );
		$values = [];

		foreach ( $fields as $field ) {
			$type = $types->get( (string) $field['type'] );
			if ( null === $posted ) {
				$raw = $field['default'] ?? null;
			} else {
				$raw = is_array( $posted[ $group->id ] ?? null ) ? ( $posted[ $group->id ][ $field['id'] ] ?? null ) : null;
			}
			$values[ $field['id'] ] = null === $type ? null : $type->normalize( $raw, $field );
		}

		$visible = $this->plugin->conditions()->visibility( $fields, $values, $context );
		$html    = sprintf( '<div class="wpm-pcf-group" data-group="%d">', $group->id );

		foreach ( $fields as $field ) {
			$html .= $this->render_field( $product, $group, $field, $values[ $field['id'] ], ! empty( $visible[ $field['id'] ] ), $prefix );
		}

		return $html . '</div>';
	}

	/**
	 * One field: label or legend, description, control and error slot.
	 *
	 * @param \WC_Product          $product Product.
	 * @param Group                $group   Group.
	 * @param array<string, mixed> $field   Field schema.
	 * @param string|string[]|null $value   Current value.
	 * @param bool                 $visible Initial visibility.
	 * @param string               $prefix  DOM id prefix.
	 */
	private function render_field( \WC_Product $product, Group $group, array $field, $value, bool $visible, string $prefix ): string {
		$type = $this->plugin->field_types()->get( (string) $field['type'] );
		if ( null === $type ) {
			return '';
		}

		if ( $type instanceof Content_Element ) {
			// Text only: no label, input or error slot; conditions can still hide it.
			return sprintf(
				'<div class="wpm-pcf-field wpm-pcf-field--%1$s" data-field="%2$s" data-type="%1$s"%3$s>%4$s</div>',
				esc_attr( (string) $field['type'] ),
				esc_attr( (string) $field['id'] ),
				$visible ? '' : ' hidden',
				$type->render_element( $field )
			);
		}

		if ( $type instanceof Computed_Field ) {
			// No input: the live total shows its amount; conditions can still hide it.
			return sprintf(
				'<div class="wpm-pcf-field wpm-pcf-field--%1$s wpm-pcf-field--computed" data-field="%2$s" data-type="%1$s"%3$s>%4$s</div>',
				esc_attr( (string) $field['type'] ),
				esc_attr( (string) $field['id'] ),
				$visible ? '' : ' hidden',
				$type->render_control( $field, $value, [] )
			);
		}

		$display     = $this->plugin->price_display();
		$dom_id      = $prefix . '-' . $group->id . '-' . $field['id'];
		$required    = ! empty( $field['required'] );
		$description = (string) ( $field['description'] ?? '' );
		$desc_id     = '' !== $description ? $dom_id . '-desc' : '';
		$hint        = self::hint( $field, $product );
		$hint_id     = '' !== $hint ? $dom_id . '-hint' : '';
		$error_id    = $dom_id . '-error';
		$as_group    = $type instanceof Abstract_Choice_Field ? $type->renders_group() : false;

		$ctx = [
			'name'        => sprintf( '%s[%d][%s]', self::INPUT, $group->id, $field['id'] ),
			'id'          => $dom_id,
			'describedby' => trim( implode( ' ', array_filter( [ $desc_id, $hint_id, $error_id ] ) ) ),
			'required'    => $required,
			// Flat amounts are shown with the product's tax class. On a variable
			// product that is the parent's until a variation is chosen; the
			// runtime then rewrites every label carrying data-flat.
			'suffix'      => static function ( $spec ) use ( $display, $product ): string {
				$spec = is_array( $spec ) ? $spec : [];
				$text = $display->spec_suffix( $product, $spec );
				return '' === $text ? '' : '<span class="wpm-pcf-price"' . self::flat_attribute( $spec ) . '>' . esc_html( $text ) . '</span>';
			},
			'suffix_text' => static fn( $spec ): string => $display->spec_suffix( $product, is_array( $spec ) ? $spec : [] ),
			'flat_attr'   => static fn( $spec ): string => self::flat_attribute( is_array( $spec ) ? $spec : [] ),
		];

		// Field-level price (non-choice fields) is shown next to the label.
		$label_suffix = $type->is_choice() ? '' : call_user_func( $ctx['suffix'], is_array( $field['price'] ?? null ) ? $field['price'] : [] );
		$label_inner  = esc_html( (string) $field['label'] ) . $label_suffix;
		if ( $required ) {
			$label_inner .= '<span class="wpm-pcf-field__required"><span aria-hidden="true"> *</span><span class="wpm-pcf-sr-only"> ' . esc_html__( '(required)', 'wpmelon-product-customization-fields' ) . '</span></span>';
		}

		$wrapper_tag = $as_group ? 'fieldset' : 'div';
		$html        = sprintf(
			'<%1$s class="wpm-pcf-field wpm-pcf-field--%2$s" data-field="%3$s" data-type="%2$s"%4$s>',
			$wrapper_tag,
			esc_attr( (string) $field['type'] ),
			esc_attr( (string) $field['id'] ),
			$visible ? '' : ' hidden'
		);
		$html       .= $as_group
			? '<legend class="wpm-pcf-field__label">' . $label_inner . '</legend>'
			: sprintf( '<label class="wpm-pcf-field__label" for="%s">%s</label>', esc_attr( $dom_id ), $label_inner );

		if ( '' !== $description ) {
			$html .= sprintf( '<p class="wpm-pcf-field__description" id="%s">%s</p>', esc_attr( $desc_id ), nl2br( esc_html( $description ) ) );
		}
		if ( '' !== $hint ) {
			$html .= sprintf( '<p class="wpm-pcf-field__hint" id="%s">%s</p>', esc_attr( $hint_id ), esc_html( $hint ) );
		}

		$html .= $type->render_control( $field, $value, $ctx );
		$html .= sprintf( '<p class="wpm-pcf-field__error" id="%s" hidden></p>', esc_attr( $error_id ) );

		return $html . '</' . $wrapper_tag . '>';
	}

	/**
	 * A short rule shown under the field's label and description, before its
	 * control (Pro: "Choose 2 to 4"), from `wpm_pcf_field_hint`; '' for none.
	 *
	 * @param array<string, mixed> $field   Field schema.
	 * @param \WC_Product          $product Product.
	 */
	private static function hint( array $field, \WC_Product $product ): string {
		/**
		 * Filters the plain-text hint printed under a field's label and
		 * description, before its control. '' prints nothing.
		 *
		 * @param string               $hint    Hint so far ('').
		 * @param array<string, mixed> $field   Field schema (translated).
		 * @param \WC_Product          $product Product whose options render.
		 */
		$hint = apply_filters( 'wpm_pcf_field_hint', '', $field, $product );
		return is_string( $hint ) ? trim( $hint ) : '';
	}

	/**
	 * ` data-flat="<amount>"` for a flat price spec, plus ` data-once="1"` when
	 * it is charged once per cart line (the runtime keeps the "one-time fee"
	 * wording when it rewrites the label); '' otherwise.
	 *
	 * @param array<string, mixed> $spec Price spec.
	 */
	private static function flat_attribute( array $spec ): string {
		if ( 'flat' !== ( $spec['type'] ?? '' ) || 0.0 === (float) ( $spec['amount'] ?? 0 ) ) {
			return '';
		}
		$once = Price_Calculator::CHARGE_LINE === Price_Calculator::charge( $spec ) ? ' data-once="1"' : '';
		return ' data-flat="' . esc_attr( (string) $spec['amount'] ) . '"' . $once;
	}

	/**
	 * The condition source values the groups' rules read, and no others.
	 *
	 * @param Group[]                             $groups  Groups.
	 * @param array<string, array<string, mixed>> $context Condition source values.
	 * @return array<string, array<string, mixed>>
	 */
	private function named_context( array $groups, array $context ): array {
		$named = [];
		foreach ( $groups as $group ) {
			foreach ( $this->plugin->selections()->fields_of( $group ) as $field ) {
				foreach ( (array) ( $field['conditions']['rules'] ?? [] ) as $rule ) {
					$target = (string) ( $rule['field'] ?? '' );
					$source = Condition_Evaluator::source_of( $target );
					$key    = substr( $target, strlen( (string) $source ) + 1 );
					if ( null !== $source && array_key_exists( $key, $context[ $source ] ?? [] ) ) {
						$named[ $source ][ $key ] = $context[ $source ][ $key ];
					}
				}
			}
		}
		return $named;
	}

	/**
	 * Data for the storefront runtime.
	 *
	 * @param \WC_Product                         $product Product.
	 * @param Group[]                             $groups  Groups.
	 * @param array<string, array<string, mixed>> $context Condition source values the page starts with.
	 * @return array<string, mixed>
	 */
	private function config( \WC_Product $product, array $groups, array $context ): array {
		$display    = $this->plugin->price_display();
		$variations = [];

		if ( $product instanceof \WC_Product_Variable ) {
			foreach ( $product->get_visible_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation instanceof \WC_Product_Variation && '' !== $variation->get_price() ) {
					$variations[ (string) $variation_id ] = [
						'price' => (float) $variation->get_price(),
						'ratio' => $display->display_ratio( $variation ),
					];
				}
			}
		}

		$config_groups = [];
		foreach ( $groups as $group ) {
			$fields = [];
			foreach ( $this->plugin->selections()->fields_of( $group ) as $field ) {
				$type    = $this->plugin->field_types()->get( (string) $field['type'] );
				$options = [];
				foreach ( (array) ( $field['options'] ?? [] ) as $option ) {
					$options[] = [
						'id'    => (string) $option['id'],
						'price' => $option['price'] ?? [ 'type' => 'none' ],
					];
				}
				$entry = [
					'id'         => (string) $field['id'],
					'type'       => (string) $field['type'],
					'required'   => ! empty( $field['required'] ),
					'choice'     => null !== $type && $type->is_choice(),
					'price'      => $field['price'] ?? null,
					'options'    => $options,
					'conditions' => $field['conditions'] ?? null,
				];
				if ( $type instanceof Computed_Field ) {
					$entry['computed'] = true;
					$entry['row']      = $type->shows_amount( $field ) ? (string) $field['label'] : null;
				}
				/**
				 * Filters a field's entry in the storefront config, so the owner of a
				 * rule on it (Pro) can add the data its storefront code needs. The id
				 * and type can't change.
				 *
				 * @param array<string, mixed> $entry   Config entry.
				 * @param array<string, mixed> $field   Field schema (translated).
				 * @param \WC_Product          $product Product whose options render.
				 */
				$filtered = apply_filters( 'wpm_pcf_frontend_field', $entry, $field, $product );
				if ( is_array( $filtered ) && ( $filtered['id'] ?? null ) === $entry['id'] && ( $filtered['type'] ?? null ) === $entry['type'] ) {
					$entry = $filtered;
				}
				$fields[] = $entry;
			}
			$config_groups[] = [
				'id'     => $group->id,
				'fields' => $fields,
			];
		}

		$is_variable = $product instanceof \WC_Product_Variable;

		/**
		 * Filters the data condition sources' storefront readers need, by source
		 * name (Pro: the attribute source's map from the slugs the variation
		 * selects carry to the default-language slugs rules use). Each entry
		 * reaches the reader as `read( form, root, data )`; only arrays and
		 * objects are kept, printed as JSON objects.
		 *
		 * @param array<string, mixed> $data    Data by source name.
		 * @param \WC_Product          $product Product whose options render.
		 * @param Group[]              $groups  Groups on the form (translated).
		 */
		$source_data = apply_filters( 'wpm_pcf_frontend_source_data', [], $product, $groups );
		$source_data = array_filter( is_array( $source_data ) ? $source_data : [], static fn( $data ): bool => is_array( $data ) || is_object( $data ) );

		return [
			'productId'  => $product->get_id(),
			'base'       => $is_variable ? null : [
				'price' => (float) $product->get_price(),
				'ratio' => $display->display_ratio( $product ),
			],
			// Ratio of the rendered labels (the parent's on a variable product).
			'ratio'      => $display->display_ratio( $product ),
			'variations' => (object) $variations,
			'decimals'   => wc_get_price_decimals(),
			'currency'   => [
				'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
				'decimalSeparator'  => wc_get_price_decimal_separator(),
				'thousandSeparator' => wc_get_price_thousand_separator(),
			],
			'groups'     => $config_groups,
			// Condition source values the rules name (no others: an attribute may be private); a source's
			// storefront reader overrides them with the live picks.
			'context'    => (object) array_map( static fn( array $values ): object => (object) $values, $this->named_context( $groups, $context ) ),
			'sourceData' => (object) array_map( static fn( $data ): object => (object) $data, $source_data ),
			'uploads'    => [
				'url'       => rest_url( 'wpm-pcf/v1/uploads' ),
				'nonceUrl'  => rest_url( 'wpm-pcf/v1/uploads/nonce' ),
				// Logged-in visitors authenticate their REST calls; guests (possibly on a cached page) send none.
				'restNonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			],
			'i18n'       => [
				'required'     => __( 'This field is required.', 'wpmelon-product-customization-fields' ),
				'uploading'    => __( 'Uploading…', 'wpmelon-product-customization-fields' ),
				'uploadFailed' => __( 'The upload failed. Try again.', 'wpmelon-product-customization-fields' ),
				'uploadWait'   => __( 'Please wait for your file to finish uploading.', 'wpmelon-product-customization-fields' ),
				'fileType'     => __( 'This file type is not allowed.', 'wpmelon-product-customization-fields' ),
				'fileSize'     => __( 'The file is too large.', 'wpmelon-product-customization-fields' ),
				'chooseFile'   => File_Field::choose_text(),
				'replaceFile'  => File_Field::replace_text(),
				/* translators: %s: name of the file that stays attached. */
				'fileKept'     => __( '“%s” is still attached.', 'wpmelon-product-customization-fields' ),
				/* translators: %s: total price of the selected options, e.g. +€4.50. */
				'options'      => __( 'Options: %s', 'wpmelon-product-customization-fields' ),
				/* translators: %s: total of the selected options charged once per cart line, e.g. +€5.00. */
				'once'         => __( 'One-time fee: %s', 'wpmelon-product-customization-fields' ),
				'onceSuffix'   => Price_Display::once_template(),
				/* translators: %s: total price including the selected options, e.g. €24.50. */
				'total'        => __( 'Total: %s', 'wpmelon-product-customization-fields' ),
			],
		];
	}
}
