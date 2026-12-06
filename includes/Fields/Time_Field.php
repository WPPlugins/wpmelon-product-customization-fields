<?php
/**
 * Time field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Time of day, stored as 24-hour HH:MM, with optional earliest and latest
 * times and a step in minutes. When the earliest time is later than the
 * latest, the window runs past midnight (22:00 to 02:00), as in the browser.
 * The step counts from the earliest time, or from midnight without one.
 */
class Time_Field extends Abstract_Field_Type implements Unlinked_Value {

	/**
	 * Minutes in a day: the largest step.
	 */
	private const DAY = 1440;

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'time';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Time', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$step = $settings['step'] ?? null;
		$step = is_numeric( $step ) && floor( (float) $step ) === (float) $step ? (int) $step : 0;
		return [
			'min'  => self::parse_time( $settings['min'] ?? '' ),
			'max'  => self::parse_time( $settings['max'] ?? '' ),
			'step' => $step >= 1 && $step <= self::DAY ? $step : null,
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * A valid time becomes HH:MM; anything else is kept (as text) so
	 * validate() can report it.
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
		return self::parse_time( $text ) ?? $text;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$time = is_string( $value ) ? self::parse_time( $value ) : null;
		if ( null === $time ) {
			return __( 'Enter a valid time.', 'wpmelon-product-customization-fields' );
		}

		$settings = is_array( $field['settings'] ?? null ) ? $field['settings'] : [];
		$min      = self::parse_time( $settings['min'] ?? null );
		$max      = self::parse_time( $settings['max'] ?? null );
		$minutes  = self::minutes( $time );

		if ( null !== $min && null !== $max ) {
			$from   = self::minutes( $min );
			$to     = self::minutes( $max );
			$inside = $from <= $to ? $minutes >= $from && $minutes <= $to : $minutes >= $from || $minutes <= $to;
			if ( ! $inside ) {
				/* translators: 1: earliest allowed time, 2: latest allowed time. */
				return sprintf( __( 'Choose a time between %1$s and %2$s.', 'wpmelon-product-customization-fields' ), $this->format( $min ), $this->format( $max ) );
			}
		} elseif ( null !== $min && $minutes < self::minutes( $min ) ) {
			/* translators: %s: earliest allowed time. */
			return sprintf( __( 'Choose a time at or after %s.', 'wpmelon-product-customization-fields' ), $this->format( $min ) );
		} elseif ( null !== $max && $minutes > self::minutes( $max ) ) {
			/* translators: %s: latest allowed time. */
			return sprintf( __( 'Choose a time at or before %s.', 'wpmelon-product-customization-fields' ), $this->format( $max ) );
		}

		$step = (int) ( $settings['step'] ?? 0 );
		$base = null === $min ? '00:00' : $min;
		// Signed difference, as the browser computes a step mismatch.
		if ( $step > 1 && 0 !== ( $minutes - self::minutes( $base ) ) % $step ) {
			/* translators: 1: step in minutes, 2: first allowed time, e.g. 9:00 am. */
			return sprintf( _n( 'Choose a time in steps of %1$d minute from %2$s.', 'Choose a time in steps of %1$d minutes from %2$s.', $step, 'wpmelon-product-customization-fields' ), $step, $this->format( $base ) );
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
		return is_string( $value ) ? $this->format( $value ) : '';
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
			$limit = self::parse_time( $field['settings'][ $key ] ?? null );
			if ( null !== $limit ) {
				$extra .= sprintf( ' %s="%s"', $key, esc_attr( $limit ) );
			}
		}
		$step = (int) ( $field['settings']['step'] ?? 0 );
		if ( $step > 1 ) {
			// The step attribute of a time input is in seconds.
			$extra .= sprintf( ' step="%d"', $step * 60 );
		}
		return sprintf(
			'<input type="time" class="input-text wpm-pcf-input"%s value="%s"%s />',
			$this->base_attributes( $ctx ),
			esc_attr( is_string( $value ) ? $value : '' ),
			$extra
		);
	}

	/**
	 * Returns the time as HH:MM when $raw is a 24-hour time (H:MM, HH:MM, or
	 * HH:MM:00 as some browsers send it), else null.
	 *
	 * @param mixed $raw Raw value.
	 */
	public static function parse_time( $raw ): ?string {
		if ( ! is_string( $raw ) || ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)(?::00(?:\.0{1,3})?)?$/', trim( $raw, self::PHP_TRIM_CHARS ), $m ) ) {
			return null;
		}
		return sprintf( '%02d:%s', (int) $m[1], $m[2] );
	}

	/**
	 * Minutes since midnight of an HH:MM time.
	 *
	 * @param string $time HH:MM.
	 */
	private static function minutes( string $time ): int {
		return (int) substr( $time, 0, 2 ) * 60 + (int) substr( $time, 3, 2 );
	}

	/**
	 * Formats an HH:MM time with the site's time format.
	 *
	 * @param string $time HH:MM.
	 */
	private function format( string $time ): string {
		$parsed = \DateTimeImmutable::createFromFormat( '!H:i', $time, new \DateTimeZone( 'UTC' ) );
		if ( false === $parsed ) {
			return $time;
		}
		return (string) wp_date( (string) get_option( 'time_format', 'H:i' ), $parsed->getTimestamp(), new \DateTimeZone( 'UTC' ) );
	}
}
