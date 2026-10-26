<?php
/**
 * Multi-line text field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Multi-line text with an optional maximum length.
 */
class Textarea_Field extends Text_Field {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'textarea';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Textarea', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null
	 */
	public function normalize( $raw, array $field ) {
		// clean_text() also gives one newline convention, so a value has one cart hash on every platform.
		$value = $this->clean_text( is_scalar( $raw ) ? (string) $raw : '', true );
		return '' === $value ? null : $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$max = (int) ( $field['settings']['max_length'] ?? 0 );
		return sprintf(
			'<textarea class="input-text wpm-pcf-input" rows="3"%s%s%s>%s</textarea>',
			$this->base_attributes( $ctx ),
			'' !== ( $field['placeholder'] ?? '' ) ? ' placeholder="' . esc_attr( (string) $field['placeholder'] ) . '"' : '',
			$max > 0 ? ' maxlength="' . esc_attr( (string) $max ) . '"' : '',
			esc_textarea( is_string( $value ) ? $value : '' )
		);
	}
}
