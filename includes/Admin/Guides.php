<?php
/**
 * Links to the guides on wpmelon.com.
 *
 * @package WPMelon\PCF
 */

namespace WPMelon\PCF\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of the guide links. The admin app reads them from
 * window.wpmPcf.guides and adds the same tags, with the medium given here.
 *
 * Plain links: nothing is fetched or sent unless the merchant clicks one. Pro
 * links its own guides with url_for_slug(), so Free names none of them.
 */
class Guides {

	/** Every guide lives under this path: `<BASE><slug>/`. */
	public const BASE = 'https://wpmelon.com/docs/product-options/guides/';

	/** The docs hub and its section for this plugin. */
	public const HUB        = 'https://wpmelon.com/docs/';
	public const HUB_ANCHOR = 'pcf';

	/**
	 * Free's guides, by the key the admin app uses.
	 *
	 * @return array<string, string> Key => slug.
	 */
	public static function slugs(): array {
		return [
			'start'      => 'add-product-options',
			'pricing'    => 'pricing-options',
			'conditions' => 'conditional-logic',
			'uploads'    => 'file-uploads',
			'assignment' => 'assign-option-groups',
		];
	}

	/**
	 * `utm_medium`: which package the click came from.
	 */
	public static function medium(): string {
		return defined( 'WPM_PCF_PRO' ) && WPM_PCF_PRO ? 'pcf-pro' : 'pcf-free';
	}

	/**
	 * A Free guide, tagged with where the link sits.
	 *
	 * @param string $guide A key of slugs().
	 * @param string $place Where the link sits (`utm_content`).
	 */
	public static function url( string $guide, string $place ): string {
		$slugs = self::slugs();
		return isset( $slugs[ $guide ] ) ? self::url_for_slug( $slugs[ $guide ], $place ) : self::hub_url( $place );
	}

	/**
	 * Any guide under BASE, tagged with where the link sits.
	 *
	 * @param string $slug  The guide's slug.
	 * @param string $place Where the link sits (`utm_content`).
	 */
	public static function url_for_slug( string $slug, string $place ): string {
		return self::tag( self::BASE . sanitize_title( $slug ) . '/', $place );
	}

	/**
	 * The docs hub, at this plugin's section.
	 *
	 * @param string $place Where the link sits (`utm_content`).
	 */
	public static function hub_url( string $place ): string {
		return self::tag( self::HUB, $place ) . '#' . self::HUB_ANCHOR;
	}

	/**
	 * `window.wpmPcf.guides`: plain URLs (the app adds the tags) and the medium.
	 *
	 * @return array{hub: string, guides: array<string, string>, medium: string}
	 */
	public static function js_config(): array {
		$guides = [];
		foreach ( self::slugs() as $key => $slug ) {
			$guides[ $key ] = self::BASE . $slug . '/';
		}

		return [
			'hub'    => self::HUB . '#' . self::HUB_ANCHOR,
			'guides' => $guides,
			'medium' => self::medium(),
		];
	}

	/**
	 * Adds the tags. The same set as the upsell links, under the `docs` campaign.
	 *
	 * @param string $url   Untagged URL, without a fragment.
	 * @param string $place Where the link sits (`utm_content`).
	 */
	private static function tag( string $url, string $place ): string {
		return add_query_arg(
			[
				'utm_source'   => 'wp-admin',
				'utm_medium'   => self::medium(),
				'utm_campaign' => 'docs',
				'utm_content'  => sanitize_key( $place ),
			],
			$url
		);
	}
}
