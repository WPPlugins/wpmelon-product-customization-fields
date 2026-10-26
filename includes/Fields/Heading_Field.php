<?php
/**
 * Heading content element.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A heading (h3 or h4) from the field label, with the description as optional
 * text under it.
 */
class Heading_Field extends Abstract_Content_Element {

	public const LEVELS = [ 'h3', 'h4' ];

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'heading';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Heading', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$level = is_scalar( $settings['level'] ?? null ) ? (string) $settings['level'] : '';
		return [ 'level' => in_array( $level, self::LEVELS, true ) ? $level : 'h3' ];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 */
	public function render_element( array $field ): string {
		$level = (string) ( $field['settings']['level'] ?? 'h3' );
		$level = in_array( $level, self::LEVELS, true ) ? $level : 'h3';
		return sprintf( '<%1$s class="wpm-pcf-heading">%2$s</%1$s>', $level, esc_html( (string) $field['label'] ) ) . $this->text_html( $field );
	}
}
