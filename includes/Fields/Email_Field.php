<?php
/**
 * Email field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One email address, checked with is_email(). Shown as plain text, never as a
 * mailto: link.
 */
class Email_Field extends Text_Field implements Unlinked_Value {

	/**
	 * Longest address accepted (RFC 5321 path limit).
	 */
	private const MAX_LENGTH = 254;

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Email', 'wpmelon-product-customization-fields' );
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
	 * The address is kept as typed (trimmed) so validate() can refuse it
	 * instead of a sanitizer silently changing it.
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
	 * A valid address passes through sanitize_email() unchanged, so the stored
	 * value is always sanitize_email()'s output.
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$text = is_string( $value ) ? $value : '';
		if ( strlen( $text ) > self::MAX_LENGTH || false === is_email( $text ) || sanitize_email( $text ) !== $text ) {
			return __( 'Enter a valid email address.', 'wpmelon-product-customization-fields' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'email';
	}
}
