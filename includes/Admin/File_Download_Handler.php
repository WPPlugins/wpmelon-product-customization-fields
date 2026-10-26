<?php
/**
 * Admin download of customer uploads.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

use WPMelon\PCF\Order\Order_Item_Handler;
use WPMelon\PCF\Services\Upload_Service;
use WPMelon\PCF\Services\Upload_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Download" link per uploaded file under each line item of the admin
 * order screen, and serves the file through admin-post.php after a nonce and
 * an order-edit capability check. Files are never linked publicly.
 */
class File_Download_Handler {

	public const ACTION = 'wpm_pcf_download';

	/**
	 * Storage.
	 *
	 * @var Upload_Service
	 */
	private Upload_Service $uploads;

	/**
	 * Constructor.
	 *
	 * @param Upload_Service $uploads Storage.
	 */
	public function __construct( Upload_Service $uploads ) {
		$this->uploads = $uploads;
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_after_order_itemmeta', [ $this, 'render_links' ], 10, 2 );
		add_action( 'admin_post_' . self::ACTION, [ $this, 'download' ] );
		// Logged-out visitors get a clear 403 instead of WordPress's blank 400.
		add_action( 'admin_post_nopriv_' . self::ACTION, [ $this, 'deny' ] );
	}

	/**
	 * Download link per file.
	 *
	 * @param int   $item_id Item id.
	 * @param mixed $item    Item.
	 */
	public function render_links( $item_id, $item ): void {
		if ( ! $item instanceof \WC_Order_Item_Product || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		foreach ( Order_Item_Handler::files_of( $item ) as $token => $file ) {
			$url = wp_nonce_url(
				add_query_arg(
					[
						'action' => self::ACTION,
						'item'   => (int) $item_id,
						'token'  => $token,
					],
					admin_url( 'admin-post.php' )
				),
				self::ACTION . '_' . (int) $item_id
			);
			if ( null === $this->uploads->path( $token ) ) {
				printf(
					'<p class="wpm-pcf-download">%s</p>',
					/* translators: %s: file name. */
					esc_html( sprintf( __( 'File “%s” is no longer stored.', 'wpmelon-product-customization-fields' ), (string) $file['name'] ) )
				);
				continue;
			}
			printf(
				'<p class="wpm-pcf-download"><a href="%s">%s</a></p>',
				esc_url( $url ),
				/* translators: %s: file name. */
				esc_html( sprintf( __( 'Download “%s”', 'wpmelon-product-customization-fields' ), (string) $file['name'] ) )
			);
		}
	}

	/**
	 * The file an admin may download, or null.
	 *
	 * @param int    $item_id Order item id.
	 * @param string $token   Token.
	 * @return array{path: string, name: string, mime: string}|null
	 */
	public function resolve( int $item_id, string $token ): ?array {
		$item = \WC_Order_Factory::get_order_item( $item_id );
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return null;
		}
		$file = Order_Item_Handler::files_of( $item )[ $token ] ?? null;
		$path = null === $file ? null : $this->uploads->path( $token );
		if ( null === $path ) {
			return null;
		}
		$mime = (string) ( $file['mime'] ?? '' );
		return [
			'path' => $path,
			'name' => sanitize_file_name( (string) ( $file['name'] ?? 'file' ) ),
			'mime' => in_array( $mime, Upload_Validator::TYPES, true ) ? $mime : 'application/octet-stream',
		];
	}

	/**
	 * Refuses a download (403) with a short message.
	 */
	public function deny(): void {
		wp_die( esc_html__( 'You are not allowed to download this file.', 'wpmelon-product-customization-fields' ), '', [ 'response' => 403 ] );
	}

	/**
	 * Streams the file as an attachment. The capability is checked before the
	 * nonce, so anyone not allowed gets the same 403 message.
	 */
	public function download(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			$this->deny();
		}
		$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $item_id );

		$token = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : '';
		$file  = $this->resolve( $item_id, $token );
		if ( null === $file ) {
			wp_die( esc_html__( 'The file was not found.', 'wpmelon-product-customization-fields' ), '', [ 'response' => 404 ] );
		}

		nocache_headers();
		header( 'Content-Type: ' . $file['mime'] );
		header( 'Content-Disposition: attachment; filename="' . $file['name'] . '"; filename*=UTF-8\'\'' . rawurlencode( $file['name'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . (string) filesize( $file['path'] ) );
		readfile( $file['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a private file to an authorized admin.
		exit;
	}
}
