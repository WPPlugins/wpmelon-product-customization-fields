<?php
/**
 * File upload field.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Fields;

use WPMelon\PCF\Services\Upload_Service;
use WPMelon\PCF\Services\Upload_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * A customer file (image or PDF). The storefront runtime uploads the file to
 * `POST /wpm-pcf/v1/uploads` and posts the returned token as the field value;
 * the token is only valid in the WooCommerce session that uploaded it. The
 * field needs JavaScript.
 *
 * Customers, carts, emails and My Account only ever see the file name.
 */
class File_Field extends Abstract_Field_Type {

	/**
	 * Upload storage.
	 *
	 * @var Upload_Service
	 */
	private Upload_Service $uploads;

	/**
	 * Constructor.
	 *
	 * @param Upload_Service $uploads Upload storage.
	 */
	public function __construct( Upload_Service $uploads ) {
		$this->uploads = $uploads;
	}

	/**
	 * {@inheritDoc}
	 */
	public function type(): string {
		return 'file';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'File upload', 'wpmelon-product-customization-fields' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $settings ): array {
		$types = [];
		foreach ( is_array( $settings['allowed_types'] ?? null ) ? $settings['allowed_types'] : [] as $type ) {
			$type = 'jpeg' === strtolower( (string) $type ) ? 'jpg' : strtolower( (string) $type );
			if ( isset( Upload_Validator::TYPES[ $type ] ) ) {
				$types[ $type ] = true;
			}
		}
		$size = Number_Field::parse_number( $settings['max_size_mb'] ?? '' );

		return [
			'allowed_types' => [] === $types ? Upload_Validator::DEFAULT_TYPES : array_keys( $types ),
			'max_size_mb'   => null !== $size && (float) $size > 0 ? min( (float) $size, 1024.0 ) : 5,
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
		$value = strtolower( $this->scalar_string( $raw ) );
		return '' === $value ? null : (string) preg_replace( '/[^a-f0-9]/', '', $value );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string|string[]      $value Normalized value.
	 * @param array<string, mixed> $field Field schema.
	 */
	public function validate( $value, array $field ): ?string {
		$record = $this->uploads->find( $value );
		if ( null === $record || ( $record['field_id'] ?? '' ) !== (string) $field['id'] ) {
			return __( 'Upload the file again.', 'wpmelon-product-customization-fields' );
		}
		if ( ! in_array( (string) ( $record['ext'] ?? '' ), Upload_Validator::allowed_extensions( $field ), true ) ) {
			return __( 'This file type is no longer accepted. Upload a different file.', 'wpmelon-product-customization-fields' );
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
		$record = $this->uploads->find( $value );
		return null === $record ? '' : (string) $record['name'];
	}

	/**
	 * Token record of a valid value (name, mime, size), for order snapshots.
	 *
	 * @param mixed $value Token.
	 * @return array<string, mixed>|null
	 */
	public function record( $value ): ?array {
		return $this->uploads->find( $value );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string|string[]|null $value Current value (a token after a failed add-to-cart).
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render_control( array $field, $value, array $ctx ): string {
		$record  = $this->uploads->find( $value );
		$token   = null === $record ? '' : (string) $value;
		$allowed = Upload_Validator::allowed_extensions( $field );

		// The native input is visually hidden (still focusable and labelled): the
		// button-styled label opens it, and the status line names the attached file.
		return sprintf(
			'<div class="wpm-pcf-file%12$s" data-accept="%1$s" data-max-bytes="%2$d">'
				. '<input type="file" class="wpm-pcf-file__input wpm-pcf-sr-only" id="%3$s" accept="%4$s"%5$s%6$s />'
				. '<label class="button wp-element-button wpm-pcf-file__button" for="%3$s">%13$s</label>'
				. '<input type="hidden" class="wpm-pcf-file__token" name="%7$s" value="%8$s" />'
				. '<span class="wpm-pcf-file__status" aria-live="polite">%9$s</span>'
				. '<button type="button" class="wpm-pcf-file__remove"%10$s>%11$s</button>'
			. '</div>',
			esc_attr( implode( ',', $allowed ) ),
			Upload_Validator::max_bytes( $field ),
			esc_attr( (string) $ctx['id'] ),
			esc_attr( implode( ',', array_map( static fn( string $ext ): string => '.' . $ext, $allowed ) ) ),
			! empty( $ctx['describedby'] ) ? ' aria-describedby="' . esc_attr( (string) $ctx['describedby'] ) . '"' : '',
			! empty( $ctx['required'] ) ? ' aria-required="true"' : '',
			esc_attr( (string) $ctx['name'] ),
			esc_attr( $token ),
			null === $record ? '' : esc_html( (string) $record['name'] ),
			null === $record ? ' hidden' : '',
			esc_html__( 'Remove', 'wpmelon-product-customization-fields' ),
			null === $record ? '' : ' wpm-pcf-file--has-file',
			esc_html( null === $record ? self::choose_text() : self::replace_text() )
		);
	}

	/**
	 * Picker label while no file is attached.
	 */
	public static function choose_text(): string {
		return __( 'Choose a file', 'wpmelon-product-customization-fields' );
	}

	/**
	 * Picker label once a file is attached.
	 */
	public static function replace_text(): string {
		return __( 'Replace file', 'wpmelon-product-customization-fields' );
	}
}
