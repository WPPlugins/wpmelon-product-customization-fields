<?php
/**
 * Customer upload validation.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether an uploaded file may be kept for a file field.
 *
 * The rules come from the field schema, never from the request:
 * - the extension must be one the field allows, out of a fixed safe list
 *   (images and PDF; never scripts, HTML or SVG);
 * - no part of the name may be an executable extension (`shell.php.jpg`);
 * - the size must be above zero and within the field's limit and
 *   wp_max_upload_size();
 * - the content must match the extension: finfo MIME type,
 *   wp_check_filetype_and_ext(), getimagesize() for images and a `%PDF-`
 *   header for PDFs.
 *
 * Stored files get random names without an extension (Upload_Service), so a
 * file that slipped through could still not be executed or served as HTML.
 */
class Upload_Validator {

	/**
	 * Extensions a field can allow, with their accepted MIME types.
	 *
	 * @var array<string, string>
	 */
	public const TYPES = [
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'pdf'  => 'application/pdf',
	];

	/**
	 * Extensions that are rejected anywhere in a file name.
	 */
	private const BLOCKED = '/^(php\d*|phtml|pht|phps|phar|inc|cgi|pl|py|rb|sh|bash|js|mjs|cjs|html?|xhtml|shtml|svgz?|xml|asp|aspx|jsp|exe|dll|bat|cmd|com|msi|htaccess|ini)$/i';

	/**
	 * Default allowed extensions of a new file field.
	 */
	public const DEFAULT_TYPES = [ 'jpg', 'png', 'pdf' ];

	/**
	 * Extensions the field accepts ("jpg" also accepts "jpeg").
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return string[]
	 */
	public static function allowed_extensions( array $field ): array {
		$types = $field['settings']['allowed_types'] ?? null;
		$types = is_array( $types ) && [] !== $types ? $types : self::DEFAULT_TYPES;
		$out   = [];
		foreach ( $types as $type ) {
			$type = strtolower( (string) $type );
			if ( isset( self::TYPES[ $type ] ) ) {
				$out[ $type ] = true;
				if ( 'jpg' === $type ) {
					$out['jpeg'] = true;
				}
			}
		}
		return array_keys( $out );
	}

	/**
	 * Largest accepted size in bytes.
	 *
	 * @param array<string, mixed> $field Field schema.
	 */
	public static function max_bytes( array $field ): int {
		$mb    = (float) ( $field['settings']['max_size_mb'] ?? 5 );
		$bytes = (int) floor( ( $mb > 0 ? $mb : 5 ) * MB_IN_BYTES );
		return max( 1, min( $bytes, (int) wp_max_upload_size() ) );
	}

	/**
	 * Validates an uploaded file.
	 *
	 * @param string               $path  Temporary file path.
	 * @param string               $name  Original file name (client-supplied).
	 * @param array<string, mixed> $field Field schema.
	 * @return array{ok: bool, error: string, ext: string, mime: string}
	 */
	public function validate( string $path, string $name, array $field ): array {
		// Check the name as sent: sanitize_file_name() rewrites "shell.php.jpg" to "shell.php_.jpg".
		$segments = explode( '.', strtolower( wp_basename( $name ) ) );
		$ext      = count( $segments ) > 1 ? (string) end( $segments ) : '';
		$allowed  = self::allowed_extensions( $field );
		$name     = sanitize_file_name( wp_basename( $name ) );

		foreach ( array_slice( $segments, 1 ) as $segment ) {
			if ( preg_match( self::BLOCKED, $segment ) ) {
				return $this->fail( __( 'This file type is not allowed.', 'wpmelon-product-customization-fields' ) );
			}
		}
		if ( '' === $ext || ! in_array( $ext, $allowed, true ) ) {
			return $this->fail(
				sprintf(
					/* translators: %s: allowed file extensions, e.g. "JPG, PNG, PDF". */
					__( 'This file type is not allowed. Allowed types: %s.', 'wpmelon-product-customization-fields' ),
					strtoupper( implode( ', ', array_diff( $allowed, [ 'jpeg' ] ) ) )
				)
			);
		}

		$size = is_file( $path ) ? (int) filesize( $path ) : 0;
		if ( $size <= 0 ) {
			return $this->fail( __( 'The file is empty.', 'wpmelon-product-customization-fields' ) );
		}
		if ( $size > self::max_bytes( $field ) ) {
			return $this->fail(
				sprintf(
					/* translators: %s: maximum file size, e.g. "5 MB". */
					__( 'The file is larger than %s.', 'wpmelon-product-customization-fields' ),
					size_format( self::max_bytes( $field ) )
				)
			);
		}

		$expected = self::TYPES[ $ext ];
		if ( ! $this->content_matches( $path, $name, $ext, $expected ) ) {
			return $this->fail( __( 'The file content does not match its type.', 'wpmelon-product-customization-fields' ) );
		}

		return [
			'ok'    => true,
			'error' => '',
			'ext'   => 'jpeg' === $ext ? 'jpg' : $ext,
			'mime'  => $expected,
		];
	}

	/**
	 * Whether the bytes are really of the expected type.
	 *
	 * @param string $path     File path.
	 * @param string $name     Sanitized file name.
	 * @param string $ext      Extension.
	 * @param string $expected Expected MIME type.
	 */
	private function content_matches( string $path, string $name, string $ext, string $expected ): bool {
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			$mime  = false === $finfo ? false : finfo_file( $finfo, $path );
			if ( false === $mime || $mime !== $expected ) {
				return false;
			}
		}

		$check = wp_check_filetype_and_ext( $path, $name, self::TYPES );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) || $check['type'] !== $expected ) {
			return false;
		}

		if ( 'pdf' === $ext ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads 5 bytes of a local temp file.
			return '%PDF-' === file_get_contents( $path, false, null, 0, 5 );
		}

		$image = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid images are an expected input here.
		return is_array( $image ) && ( $image['mime'] ?? '' ) === $expected && $image[0] > 0 && $image[1] > 0;
	}

	/**
	 * Failure result.
	 *
	 * @param string $error Message.
	 * @return array{ok: bool, error: string, ext: string, mime: string}
	 */
	private function fail( string $error ): array {
		return [
			'ok'    => false,
			'error' => $error,
			'ext'   => '',
			'mime'  => '',
		];
	}
}
