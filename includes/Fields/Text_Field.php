<?php
/**
 * Single-line text field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Single-line text with an optional maximum length.
 */
class Text_Field extends Abstract_Field_Type {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Text', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$max = isset( $settings['max_length'] ) ? absint( $settings['max_length'] ) : 0;
		return [ 'max_length' => $max > 0 ? $max : null ];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null
	 */
	public function normalize( $raw, array $field ) {
		$value = $this->clean_text( is_scalar( $raw ) ? (string) $raw : '', false );
		return '' === $value ? null : $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$max = (int) ( $field['settings']['max_length'] ?? 0 );
		if ( $max > 0 && mb_strlen( (string) $value ) > $max ) {
			/* translators: %d: maximum number of characters. */
			return sprintf( _n( 'Use at most %d character.', 'Use at most %d characters.', $max, 'wpmelon-product-customization-fields' ), $max );
		}
		return null;
	}

	/**
	 * The `type` attribute of the rendered input.
	 */
	protected function input_type(): string {
		return 'text';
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
			'<input type="%s" class="input-text wpm-pcf-input"%s value="%s"%s%s />',
			esc_attr( $this->input_type() ),
			$this->base_attributes( $ctx ),
			esc_attr( is_string( $value ) ? $value : '' ),
			'' !== ( $field['placeholder'] ?? '' ) ? ' placeholder="' . esc_attr( (string) $field['placeholder'] ) . '"' : '',
			$max > 0 ? ' maxlength="' . esc_attr( (string) $max ) . '"' : ''
		);
	}
}
