<?php
/**
 * Drop-down select field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Single choice from a drop-down.
 */
class Select_Field extends Abstract_Choice_Field {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'select';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Select', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function renders_group(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$placeholder = '' !== ( $field['placeholder'] ?? '' )
			? (string) $field['placeholder']
			: __( 'Choose an option', 'wpmelon-product-customization-fields' );

		$html  = sprintf(
			'<select class="wpm-pcf-input" id="%s" name="%s"%s%s>',
			esc_attr( (string) $ctx['id'] ),
			esc_attr( (string) $ctx['name'] ),
			! empty( $ctx['describedby'] ) ? ' aria-describedby="' . esc_attr( (string) $ctx['describedby'] ) . '"' : '',
			! empty( $ctx['required'] ) ? ' aria-required="true"' : ''
		);
		$html .= '<option value="">' . esc_html( $placeholder ) . '</option>';

		foreach ( $this->options( $field ) as $option ) {
			// Option elements hold text only: the suffix callback's plain-text form.
			$suffix = is_callable( $ctx['suffix_text'] ?? null ) ? (string) call_user_func( $ctx['suffix_text'], $option['price'] ?? [] ) : '';
			$flat   = is_callable( $ctx['flat_attr'] ?? null ) ? (string) call_user_func( $ctx['flat_attr'], $option['price'] ?? [] ) : '';
			$html  .= sprintf(
				'<option value="%1$s" data-label="%2$s"%3$s%4$s>%5$s</option>',
				esc_attr( (string) $option['id'] ),
				esc_attr( (string) $option['label'] ),
				$flat, // Escaped by the renderer's flat_attr callback.
				$this->is_selected( $value, (string) $option['id'] ) ? ' selected="selected"' : '',
				esc_html( $option['label'] . $suffix )
			);
		}

		return $html . '</select>';
	}
}
