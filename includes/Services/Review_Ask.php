<?php
/**
 * The one-time WordPress.org review ask.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Services;

use WPMelon\PCF\Order\Order_Item_Handler;

defined( 'ABSPATH' ) || exit;

/**
 * Asks the store owner for a WordPress.org review once, after a real success:
 * the first order with options that goes through (plan decision D9, #106).
 *
 * The ask starts when an order carrying our snapshot moves from pending,
 * failed or checkout-draft to processing, on-hold or completed: what classic
 * and block checkout both do once the order is placed and accepted (a free
 * order through payment_complete()). Unpaid and failed orders never count, nor
 * does an old order moved from processing to completed. Old orders are never
 * scanned: once the ask has started, the hook returns after one autoloaded
 * option read.
 *
 * State is one per-site option, so on multisite each site is asked on its own
 * and a choice made by one manager holds for the site:
 *
 *   started    when the ask started (Unix time)
 *   order      the order that started it
 *   show_after the notice shows from then on (started, or the end of a snooze)
 *   snoozed    1 once "Maybe later" was chosen
 *   done       '' while open; reviewed, dismissed or later once closed for good
 *
 * No request leaves the site: the notice's buttons post to our own REST route
 * (Review_Ask_Controller) and its links are plain links.
 */
class Review_Ask {

	/**
	 * Per-site option holding the state.
	 */
	public const OPTION = 'wpm_pcf_review_ask';

	/**
	 * How long "Maybe later" hides the notice.
	 */
	public const SNOOZE = 14 * DAY_IN_SECONDS;

	/**
	 * The plugin's review form on WordPress.org (Pro users review the same
	 * plugin: Pro is the WordPress.org plugin plus pro/).
	 */
	public const REVIEW_URL = 'https://wordpress.org/support/plugin/wpmelon-product-customization-fields/reviews/#new-post';

	/**
	 * WPMelon's support desk, for "Something's not right? Tell us".
	 */
	public const SUPPORT_URL = 'https://helpdesk.wpmelon.com/';

	/**
	 * The choices a manager can make.
	 */
	public const CHOICE_REVIEW  = 'review';
	public const CHOICE_LATER   = 'later';
	public const CHOICE_DISMISS = 'dismiss';

	/**
	 * Statuses an order leaves when it is placed and accepted.
	 */
	private const FROM = [ 'pending', 'failed', 'checkout-draft' ];

	/**
	 * Statuses of an accepted order.
	 */
	private const TO = [ 'processing', 'on-hold', 'completed' ];

	/**
	 * Registers hooks. On every request: statuses change at checkout, in the
	 * admin, from gateways' webhooks and from the REST API.
	 */
	public function register(): void {
		add_action( 'woocommerce_order_status_changed', [ $this, 'maybe_start' ], 10, 4 );
	}

	/**
	 * Starts the ask on the first accepted order with options.
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $from     Previous status, without the wc- prefix.
	 * @param mixed $to       New status, without the wc- prefix.
	 * @param mixed $order    Order.
	 */
	public function maybe_start( mixed $order_id, mixed $from, mixed $to, mixed $order = null ): void {
		if ( null !== $this->state() ) {
			return;
		}
		if ( ! in_array( $from, self::FROM, true ) || ! in_array( $to, self::TO, true ) ) {
			return;
		}
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order || ! self::has_options( $order ) ) {
			return;
		}

		$now = time();
		// add_option() refuses an option it can read, so a later order never restarts it. Two
		// checkouts at the same instant may both write; the second order's id and time then win.
		add_option(
			self::OPTION,
			[
				'started'    => $now,
				'order'      => $order->get_id(),
				'show_after' => $now,
				'snoozed'    => 0,
				'done'       => '',
			],
			'',
			true
		);
	}

	/**
	 * Whether an order has a line with options (our snapshot, written at checkout).
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function has_options( \WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			if ( is_array( $item->get_meta( Order_Item_Handler::META ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The state, or null before the ask started.
	 *
	 * @return array{started: int, order: int, show_after: int, snoozed: int, done: string}|null
	 */
	public function state(): ?array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) ) {
			return null;
		}
		return [
			'started'    => (int) ( $stored['started'] ?? 0 ),
			'order'      => (int) ( $stored['order'] ?? 0 ),
			'show_after' => (int) ( $stored['show_after'] ?? 0 ),
			'snoozed'    => (int) ( $stored['snoozed'] ?? 0 ),
			'done'       => is_string( $stored['done'] ?? null ) ? $stored['done'] : '',
		];
	}

	/**
	 * Whether the notice is due: started, not closed, not snoozed.
	 *
	 * @param int $now Unix time.
	 */
	public function is_due( int $now ): bool {
		$state = $this->state();
		return null !== $state && '' === $state['done'] && $now >= $state['show_after'];
	}

	/**
	 * Whether "Maybe later" is still on offer: only the first time it shows.
	 */
	public function can_snooze(): bool {
		$state = $this->state();
		return null !== $state && 0 === $state['snoozed'];
	}

	/**
	 * Records a manager's choice.
	 *
	 * - review, dismiss: closed for good.
	 * - later: hidden for SNOOZE the first time; the second time it shows,
	 *   closes it. A "later" while snoozed (the notice still open in another
	 *   tab, or for another manager) changes nothing.
	 *
	 * @param string $choice One of the CHOICE_* constants.
	 * @param int    $now    Unix time.
	 * @return bool False when nothing changed (not started, already closed, snoozed, unknown choice).
	 */
	public function record( string $choice, int $now ): bool {
		$state = $this->state();
		if ( null === $state || '' !== $state['done'] ) {
			return false;
		}

		switch ( $choice ) {
			case self::CHOICE_REVIEW:
				$state['done'] = 'reviewed';
				break;
			case self::CHOICE_DISMISS:
				$state['done'] = 'dismissed';
				break;
			case self::CHOICE_LATER:
				if ( $now < $state['show_after'] ) {
					return false;
				}
				if ( 0 === $state['snoozed'] ) {
					$state['snoozed']    = 1;
					$state['show_after'] = $now + self::SNOOZE;
				} else {
					$state['done'] = 'later';
				}
				break;
			default:
				return false;
		}

		update_option( self::OPTION, $state, true );
		return true;
	}
}
