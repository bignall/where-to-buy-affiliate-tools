<?php
/**
 * Licensing through Freemius.
 *
 * Where to Buy Pro is sold with yearly, monthly and lifetime licences. A licence is needed for the Pro screens
 * (Import offers, cloaking from the item screen, click counts). Links and items made with Pro
 * keep working whatever happens to the licence, because they're ordinary Where to Buy items and
 * Affiliate Link Cloaker links.
 *
 * Buying happens on the product page, not Freemius's built-in pricing screen, so buyers see the
 * same prices, refund terms and support wording as on the website.
 *
 * Until ID and PUBLIC_KEY are filled in, Freemius isn't loaded and the build counts as licensed,
 * so development builds can be tested. The release workflow refuses to build without them.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuyPro\Vendor\Bignall\WPFoundation\Plugin;

final class Licence {

	/** Freemius product ID, from the Freemius dashboard (Settings → Keys). */
	public const ID = '45933';

	/** Freemius public key (starts pk_). Public by design: it ships in the plugin. */
	public const PUBLIC_KEY = 'pk_d05e5582ab8de0947f61936cd281d';

	/** The product page, where the prices and buy buttons are. */
	public const PRODUCT_URL = 'https://rbcreativesolutions.net/where-to-buy-pro/';

	public const SLUG = 'where-to-buy-pro';
	public const PAGE = 'wtbp-licence';

	private static ?\Freemius $fs = null;

	/** Whether this build has its Freemius product ID and public key. */
	public static function configured(): bool {
		return '' !== self::ID && '' !== self::PUBLIC_KEY;
	}

	/**
	 * Start Freemius. Called from the main plugin file as it loads, which Freemius requires.
	 *
	 * @param string $file Main plugin file.
	 */
	public static function init( string $file ): void {
		if ( null !== self::$fs || ! self::configured() || ! function_exists( 'fs_dynamic_init' ) ) {
			return;
		}

		self::$fs = fs_dynamic_init(
			array(
				'id'               => self::ID,
				'slug'             => self::SLUG,
				'type'             => 'plugin',
				'public_key'       => self::PUBLIC_KEY,
				'is_premium'       => true,
				'is_premium_only'  => true,
				'has_addons'       => false,
				'has_paid_plans'   => true,
				'is_org_compliant' => false,
				'menu'             => array(
					'slug'    => self::PAGE,
					'account' => false,
					'contact' => false,
					'support' => false,
					'pricing' => false,
					'parent'  => array( 'slug' => 'edit.php?post_type=wtb_item' ),
				),
			)
		);

		// Freemius's own buy and renew links go to the product page too.
		self::$fs->add_filter( 'pricing_url', static fn (): string => self::PRODUCT_URL );

		// WordPress keeps one uninstall hook per plugin, and both Freemius and WP Foundation
		// register one. Whichever wins, WP Foundation's cleanup runs.
		self::$fs->add_action(
			'after_uninstall',
			static function () use ( $file ): void {
				Plugin::instance( plugin_basename( $file ) )?->lifecycle()->uninstall();
			}
		);

		do_action( 'wtbp_fs_loaded', self::$fs );
	}

	/** The Freemius instance, once started. */
	public static function fs(): ?\Freemius {
		return self::$fs;
	}

	/** Whether this site may use the Pro screens. */
	public static function active(): bool {
		if ( ! self::configured() ) {
			/**
			 * Development builds (no Freemius keys yet) count as licensed.
			 *
			 * @param bool $licensed
			 */
			return (bool) apply_filters( 'wtbp_unconfigured_is_licensed', true );
		}
		return null !== self::$fs && self::$fs->can_use_premium_code();
	}

	/** Where to activate or manage the licence. */
	public static function url(): string {
		if ( null !== self::$fs && self::$fs->is_registered() ) {
			return self::$fs->get_account_url();
		}
		return admin_url( 'edit.php?post_type=wtb_item&page=' . self::PAGE );
	}

	/** Where to buy a licence. */
	public static function buyUrl(): string {
		return self::PRODUCT_URL;
	}
}
