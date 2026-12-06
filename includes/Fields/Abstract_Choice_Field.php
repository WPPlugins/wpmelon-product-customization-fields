<?php
/**
 * Shared behaviour for choice field types.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Base for fields whose value is one or more option ids. Each option carries
 * its own price; the field-level price is unused.
 */
abstract class Abstract_Choice_Field implements Field_Type {

	/**
	 * {@inheritDoc}
	 */
	public function is_choice(): bool {
		return true;
	}

	/**
	 * Whether the value is a list of option ids (checkbox) or a single id.
	 */
	public function is_multiple(): bool {
		return false;
	}

	/**
	 * Whether the control is a group of inputs that needs a fieldset/legend
	 * (radio, checkbox, swatches) rather than one labelled control (select).
	 */
	public function renders_group(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		return [];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|string[]|null
	 */
	public function normalize( $raw, array $field ) {
		if ( $this->is_multiple() ) {
			$list = is_array( $raw ) ? $raw : ( is_scalar( $raw ) && '' !== (string) $raw ? [ $raw ] : [] );
			$ids  = [];
			foreach ( $list as $item ) {
				$id = is_scalar( $item ) ? self::clean_id( (string) $item ) : '';
				if ( '' !== $id ) {
					$ids[ $id ] = true;
				}
			}
			if ( [] === $ids ) {
				return null;
			}
			// Schema order first (stable cart hashes), then any unknown ids.
			$ordered = [];
			foreach ( $this->options( $field ) as $option ) {
				if ( isset( $ids[ $option['id'] ] ) ) {
					$ordered[] = $option['id'];
					unset( $ids[ $option['id'] ] );
				}
			}
			return array_merge( $ordered, array_keys( $ids ) );
		}

		$id = is_scalar( $raw ) ? self::clean_id( (string) $raw ) : '';
		return '' === $id ? null : $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		foreach ( (array) $value as $id ) {
			if ( null === $this->option( $field, (string) $id ) ) {
				return __( 'Choose one of the available options.', 'wpmelon-product-customization-fields' );
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function display_value( $value, array $field ): string {
		$labels = [];
		foreach ( (array) $value as $id ) {
			$option = $this->option( $field, (string) $id );
			if ( null !== $option ) {
				$labels[] = (string) $option['label'];
			}
		}
		return implode( ', ', $labels );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array{option_id: string|null, label: string, price: array<string, mixed>}>
	 */
	public function selected_prices( $value, array $field ): array {
		$prices = [];
		foreach ( (array) $value as $id ) {
			$option = $this->option( $field, (string) $id );
			if ( null === $option ) {
				continue;
			}
			$price = is_array( $option['price'] ?? null ) ? $option['price'] : [ 'type' => 'none' ];
			if ( 'none' === ( $price['type'] ?? 'none' ) ) {
				continue;
			}
			$prices[] = [
				'option_id' => (string) $option['id'],
				'label'     => (string) $option['label'],
				'price'     => $price,
			];
		}
		return $prices;
	}

	/**
	 * The field's options.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array<string, mixed>>
	 */
	protected function options( array $field ): array {
		return is_array( $field['options'] ?? null ) ? $field['options'] : [];
	}

	/**
	 * Finds an option by id.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string               $id    Option id.
	 * @return array<string, mixed>|null
	 */
	protected function option( array $field, string $id ): ?array {
		foreach ( $this->options( $field ) as $option ) {
			if ( ( $option['id'] ?? null ) === $id ) {
				return $option;
			}
		}
		return null;
	}

	/**
	 * Whether an option is selected in the current value.
	 *
	 * @param string|string[]|null $value Current value.
	 * @param string               $id    Option id.
	 */
	protected function is_selected( $value, string $id ): bool {
		return null !== $value && in_array( $id, (array) $value, true );
	}

	/**
	 * Renders one radio/checkbox input wrapped in its label.
	 *
	 * @param array<string, mixed> $option  Option schema.
	 * @param int                  $index   Option position.
	 * @param string|string[]|null $value   Current value.
	 * @param array<string, mixed> $ctx     Render context.
	 * @param string               $inner   Extra HTML placed before the text (e.g. a colour chip).
	 * @param string               $classes Wrapper classes.
	 */
	protected function render_choice( array $option, int $index, $value, array $ctx, string $inner, string $classes ): string {
		$input_type = $this->is_multiple() ? 'checkbox' : 'radio';
		$name       = $this->is_multiple() ? $ctx['name'] . '[]' : $ctx['name'];
		$suffix     = is_callable( $ctx['suffix'] ?? null ) ? call_user_func( $ctx['suffix'], $option['price'] ?? [] ) : '';

		return sprintf(
			'<label class="%1$s"><input type="%2$s" class="wpm-pcf-choice__input" id="%3$s" name="%4$s" value="%5$s"%6$s />%7$s<span class="wpm-pcf-choice__text">%8$s</span>%9$s</label>',
			esc_attr( $classes ),
			esc_attr( $input_type ),
			esc_attr( $ctx['id'] . '-' . $index ),
			esc_attr( $name ),
			esc_attr( (string) $option['id'] ),
			$this->is_selected( $value, (string) $option['id'] ) ? ' checked="checked"' : '',
			$inner,
			esc_html( (string) $option['label'] ),
			$suffix // Escaped by the renderer's suffix callback.
		);
	}

	/**
	 * Opening tag of the choice list, tied to the field's description.
	 *
	 * @param array<string, mixed> $ctx      Render context.
	 * @param string               $modifier Layout modifier class.
	 */
	protected function open_list( array $ctx, string $modifier ): string {
		return sprintf(
			'<div class="wpm-pcf-choices wpm-pcf-choices--%s"%s>',
			esc_attr( $modifier ),
			! empty( $ctx['describedby'] ) ? ' aria-describedby="' . esc_attr( (string) $ctx['describedby'] ) . '"' : ''
		);
	}

	/**
	 * Keeps option ids to their schema alphabet.
	 *
	 * @param string $id Raw id.
	 */
	private static function clean_id( string $id ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', trim( $id, Abstract_Field_Type::PHP_TRIM_CHARS ) );
	}
}
