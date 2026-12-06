<?php
/**
 * Number field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Number with optional min, max and step. Its price is charged once when the
 * field is filled; multiplying by the entered value is a Pro formula feature.
 */
class Number_Field extends Abstract_Field_Type {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'number';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Number', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$out = [];
		foreach ( [ 'min', 'max', 'step' ] as $key ) {
			$number      = self::parse_number( $settings[ $key ] ?? '' );
			$out[ $key ] = null === $number ? null : $number;
		}
		if ( null !== $out['step'] && (float) $out['step'] <= 0 ) {
			$out['step'] = null;
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Unparseable input is kept (as text) so validate() can report it.
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null
	 */
	public function normalize( $raw, array $field ) {
		// sanitize_line(): an edge form feed goes on every PHP version (browsers never send one from this input).
		$text = self::sanitize_line( $this->scalar_string( $raw ) );
		if ( '' === $text ) {
			return null;
		}
		return self::parse_number( $text ) ?? $text;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$number = is_string( $value ) ? self::parse_number( $value ) : null;
		if ( null === $number ) {
			return __( 'Enter a number.', 'wpmelon-product-customization-fields' );
		}

		$settings = is_array( $field['settings'] ?? null ) ? $field['settings'] : [];
		$float    = (float) $number;

		if ( isset( $settings['min'] ) && null !== $settings['min'] && $float < (float) $settings['min'] ) {
			/* translators: %s: minimum allowed number. */
			return sprintf( __( 'Enter a number of at least %s.', 'wpmelon-product-customization-fields' ), $settings['min'] );
		}
		if ( isset( $settings['max'] ) && null !== $settings['max'] && $float > (float) $settings['max'] ) {
			/* translators: %s: maximum allowed number. */
			return sprintf( __( 'Enter a number no greater than %s.', 'wpmelon-product-customization-fields' ), $settings['max'] );
		}
		if ( isset( $settings['step'] ) && null !== $settings['step'] ) {
			$step   = (float) $settings['step'];
			$origin = isset( $settings['min'] ) && null !== $settings['min'] ? (float) $settings['min'] : 0.0;
			$steps  = ( $float - $origin ) / $step;
			if ( abs( $steps - round( $steps ) ) > 1e-9 ) {
				/* translators: %s: step size, e.g. 0.5. */
				return sprintf( __( 'Enter a number in steps of %s.', 'wpmelon-product-customization-fields' ), $settings['step'] );
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$settings = is_array( $field['settings'] ?? null ) ? $field['settings'] : [];
		$extra    = '';
		foreach ( [ 'min', 'max' ] as $key ) {
			if ( isset( $settings[ $key ] ) && null !== $settings[ $key ] ) {
				$extra .= sprintf( ' %s="%s"', $key, esc_attr( (string) $settings[ $key ] ) );
			}
		}
		$step        = isset( $settings['step'] ) && null !== $settings['step'] ? (string) $settings['step'] : 'any';
		$extra      .= sprintf( ' step="%s"', esc_attr( $step ) );
		$placeholder = (string) ( $field['placeholder'] ?? '' );

		return sprintf(
			'<input type="number" inputmode="decimal" class="input-text wpm-pcf-input"%s value="%s"%s%s />',
			$this->base_attributes( $ctx ),
			esc_attr( is_string( $value ) ? $value : '' ),
			$extra,
			'' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : ''
		);
	}

	/**
	 * Parses a number written with '.' or ',' as the decimal separator into a
	 * canonical string ("-12.5"), or null.
	 *
	 * @param mixed $raw Raw value.
	 */
	public static function parse_number( $raw ): ?string {
		if ( ! is_scalar( $raw ) ) {
			return null;
		}
		$text = str_replace( ',', '.', trim( (string) $raw, self::PHP_TRIM_CHARS ) );
		if ( ! preg_match( '/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $text ) ) {
			return null;
		}
		$negative = str_starts_with( $text, '-' );
		$text     = ltrim( $text, '+-' );
		if ( str_contains( $text, '.' ) ) {
			$text = rtrim( rtrim( $text, '0' ), '.' );
		}
		$text = ltrim( $text, '0' );
		if ( '' === $text || str_starts_with( $text, '.' ) ) {
			$text = '0' . $text;
		}
		if ( '0' === $text ) {
			return '0';
		}
		return ( $negative ? '-' : '' ) . $text;
	}
}
