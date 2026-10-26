<?php
/**
 * Public upload routes.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\REST;

use WPMelon\PCF\Cron\Upload_Cleanup;
use WPMelon\PCF\Services\Selection_Resolver;
use WPMelon\PCF\Services\Upload_Service;
use WPMelon\PCF\Services\Upload_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * `GET  /wpm-pcf/v1/uploads/nonce` → { nonce } (never cached)
 * `POST /wpm-pcf/v1/uploads` (multipart: file, nonce, product_id, group_id, field_id) → { token, name }
 *
 * The routes are public: product pages are often fully cached, so the
 * storefront fetches a fresh nonce right before uploading. The controls are
 * server-side: the WooCommerce session (a guest session is started here), a
 * nonce bound to that session, a rate limit per client IP, a cap on what may
 * wait in pending/, the field's rules read from the schema (never from the
 * request) and Upload_Validator.
 *
 * The rate limit counts per IP, not per session: a client that drops its
 * cookies gets a new session (and nonce) on every request. The IP is
 * REMOTE_ADDR; proxy headers are client-controlled, so a site behind a CDN or
 * reverse proxy opts in with the `wpm_pcf_upload_client_ip` filter. Without
 * it, every visitor of such a site shares the proxy's window. The pending cap
 * is the hard backstop either way.
 */
class Uploads_Controller extends \WP_REST_Controller {

	/**
	 * Nonce action. The "woocommerce" prefix makes WooCommerce bind guest
	 * nonces to the session's customer id instead of the shared user 0.
	 */
	public const NONCE_ACTION = 'woocommerce-wpm-pcf-upload';

	/**
	 * Uploads allowed per client IP in one window (filter `wpm_pcf_upload_rate_limit`).
	 */
	private const RATE_LIMIT = 20;

	/**
	 * Most files waiting in pending/ (filter `wpm_pcf_pending_max_files`).
	 */
	private const MAX_PENDING_FILES = 500;

	/**
	 * Most bytes waiting in pending/ (filter `wpm_pcf_pending_max_bytes`).
	 */
	private const MAX_PENDING_BYTES = GB_IN_BYTES;

	/**
	 * Rate limit window in seconds.
	 */
	private const RATE_WINDOW = 600;

	/**
	 * Selections (for the field schema).
	 *
	 * @var Selection_Resolver
	 */
	private Selection_Resolver $selections;

	/**
	 * Storage.
	 *
	 * @var Upload_Service
	 */
	private Upload_Service $uploads;

	/**
	 * Validator.
	 *
	 * @var Upload_Validator
	 */
	private Upload_Validator $validator;

	/**
	 * Constructor.
	 *
	 * @param Selection_Resolver $selections Selections.
	 * @param Upload_Service     $uploads    Storage.
	 * @param Upload_Validator   $validator  Validator.
	 */
	public function __construct( Selection_Resolver $selections, Upload_Service $uploads, Upload_Validator $validator ) {
		$this->namespace  = 'wpm-pcf/v1';
		$this->rest_base  = 'uploads';
		$this->selections = $selections;
		$this->uploads    = $uploads;
		$this->validator  = $validator;
	}

