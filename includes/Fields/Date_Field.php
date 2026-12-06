<?php
/**
 * Date field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Calendar date (YYYY-MM-DD) with optional earliest and latest dates.
 */
class Date_Field extends Abstract_Field_Type {

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'date';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Date', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		return [
			'min' => self::parse_date( $settings['min'] ?? '' ),
			'max' => self::parse_date( $settings['max'] ?? '' ),
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null
	 */
	public function normalize( $raw, array $field ) {
		// sanitize_line(): an edge form feed goes on every PHP version (browsers never send one from this input).
		$text = self::sanitize_line( $this->scalar_string( $raw ) );
		return '' === $text ? null : $text;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$date = is_string( $value ) ? self::parse_date( $value ) : null;
		if ( null === $date ) {
			return __( 'Enter a valid date.', 'wpmelon-product-customization-fields' );
		}
		$min = $field['settings']['min'] ?? null;
		$max = $field['settings']['max'] ?? null;
		// YYYY-MM-DD strings compare correctly as strings.
		if ( is_string( $min ) && $date < $min ) {
			/* translators: %s: earliest allowed date. */
			return sprintf( __( 'Choose a date on or after %s.', 'wpmelon-product-customization-fields' ), self::display_date( $min ) );
		}
		if ( is_string( $max ) && $date > $max ) {
			/* translators: %s: latest allowed date. */
			return sprintf( __( 'Choose a date on or before %s.', 'wpmelon-product-customization-fields' ), self::display_date( $max ) );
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
		return is_string( $value ) ? self::display_date( $value ) : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$extra = '';
		foreach ( [ 'min', 'max' ] as $key ) {
			$limit = $field['settings'][ $key ] ?? null;
			if ( is_string( $limit ) ) {
				$extra .= sprintf( ' %s="%s"', $key, esc_attr( $limit ) );
			}
		}
		return sprintf(
			'<input type="date" class="input-text wpm-pcf-input"%s value="%s"%s />',
			$this->base_attributes( $ctx ),
			esc_attr( is_string( $value ) ? $value : '' ),
			$extra
		);
	}

	/**
	 * Formats a YYYY-MM-DD date with the site's date format (Pro's date rules
	 * name their limits with it too).
	 *
	 * @param string $date Date string.
	 */
	public static function display_date( string $date ): string {
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new \DateTimeZone( 'UTC' ) );
		if ( false === $parsed ) {
			return $date;
		}
		return (string) wp_date( (string) get_option( 'date_format', 'Y-m-d' ), $parsed->getTimestamp(), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Returns the date when $raw is a real YYYY-MM-DD calendar date, else null.
	 *
	 * @param mixed $raw Raw value.
	 */
	public static function parse_date( $raw ): ?string {
		if ( ! is_string( $raw ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $raw, self::PHP_TRIM_CHARS ), $m ) ) {
			return null;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? trim( $raw, self::PHP_TRIM_CHARS ) : null;
	}
}
