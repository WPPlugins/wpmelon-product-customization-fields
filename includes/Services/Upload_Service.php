<?php
/**
 * Customer upload storage.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Stores customer uploads and the tokens that stand for them.
 *
 * - Files live under `uploads/wpm-pcf/` (or the `WPM_PCF_UPLOAD_DIR`
 *   constant, e.g. outside the web root), in `pending/` until an order uses
 *   them, then in `orders/`. Each file is named by its random 128-bit token
 *   with no extension. The directories get index.php, .htaccess and
 *   web.config guards, but nothing relies on them (nginx ignores them): no
 *   URL to a file is ever printed, and admins download through a
 *   capability-checked handler.
 * - The token record (original name, MIME type, size, field) lives in the
 *   customer's WooCommerce session, so a token only works in the cart it was
 *   uploaded from.
 * - Pending files are deleted after 72 hours (Upload_Cleanup); order files
 *   when the order is permanently deleted.
 */
class Upload_Service {

	/**
	 * WooCommerce session key holding token records.
	 */
	public const SESSION_KEY = 'wpm_pcf_uploads';

	/**
	 * Most token records kept per session (oldest dropped first).
	 */
	private const MAX_RECORDS = 50;

	/**
	 * Base storage directory (no trailing slash).
	 */
	public function base_dir(): string {
		if ( defined( 'WPM_PCF_UPLOAD_DIR' ) && is_string( WPM_PCF_UPLOAD_DIR ) && '' !== WPM_PCF_UPLOAD_DIR ) {
			return untrailingslashit( WPM_PCF_UPLOAD_DIR );
		}
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( (string) $uploads['basedir'] ) . '/wpm-pcf';
	}

