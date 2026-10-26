<?php
/**
 * Field type contract.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * One kind of option field (text, select, swatch, ...).
 *
 * A field type owns the type-specific parts of a field: its settings, how a
 * submitted value is normalized and validated, how it is displayed, which
 * price specs a value selects, and how its control is rendered. Values are
 * `null` (empty), a string, or (for multi-choice types) a list of strings.
 *
 * Register additional types with the `wpm_pcf_field_types` filter.
 */
interface Field_Type {

	/**
	 * Machine name, e.g. `select`.
	 */
	public function type(): string;

	/**
	 * Translated name for the admin UI.
	 */
	public function label(): string;

	/**
	 * Whether the field has options (each with its own price).
	 */
	public function is_choice(): bool;

	/**
	 * Sanitizes the type-specific `settings` array.
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array;

	/**
	 * Normalizes a submitted value. Returns null for an empty value. Never
	 * rejects: invalid values are reported by validate().
	 *
	 * @param mixed                $raw   Submitted value (already unslashed).
	 * @param array<string, mixed> $field Field schema.
	 * @return string|string[]|null
	 */
	public function normalize( $raw, array $field );

	/**
	 * Validates a non-null normalized value.
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 * @return string|null Translated error message, or null when valid.
	 */
	public function validate( $value, array $field ): ?string;

	/**
	 * Plain-text display of a valid value (cart, order, emails).
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function display_value( $value, array $field ): string;

	/**
	 * The price specs a valid value selects, each with a label for display.
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 * @return array<int, array{option_id: string|null, label: string, price: array<string, mixed>}>
	 */
	public function selected_prices( $value, array $field ): array;

	/**
	 * Renders the input control (not the label or description).
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value (default or re-posted).
	 * @param array<string, mixed> $ctx   Render context: name, id, describedby, required, suffix (callable).
	 */
	public function render_control( array $field, $value, array $ctx ): string;
}
