<?php
/**
 * Checkboxes field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Any number of choices from a list of checkboxes. A single checkbox
 * ("Add gift wrap") is a checkbox field with one option.
 */
class Checkbox_Field extends Abstract_Choice_Field {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'checkbox';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Checkboxes', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_multiple(): bool {
		return true;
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
