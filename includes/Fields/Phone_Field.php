<?php
/**
 * Phone field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A phone number in free format: digits, spaces and `+ - ( ) .`, 30
 * characters at most, at least 3 digits. Kept as typed (trimmed).
 */
class Phone_Field extends Text_Field implements Unlinked_Value {

	/**
	 * Longest number accepted, in characters.
	 */
	private const MAX_LENGTH = 30;

	/**
	 * Fewest digits accepted.
	 */
	private const MIN_DIGITS = 3;

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'phone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Phone', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		return [];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null
	 */
	public function normalize( $raw, array $field ) {
		$text = $this->scalar_string( $raw );
		return '' === $text ? null : $text;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$text = is_string( $value ) ? $value : '';
		if ( strlen( $text ) > self::MAX_LENGTH || ! preg_match( '/^[0-9 +\-().]+$/', $text ) ) {
			/* translators: %d: maximum number of characters. */
			return sprintf( _n( 'Use only digits, spaces, +, -, (, ) and . in the phone number, %d character at most.', 'Use only digits, spaces, +, -, (, ) and . in the phone number, %d characters at most.', self::MAX_LENGTH, 'wpmelon-product-customization-fields' ), self::MAX_LENGTH );
		}
		if ( preg_match_all( '/\d/', $text ) < self::MIN_DIGITS ) {
			/* translators: %d: minimum number of digits. */
			return sprintf( _n( 'Enter a phone number with at least %d digit.', 'Enter a phone number with at least %d digits.', self::MIN_DIGITS, 'wpmelon-product-customization-fields' ), self::MIN_DIGITS );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'tel';
	}
}
