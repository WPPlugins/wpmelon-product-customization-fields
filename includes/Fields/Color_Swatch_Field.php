<?php
/**
 * Color swatch field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Single choice shown as color chips. Each option carries a `color` hex value.
 */
class Color_Swatch_Field extends Abstract_Choice_Field {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'color_swatch';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Color swatch', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$html = $this->open_list( $ctx, 'swatches' );
		foreach ( $this->options( $field ) as $index => $option ) {
			$color = sanitize_hex_color( (string) ( $option['color'] ?? '' ) );
			$chip  = sprintf(
				'<span class="wpm-pcf-swatch__color" style="background-color:%s" aria-hidden="true"></span>',
				esc_attr( $color ? $color : '#cccccc' )
			);
			$html .= $this->render_choice( $option, (int) $index, $value, $ctx, $chip, 'wpm-pcf-choice wpm-pcf-swatch wpm-pcf-swatch--color' );
		}
		return $html . '</div>';
	}
}
