<?php
/**
 * Field type registry.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Holds every registered field type. Built-in types are registered first;
 * `wpm_pcf_field_types` lets Pro (or third parties) add more.
 */
class Field_Type_Registry {

	/**
	 * Types keyed by machine name.
	 *
	 * @var array<string, Field_Type>
	 */
	private array $types = [];

	/**
	 * Constructor.
	 *
	 * @param Field_Type[] $types Field types to register, in admin display order.
	 */
	public function __construct( array $types ) {
		foreach ( $types as $type ) {
			if ( $type instanceof Field_Type ) {
				$this->types[ $type->type() ] = $type;
			}
		}
	}

	/**
	 * Built-in types plus filtered additions.
	 *
	 * @param Field_Type[] $builtins Built-in types.
	 */
	public static function with_filters( array $builtins ): Field_Type_Registry {
		/**
		 * Filters the registered field types.
		 *
		 * @param Field_Type[] $types Field types in admin display order.
		 */
		$types = apply_filters( 'wpm_pcf_field_types', $builtins );
		return new self( is_array( $types ) ? $types : $builtins );
	}

	/**
	 * Finds a type by machine name.
	 *
	 * @param string $type Machine name.
	 */
	public function get( string $type ): ?Field_Type {
		return $this->types[ $type ] ?? null;
	}

	/**
	 * Whether a type is registered.
	 *
	 * @param string $type Machine name.
	 */
	public function has( string $type ): bool {
		return isset( $this->types[ $type ] );
	}

	/**
	 * Every registered type.
	 *
	 * @return array<string, Field_Type>
	 */
	public function all(): array {
		return $this->types;
	}
}
