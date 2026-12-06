<?php
/**
 * Shared behaviour for content elements.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Base for content elements: whatever is posted for them normalizes to empty,
 * so they never carry a value, an error or a price.
 */
abstract class Abstract_Content_Element extends Abstract_Field_Type implements Content_Element {

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Submitted value.
	 * @param array<string, mixed> $field Field schema.
	 * @return null
	 */
	public function normalize( $raw, array $field ) {
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array{option_id: string|null, label: string, price: array<string, mixed>}>
	 */
	public function selected_prices( $value, array $field ): array {
		return [];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		return $this->render_element( $field );
	}

	/**
	 * The description as a paragraph ('' when empty): plain text, line breaks kept.
	 *
	 * @param array<string, mixed> $field Field schema.
	 */
	protected function text_html( array $field ): string {
		$text = trim( (string) ( $field['description'] ?? '' ), Abstract_Field_Type::LINE_TRIM_CHARS );
		return '' === $text ? '' : '<p class="wpm-pcf-text">' . nl2br( esc_html( $text ) ) . '</p>';
	}
}
