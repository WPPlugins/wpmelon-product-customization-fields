<?php
/**
 * Radio buttons field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Single choice from a list of radio buttons.
 */
class Radio_Field extends Abstract_Choice_Field {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'radio';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Radio buttons', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$html = $this->open_list( $ctx, 'list' );
		foreach ( $this->options( $field ) as $index => $option ) {
			$html .= $this->render_choice( $option, (int) $index, $value, $ctx, '', 'wpm-pcf-choice' );
		}
		return $html . '</div>';
	}
}