	/**
	 * Whether a string is a well-formed token.
	 *
	 * @param mixed $token Candidate.
	 */
	public static function is_token( $token ): bool {
		return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $token );
	}

	/**
	 * Keeps an uploaded file and records its token in the current session.
	 *
	 * @param string               $source      Temporary file.
	 * @param string               $name        Original file name.
	 * @param array<string, mixed> $meta        mime, ext, group_id, field_id, product_id.
	 * @param bool                 $http_upload True for a PHP upload (moved with wp_handle_upload()); false copies (tests, imports).
	 * @return string|null Token, or null when the file could not be stored.
	 */
	public function store( string $source, string $name, array $meta, bool $http_upload = true ): ?string {
		$session = $this->session();
		if ( null === $session || ! $this->ensure_dirs() ) {
			return null;
		}

		$token  = bin2hex( random_bytes( 16 ) );
		$target = $this->base_dir() . '/pending/' . $token;
		$stored = $http_upload ? $this->move_upload( $source, $token ) : @copy( $source, $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure is handled below.
		if ( ! $stored ) {
			return null;
		}
		chmod( $target, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- private file in our own directory.

		$records           = $this->records();
		$records[ $token ] = [
			'name'       => sanitize_file_name( wp_basename( $name ) ),
			'mime'       => (string) ( $meta['mime'] ?? '' ),
			'ext'        => (string) ( $meta['ext'] ?? '' ),
			'size'       => (int) filesize( $target ),
			'group_id'   => (int) ( $meta['group_id'] ?? 0 ),
			'field_id'   => (string) ( $meta['field_id'] ?? '' ),
			'product_id' => (int) ( $meta['product_id'] ?? 0 ),
			'created'    => time(),
		];
		$session->set( self::SESSION_KEY, array_slice( $records, -self::MAX_RECORDS, null, true ) );

		return $token;
	}

	/**
	 * Moves a PHP upload to pending/<token> with wp_handle_upload().
	 *
	 * The file reaches WordPress's upload filters under its token, with no
	 * extension and no MIME type, so media plugins (resizers, optimizers) leave
	 * the customer's file alone. Type and content were checked by
	 * Upload_Validator before this point.
	 *
	 * @param string $source Temporary file of the PHP upload.
	 * @param string $token  Storage token (file name).
	 */
	private function move_upload( string $source, string $token ): bool {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$dir        = $this->base_dir() . '/pending';
		$to_pending = static function ( array $uploads ) use ( $dir ): array {
			return array_merge(
				$uploads,
				[
					'path'   => $dir,
					'url'    => '',
					'subdir' => '',
					'error'  => false,
				]
			);
		};

		$file = [
			'name'     => $token,
			'type'     => '',
			'tmp_name' => $source,
			'error'    => UPLOAD_ERR_OK,
			'size'     => (int) filesize( $source ),
		];

		add_filter( 'upload_dir', $to_pending, PHP_INT_MAX );
		$result = wp_handle_upload(
			$file,
			[
				'test_form'                => false,
				'test_type'                => false,
				'unique_filename_callback' => static function () use ( $token ): string {
					return $token;
				},
			]
		);
		remove_filter( 'upload_dir', $to_pending, PHP_INT_MAX );

		$expected = $dir . '/' . $token;
		return is_array( $result ) && empty( $result['error'] ) && isset( $result['file'] ) && $result['file'] === $expected;
	}

	/**
	 * A token's record in the current session, when its file still exists.
	 *
	 * @param mixed $token Token.
	 * @return array<string, mixed>|null
	 */
	public function find( $token ): ?array {
		if ( ! self::is_token( $token ) ) {
			return null;
		}
		$record = $this->records()[ $token ] ?? null;
		if ( ! is_array( $record ) || null === $this->path( $token ) ) {
			return null;
		}
		return $record;
	}

	/**
	 * Path of a token's file (pending or attached to an order), or null.
	 *
	 * @param mixed $token Token.
	 */
	public function path( $token ): ?string {
		if ( ! self::is_token( $token ) ) {
			return null;
		}
		foreach ( [ 'orders', 'pending' ] as $dir ) {
			$path = $this->base_dir() . '/' . $dir . '/' . $token;
			if ( is_file( $path ) ) {
				return $path;
			}
		}
		return null;
	}

	/**
	 * Moves a pending file to order storage, so the 72-hour cleanup keeps it.
	 *
	 * Every order owns its files: deleting an order deletes them. A token that
	 * is already in order storage is therefore copied to a new token, unless
	 * the session records it as attached to this same order (WooCommerce
	 * rebuilds line items when a checkout is retried, and the Store API on
	 * every update of its draft order).
	 *
	 * @param mixed $token    Token.
	 * @param int   $order_id Order being created (0 while a classic order is not saved yet).
	 * @return string|null Token stored with the order (a new one after a copy), or null.
	 */
	public function attach_to_order( $token, int $order_id ): ?string {
		if ( ! self::is_token( $token ) || ! $this->ensure_dirs() ) {
			return null;
		}
		$pending = $this->base_dir() . '/pending/' . $token;
		$target  = $this->base_dir() . '/orders/' . $token;

		if ( is_file( $target ) ) {
			$owner = $this->records()[ $token ]['order_id'] ?? null;
			if ( $order_id > 0 && $owner === $order_id ) {
				return $token;
			}
			return $this->copy_file( $target, 'orders' );
		}
		if ( ! is_file( $pending ) || ! @rename( $pending, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- move within our own directory; failure is returned.
			return null;
		}
		$this->set_owner( $token, $order_id );
		return $token;
	}

	/**
	 * Records the order a token was attached to once the order has an id
	 * (classic checkout attaches before the first save).
	 *
	 * @param string[] $tokens   Tokens of the order's files.
	 * @param int      $order_id Saved order id.
	 */
	public function claim_for_order( array $tokens, int $order_id ): void {
		$records = $this->records();
		foreach ( $tokens as $token ) {
			if ( isset( $records[ $token ] ) && 0 === ( $records[ $token ]['order_id'] ?? 0 ) ) {
				$this->set_owner( $token, $order_id );
			}
		}
	}

	/**
	 * Copies an order's file to a new pending token recorded in the current
	 * session, so "Order again" can use it like a fresh upload and the new
	 * order gets its own file.
	 *
	 * @param mixed                $token Token of the order's file.
	 * @param array<string, mixed> $meta  name, mime, group_id, field_id.
	 * @return string|null New token, or null when the file is gone.
	 */
	public function copy_for_cart( $token, array $meta ): ?string {
		$source  = $this->path( $token );
		$session = $this->session();
		if ( null === $source || null === $session || ! $this->ensure_dirs() ) {
			return null;
		}
		$copy = $this->copy_file( $source, 'pending' );
		if ( null === $copy ) {
			return null;
		}
		$mime             = (string) ( $meta['mime'] ?? '' );
		$records          = $this->records();
		$records[ $copy ] = [
			'name'       => sanitize_file_name( wp_basename( (string) ( $meta['name'] ?? 'file' ) ) ),
			'mime'       => $mime,
			'ext'        => (string) array_search( $mime, Upload_Validator::TYPES, true ),
			'size'       => (int) filesize( $this->base_dir() . '/pending/' . $copy ),
			'group_id'   => (int) ( $meta['group_id'] ?? 0 ),
			'field_id'   => (string) ( $meta['field_id'] ?? '' ),
			'product_id' => 0,
			'created'    => time(),
		];
		$session->set( self::SESSION_KEY, array_slice( $records, -self::MAX_RECORDS, null, true ) );
		return $copy;
	}

	/**
	 * Copies a stored file to a new token in pending/ or orders/.
	 *
	 * @param string $source File path.
	 * @param string $dir    `pending` or `orders`.
	 * @return string|null New token.
	 */
	private function copy_file( string $source, string $dir ): ?string {
		$token  = bin2hex( random_bytes( 16 ) );
		$target = $this->base_dir() . '/' . $dir . '/' . $token;
		if ( ! @copy( $source, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure is returned.
			return null;
		}
		chmod( $target, 0640 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- private file in our own directory.
		return $token;
	}

	/**
	 * Notes in the session which order a token is attached to.
	 *
	 * @param string $token    Token.
	 * @param int    $order_id Order id (0 before the first save).
	 */
	private function set_owner( string $token, int $order_id ): void {
		$session = $this->session();
		$records = $this->records();
		if ( null === $session || ! isset( $records[ $token ] ) ) {
			return;
		}
		$records[ $token ]['order_id'] = $order_id;
		$session->set( self::SESSION_KEY, $records );
	}

	/**
	 * Deletes a token's file wherever it is.
	 *
	 * @param mixed $token Token.
	 */
	public function delete( $token ): void {
		if ( ! self::is_token( $token ) ) {
			return;
		}
		foreach ( [ 'orders', 'pending' ] as $dir ) {
			$path = $this->base_dir() . '/' . $dir . '/' . $token;
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Deletes pending files older than $max_age seconds.
	 *
	 * @param int $max_age Age in seconds.
	 * @return int Files deleted.
	 */
	public function cleanup_pending( int $max_age ): int {
		$dir = $this->base_dir() . '/pending';
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$deleted = 0;
		$cutoff  = time() - $max_age;
		foreach ( (array) scandir( $dir ) as $file ) {
			$path = $dir . '/' . $file;
			if ( self::is_token( $file ) && is_file( $path ) && (int) filemtime( $path ) < $cutoff ) {
				wp_delete_file( $path );
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Files and bytes currently waiting in pending/.
	 *
	 * @return array{files: int, bytes: int}
	 */
	public function pending_usage(): array {
		$dir   = $this->base_dir() . '/pending';
		$usage = [
			'files' => 0,
			'bytes' => 0,
		];
		if ( ! is_dir( $dir ) ) {
			return $usage;
		}
		foreach ( (array) scandir( $dir ) as $file ) {
			$path = $dir . '/' . $file;
			if ( self::is_token( $file ) && is_file( $path ) ) {
				++$usage['files'];
				$usage['bytes'] += (int) filesize( $path );
			}
		}
		return $usage;
	}

	/**
	 * Creates the storage directories and their guard files.
	 */
	public function ensure_dirs(): bool {
		$base = $this->base_dir();
		foreach ( [ $base, $base . '/pending', $base . '/orders' ] as $dir ) {
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				return false;
			}
			$guards = [
				'index.php'  => "<?php\n// Silence is golden.\n",
				'.htaccess'  => "Options -Indexes\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
				'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
			];
			foreach ( $guards as $file => $content ) {
				if ( ! file_exists( $dir . '/' . $file ) ) {
					file_put_contents( $dir . '/' . $file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- guard files in our own upload directory (as WooCommerce does for its uploads).
				}
			}
		}
		return true;
	}

	/**
	 * Token records of the current session.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function records(): array {
		$session = $this->session();
		$records = null === $session ? null : $session->get( self::SESSION_KEY );
		return is_array( $records ) ? $records : [];
	}

	/**
	 * The WooCommerce session, when there is one.
	 */
	private function session(): ?\WC_Session {
		$session = function_exists( 'WC' ) ? WC()->session : null;
		return $session instanceof \WC_Session ? $session : null;
	}
}
