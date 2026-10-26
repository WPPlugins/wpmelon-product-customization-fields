<?php
/**
 * Label swatch field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Single choice shown as text buttons (sizes, materials, ...).
 */
class Label_Swatch_Field extends Abstract_Choice_Field {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'label_swatch';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Label swatch', 'wpmelon-product-customization-fields' );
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
			$html .= $this->render_choice( $option, (int) $index, $value, $ctx, '', 'wpm-pcf-choice wpm-pcf-swatch wpm-pcf-swatch--label' );
		}
		return $html . '</div>';
	}
}
