<?php
/**
 * Shared behaviour for single-value (non-choice) field types.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Base for text-like field types: one value, one field-level price that is
 * charged when the field has a value.
 */
abstract class Abstract_Field_Type implements Field_Type {

	/**
	 * What trim() strips by default before PHP 8.6, which added the form feed.
	 * Passed explicitly where a storefront mirror pins this set (phpTrim() in
	 * Free's assets/src/frontend/php-trim.ts and in Pro).
	 */
	public const PHP_TRIM_CHARS = " \t\n\r\0\x0B";

	/**
	 * PHP_TRIM_CHARS plus the form feed: what sanitize_line() and
	 * sanitize_lines() trim, so their result is PHP 8.6's on every version.
	 */
	public const LINE_TRIM_CHARS = " \t\n\r\0\x0B\f";

	/**
	 * Runs sanitize_text_field() with the same result on every PHP version. Core trims with
	 * trim()'s default characters (in sanitize_text_field() itself, in
	 * wp_strip_all_tags() and after removing %xx octets), which PHP 8.6
	 * extended with the form feed; the results differ only in edge runs of
	 * whitespace and form feeds, so trimming both sides with LINE_TRIM_CHARS
	 * gives PHP 8.6's result everywhere.
	 *
	 * @param string $value Raw text (unslashed).
	 */
	public static function sanitize_line( string $value ): string {
		return trim( sanitize_text_field( trim( $value, self::LINE_TRIM_CHARS ) ), self::LINE_TRIM_CHARS );
	}

	/**
	 * Runs sanitize_textarea_field() (line breaks kept) with the same result on
	 * every PHP version; see sanitize_line().
	 *
	 * @param string $value Raw text (unslashed).
	 */
	public static function sanitize_lines( string $value ): string {
		return trim( sanitize_textarea_field( trim( $value, self::LINE_TRIM_CHARS ) ), self::LINE_TRIM_CHARS );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_choice(): bool {
		return false;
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
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function display_value( $value, array $field ): string {
		return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array{option_id: string|null, label: string, price: array<string, mixed>}>
	 */
	public function selected_prices( $value, array $field ): array {
		$price = is_array( $field['price'] ?? null ) ? $field['price'] : [ 'type' => 'none' ];
		if ( 'none' === ( $price['type'] ?? 'none' ) ) {
			return [];
		}
		return [
			[
				'option_id' => null,
				'label'     => $this->display_value( $value, $field ),
				'price'     => $price,
			],
		];
	}

	/**
	 * Common attributes for a single input element.
	 *
	 * @param array<string, mixed> $ctx Render context.
	 * @return string Attribute HTML (escaped).
	 */
	protected function base_attributes( array $ctx ): string {
		$attrs = sprintf(
			' id="%s" name="%s"',
			esc_attr( (string) $ctx['id'] ),
			esc_attr( (string) $ctx['name'] )
		);
		if ( ! empty( $ctx['describedby'] ) ) {
			$attrs .= sprintf( ' aria-describedby="%s"', esc_attr( (string) $ctx['describedby'] ) );
		}
		if ( ! empty( $ctx['required'] ) ) {
			$attrs .= ' aria-required="true"';
		}
		return $attrs;
	}

	/**
	 * Customer text, kept as typed except for what could become markup.
	 *
	 * - Invalid UTF-8 and control characters are dropped. A single-line value
	 *   turns tabs and line breaks into spaces; a multi-line value keeps "\n".
	 * - HTML tags are removed (script and style with their content), repeated
	 *   until none is left: anything tag-shaped, `<` followed by a letter,
	 *   `/`, `!` or `?` up to the next `>`.
	 * - Any `<` still followed by a letter, `/`, `!` or `?` is removed, so no
	 *   tag can form, not even an unclosed one when a third-party plugin echoes
	 *   the raw meta.
	 *
	 * Everything else stays: "I <3 you" and "5 < 10 & 2 > 1" are stored as
	 * typed, and entities are not decoded. The value is plain text: every
	 * output escapes it for its own context.
	 *
	 * @param string $value     Raw text (unslashed).
	 * @param bool   $multiline Whether line breaks are kept.
	 */
	protected function clean_text( string $value, bool $multiline ): string {
		$value = wp_check_invalid_utf8( $value, true );
		$value = str_replace( [ "\r\n", "\r" ], "\n", $value );
		$value = str_replace( $multiline ? "\t" : [ "\t", "\n" ], ' ', $value );
		$value = (string) preg_replace( $multiline ? '/[\x00-\x09\x0B-\x1F\x7F\x{80}-\x{9F}]/u' : '/[\x00-\x1F\x7F\x{80}-\x{9F}]/u', '', $value );

		return trim( self::without_tags( $value ), self::PHP_TRIM_CHARS );
	}

	/**
	 * The tag removal of clean_text(): script and style blocks, then every
	 * tag-shaped `<[A-Za-z/!?]…>` until none is left, then any `<` still
	 * followed by a letter, `/`, `!` or `?`. Pro's formula counts characters
	 * with it, so the storefront preview (which mirrors it) agrees with the
	 * server on text read from the page.
	 *
	 * @param string $value Text.
	 */
	public static function without_tags( string $value ): string {
		$value = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $value );
		do {
			$before = $value;
			$value  = (string) preg_replace( '#<[A-Za-z/!?][^>]*>#', '', $value );
		} while ( $value !== $before );
		return (string) preg_replace( '#<(?=[A-Za-z/!?])#', '', $value );
	}

	/**
	 * Converts a raw submitted value to a trimmed string ('' for non-scalars),
	 * trimmed with PHP_TRIM_CHARS on every PHP version: email, URL and phone
	 * values keep an edge form feed (and are refused), as the preview reads them.
	 *
	 * @param mixed $raw Raw value.
	 */
	protected function scalar_string( $raw ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		return trim( (string) $raw, self::PHP_TRIM_CHARS );
	}
}
