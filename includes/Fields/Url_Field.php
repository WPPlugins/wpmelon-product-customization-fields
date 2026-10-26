<?php
/**
 * URL field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One http or https web address. Shown as plain text, never as a link.
 */
class Url_Field extends Text_Field implements Unlinked_Value {

	/**
	 * Longest address accepted.
	 */
	private const MAX_LENGTH = 2048;

	/**
	 * Schemes accepted.
	 */
	private const PROTOCOLS = [ 'http', 'https' ];

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'url';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'URL', 'wpmelon-product-customization-fields' );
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
	 * Trimmed, with the scheme in lower case (as esc_url_raw() returns it);
	 * otherwise kept as typed so validate() can refuse it instead of a
	 * sanitizer silently changing it.
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null
	 */
	public function normalize( $raw, array $field ) {
		$text = $this->scalar_string( $raw );
		if ( '' === $text ) {
			return null;
		}
		return (string) preg_replace_callback( '#^https?(?=://)#i', static fn( array $m ): string => strtolower( $m[0] ), $text );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Only http and https with a host. A valid address passes through
	 * esc_url_raw() unchanged (no spaces, quotes or angle brackets), so the
	 * stored value is always esc_url_raw()'s output.
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$text = is_string( $value ) ? $value : '';
		if ( ! preg_match( '#^https?://#', $text ) ) {
			return __( 'Start the web address with https:// or http://.', 'wpmelon-product-customization-fields' );
		}
		$host = wp_parse_url( $text, PHP_URL_HOST );
		if (
			strlen( $text ) > self::MAX_LENGTH
			|| wp_check_invalid_utf8( $text ) !== $text
			|| ! is_string( $host ) || '' === $host
			|| esc_url_raw( $text, self::PROTOCOLS ) !== $text
		) {
			return __( 'Enter a valid web address.', 'wpmelon-product-customization-fields' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type(): string {
		return 'url';
	}
}