	/**
	 * Registers routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/nonce',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_nonce' ],
				'permission_callback' => '__return_true', // Public: storefront visitors upload files. See the class comment.
			]
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_item' ],
				'permission_callback' => '__return_true', // Public: checked with the session nonce and the rate limit in the callback.
				'args'                => [
					'nonce'      => [
						'type'     => 'string',
						'required' => true,
					],
					'product_id' => [
						'type'     => 'integer',
						'required' => true,
					],
					'group_id'   => [
						'type'     => 'integer',
						'required' => true,
					],
					'field_id'   => [
						'type'     => 'string',
						'required' => true,
					],
				],
			]
		);
	}

	/**
	 * A fresh upload nonce for the current (possibly new) session.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_nonce( $request ) {
		if ( ! $this->start_session() ) {
			return $this->session_error();
		}
		return $this->no_store( new \WP_REST_Response( [ 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ] ) );
	}

	/**
	 * Stores one file for one file field.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		if ( ! $this->start_session() ) {
			return $this->session_error();
		}
		if ( ! wp_verify_nonce( (string) $request->get_param( 'nonce' ), self::NONCE_ACTION ) ) {
			return $this->error( 'wpm_pcf_upload_nonce', __( 'Your session has expired. Reload the page and try again.', 'wpmelon-product-customization-fields' ), 403 );
		}
		if ( ! $this->within_rate_limit() ) {
			return $this->error( 'wpm_pcf_upload_rate', __( 'Too many uploads. Wait a few minutes and try again.', 'wpmelon-product-customization-fields' ), 429 );
		}

		$field = $this->field( (int) $request->get_param( 'product_id' ), (int) $request->get_param( 'group_id' ), (string) $request->get_param( 'field_id' ) );
		if ( null === $field ) {
			return $this->error( 'wpm_pcf_upload_field', __( 'This product does not accept a file here.', 'wpmelon-product-customization-fields' ), 400 );
		}

		$files = $request->get_file_params();
		$file  = is_array( $files['file'] ?? null ) ? $files['file'] : null;
		if ( null === $file || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return $this->missing_file_error();
		}
		if ( ! $this->pending_has_room( (int) ( $file['size'] ?? 0 ) ) ) {
			return $this->error( 'wpm_pcf_upload_full', __( 'Uploads are temporarily unavailable. Try again later.', 'wpmelon-product-customization-fields' ), 503 );
		}
		if ( ! is_uploaded_file( (string) ( $file['tmp_name'] ?? '' ) ) ) {
			return $this->missing_file_error();
		}

		$name   = (string) ( $file['name'] ?? '' );
		$result = $this->validator->validate( (string) $file['tmp_name'], $name, $field );
		if ( ! $result['ok'] ) {
			return $this->error( 'wpm_pcf_upload_invalid', $result['error'], 400 );
		}

		$token = $this->uploads->store(
			(string) $file['tmp_name'],
			$name,
			[
				'mime'       => $result['mime'],
				'ext'        => $result['ext'],
				'group_id'   => (int) $request->get_param( 'group_id' ),
				'field_id'   => (string) $field['id'],
				'product_id' => (int) $request->get_param( 'product_id' ),
			]
		);
		if ( null === $token ) {
			return $this->error( 'wpm_pcf_upload_store', __( 'The file could not be saved. Try again.', 'wpmelon-product-customization-fields' ), 500 );
		}

		$record   = $this->uploads->find( $token );
		$response = new \WP_REST_Response(
			[
				'token' => $token,
				'name'  => (string) ( $record['name'] ?? '' ),
			],
			201
		);
		return $this->no_store( $response );
	}

	/**
	 * The file field a request targets, from the product's current groups.
	 *
	 * @param int    $product_id Product id.
	 * @param int    $group_id   Group id.
	 * @param string $field_id   Field id.
	 * @return array<string, mixed>|null
	 */
	private function field( int $product_id, int $group_id, string $field_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() ) {
			return null;
		}
		foreach ( $this->selections->groups_for( $product ) as $group ) {
			if ( $group->id !== $group_id ) {
				continue;
			}
			foreach ( $this->selections->fields_of( $group ) as $field ) {
				if ( $field['id'] === $field_id && 'file' === $field['type'] ) {
					return $field;
				}
			}
		}
		return null;
	}

	/**
	 * Loads the WooCommerce session and starts one for guests.
	 *
	 * Refuses when a valid login cookie arrives without REST authentication
	 * (no X-WP-Nonce): the request then runs as a guest, and WooCommerce would
	 * read the customer's session cookie as a logout and destroy their session.
	 */
	private function start_session(): bool {
		if ( ! is_user_logged_in() && false !== wp_validate_auth_cookie( '', 'logged_in' ) ) {
			return false;
		}
		if ( ! WC()->session instanceof \WC_Session ) {
			wc_load_cart();
		}
		$session = WC()->session;
		if ( ! $session instanceof \WC_Session_Handler ) {
			return $session instanceof \WC_Session;
		}
		if ( ! $session->has_session() ) {
			$session->set_customer_session_cookie( true );
		}
		return true;
	}

	/**
	 * Error for a request whose session cannot be used.
	 */
	private function session_error(): \WP_Error {
		return $this->error( 'wpm_pcf_upload_session', __( 'Your session has expired. Reload the page and try again.', 'wpmelon-product-customization-fields' ), 403 );
	}

	/**
	 * Counts this upload against the client IP's window.
	 */
	private function within_rate_limit(): bool {
		$limit = (int) apply_filters( 'wpm_pcf_upload_rate_limit', self::RATE_LIMIT );
		$key   = 'wpm_pcf_upl_' . md5( $this->client_ip() );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, self::RATE_WINDOW );
		return true;
	}

	/**
	 * The client IP the rate limit counts against: REMOTE_ADDR, unless a site
	 * behind a trusted proxy supplies its own through `wpm_pcf_upload_client_ip`.
	 */
	private function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = (string) rest_is_ip_address( $remote );
		return (string) apply_filters( 'wpm_pcf_upload_client_ip', $ip );
	}

	/**
	 * Whether pending/ can take one more file of this size. When it is full,
	 * stale files are cleaned up first.
	 *
	 * @param int $size Size of the incoming file in bytes.
	 */
	private function pending_has_room( int $size ): bool {
		$max_files = (int) apply_filters( 'wpm_pcf_pending_max_files', self::MAX_PENDING_FILES );
		$max_bytes = (int) apply_filters( 'wpm_pcf_pending_max_bytes', self::MAX_PENDING_BYTES );
		$fits      = static fn( array $usage ): bool => $usage['files'] + 1 <= $max_files && $usage['bytes'] + max( 0, $size ) <= $max_bytes;

		if ( $fits( $this->uploads->pending_usage() ) ) {
			return true;
		}
		$this->uploads->cleanup_pending( Upload_Cleanup::MAX_AGE );
		return $fits( $this->uploads->pending_usage() );
	}

	/**
	 * Error for a request without a usable uploaded file.
	 */
	private function missing_file_error(): \WP_Error {
		return $this->error( 'wpm_pcf_upload_missing', __( 'No file was received. Try again.', 'wpmelon-product-customization-fields' ), 400 );
	}

	/**
	 * Error response that is never cached.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 */
	private function error( string $code, string $message, int $status ): \WP_Error {
		nocache_headers();
		return new \WP_Error( $code, $message, [ 'status' => $status ] );
	}

	/**
	 * Marks a response as uncacheable.
	 *
	 * @param \WP_REST_Response $response Response.
	 */
	private function no_store( \WP_REST_Response $response ): \WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}
}
