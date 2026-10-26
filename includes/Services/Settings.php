<?php
/**
 * Plugin settings.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Store-wide settings, each stored in its own option. Only keys listed in
 * definitions() can be read or written; booleans are stored as 'yes'/'no'
 * (WooCommerce's convention, read by uninstall.php without loading the plugin).
 */
class Settings {

	/**
	 * Setting definitions: key => [ option, default ].
	 *
	 * @return array<string, array{option: string, default: bool}>
	 */
	public function definitions(): array {
		$definitions = [
			// uninstall.php deletes groups, product attachments and uploaded files when on.
			'remove_data' => [
				'option'  => 'wpm_pcf_remove_data',
				'default' => false,
			],
		];

		/**
		 * Filters the boolean settings exposed by GET/PUT /wpm-pcf/v1/settings.
		 *
		 * @param array<string, array{option: string, default: bool}> $definitions Key => option name and default.
		 */
		$filtered = (array) apply_filters( 'wpm_pcf_settings_definitions', $definitions );

		$clean = [];
		foreach ( $filtered as $key => $definition ) {
			if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) && is_array( $definition ) && is_string( $definition['option'] ?? null ) ) {
				$clean[ $key ] = [
					'option'  => $definition['option'],
					'default' => ! empty( $definition['default'] ),
				];
			}
		}
		return $clean;
	}

	/**
	 * Every setting's current value.
	 *
	 * @return array<string, bool>
	 */
	public function all(): array {
		$values = [];
		foreach ( $this->definitions() as $key => $definition ) {
			$values[ $key ] = 'yes' === get_option( $definition['option'], $definition['default'] ? 'yes' : 'no' );
		}
		return $values;
	}

	/**
	 * Writes the given known keys (others are ignored) and returns all values.
	 *
	 * @param array<string, mixed> $changes Key => new value.
	 * @return array<string, bool>
	 */
	public function update( array $changes ): array {
		foreach ( $this->definitions() as $key => $definition ) {
			if ( array_key_exists( $key, $changes ) ) {
				update_option( $definition['option'], rest_sanitize_boolean( $changes[ $key ] ) ? 'yes' : 'no', false );
			}
		}
		return $this->all();
	}
}
