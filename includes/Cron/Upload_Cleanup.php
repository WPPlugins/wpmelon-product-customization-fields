<?php
/**
 * Upload retention.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Cron;

use WPMelon\PCF\Order\Order_Item_Handler;
use WPMelon\PCF\Services\Upload_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Retention (plan Q7): files that never reach an order are deleted after 72
 * hours by a daily cron; files attached to an order are deleted when the order
 * is permanently deleted (`woocommerce_before_delete_order` fires for HPOS
 * and post storage).
 */
class Upload_Cleanup {

	public const HOOK = 'wpm_pcf_cleanup_uploads';

	/**
	 * Pending files older than this are deleted.
	 */
	public const MAX_AGE = 72 * HOUR_IN_SECONDS;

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
		add_action( 'init', [ $this, 'schedule' ] );
		add_action( self::HOOK, [ $this, 'run' ] );
		add_action( 'woocommerce_before_delete_order', [ $this, 'delete_order_files' ], 10, 2 );
	}

	/**
	 * Schedules the daily run once.
	 */
	public function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Deletes stale pending files.
	 */
	public function run(): int {
		return $this->uploads->cleanup_pending( self::MAX_AGE );
	}

	/**
	 * Deletes the files of an order that is being permanently deleted.
	 *
	 * @param int   $order_id Order id.
	 * @param mixed $order    Order.
	 */
	public function delete_order_files( $order_id, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			foreach ( array_keys( Order_Item_Handler::files_of( $item ) ) as $token ) {
				$this->uploads->delete( $token );
			}
		}
	}
}
