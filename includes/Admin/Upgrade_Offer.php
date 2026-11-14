<?php
/**
 * The Pro upgrade offer: prices, the pricing link and the early-bird phase.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of the Pro offer. The admin app reads it from
 * window.wpmPcf.upgradeOffer, so no price or sale date is written anywhere else
 * in Free.
 *
 * Nothing is fetched: the end date is fixed and compared with the server clock,
 * so an old install switches to the regular prices by itself. The phase names
 * are the landing page's, and its EARLY_BIRD_END is the same moment.
 */
class Upgrade_Offer {

	public const PRICING_URL = 'https://wpmelon.com/product-options/#pricing';

	/** 3-site plans, in US dollars. */
	public const YEARLY_EARLY     = 29;
	public const YEARLY_REGULAR   = 59;
	public const LIFETIME_EARLY   = 99;
	public const LIFETIME_REGULAR = 209;

	/** 2027-02-01 12:00:00 UTC: the end of January 31 anywhere on earth. */
	public const EARLY_BIRD_END = 1801483200;

	public const PHASE_EARLY_BIRD = 'early-bird';
	public const PHASE_REGULAR    = 'regular';

	/**
	 * The phase at a given time. Half-open: at exactly EARLY_BIRD_END it is over.
	 *
	 * @param int $now Unix timestamp.
	 */
	public static function phase_for( int $now ): string {
		return $now < self::EARLY_BIRD_END ? self::PHASE_EARLY_BIRD : self::PHASE_REGULAR;
	}

	/**
	 * The offer at a given time: `window.wpmPcf.upgradeOffer`.
	 *
	 * @param int $now Unix timestamp.
	 * @return array<string, mixed>
	 */
	public static function js_config( int $now ): array {
		$early = self::PHASE_EARLY_BIRD === self::phase_for( $now );

		return [
			'phase'        => self::phase_for( $now ),
			'pricingUrl'   => self::PRICING_URL,
			'shortLabel'   => sprintf(
				/* translators: %s: the yearly price, e.g. "$29". */
				__( 'from %s/yr', 'wpmelon-product-customization-fields' ),
				self::money( $early ? self::YEARLY_EARLY : self::YEARLY_REGULAR )
			),
			'deadlineLine' => $early ? __( 'Early-bird price, until January 31', 'wpmelon-product-customization-fields' ) : null,
			'yearly'       => [
				'price'   => self::money( $early ? self::YEARLY_EARLY : self::YEARLY_REGULAR ),
				'regular' => $early ? self::money( self::YEARLY_REGULAR ) : null,
			],
			'lifetime'     => [
				'price'   => self::money( $early ? self::LIFETIME_EARLY : self::LIFETIME_REGULAR ),
				'regular' => $early ? self::money( self::LIFETIME_REGULAR ) : null,
			],
		];
	}

	/**
	 * A price in the offer's currency. Never the store's: Pro is sold in dollars.
	 *
	 * @param int $amount Whole dollars.
	 */
	private static function money( int $amount ): string {
		return '$' . $amount;
	}
}
