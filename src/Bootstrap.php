<?php
/**
 * Plugin definition: lifecycle handled by WP Foundation.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuyPro\Admin\ImportPage;
use WhereToBuyPro\Admin\SettingsPage;
use WhereToBuyPro\Vendor\Bignall\WPFoundation\Plugin;
use WhereToBuyPro\Vendor\Bignall\WPFoundation\Support\Handlers\RemoteRegistrationHandler;
use WhereToBuyPro\Vendor\Bignall\WPFoundation\Support\Support;

final class Bootstrap {

	public const PREFIX       = 'wtbp';
	public const CORE         = 'where-to-buy/where-to-buy.php';
	public const CORE_VERSION = '0.14.0';

	public const SUPPORT_URL  = 'https://rbcreativesolutions.net/support/';
	public const PRIVACY_URL  = 'https://rbcreativesolutions.net/privacy-policy/';
	public const REGISTER_URL = 'https://rbcreativesolutions.net/wp-json/rb-registrations/v1/register';

	/**
	 * The support box on Pro's own screens, with optional free registration. Shared with the
	 * other RB Creative Solutions plugins, so registering once covers them all.
	 */
	public static function support(): Support {
		return Support::make( self::SUPPORT_URL )
			->author( 'RB Creative Solutions' )
			->group( 'rb-creative-solutions' )
			->registration(
				new RemoteRegistrationHandler( self::REGISTER_URL ),
				perks: array(
					__( 'Priority email support', 'where-to-buy-affiliate-tools' ),
					__( 'Early access to new versions', 'where-to-buy-affiliate-tools' ),
					__( 'Setup tips for Where to Buy Affiliate Tools', 'where-to-buy-affiliate-tools' ),
				),
				privacyUrl: self::PRIVACY_URL,
				confirmByEmail: true
			)
			->screens( 'wtb_item_page_' . ImportPage::SLUG, 'wtb_item_page_' . SettingsPage::SLUG )
			// Not on WordPress.org yet, so no review link in the footer.
			->reviewUrl( '' );
	}

	public static function plugin( string $file ): Plugin {
		return Plugin::create( $file, self::PREFIX )
			->requires(
				php: '8.1',
				wp: '6.5',
				plugins: array(
					self::CORE => 'Where to Buy',
				)
			)
			->requirement( array( self::class, 'coreVersion' ) )
			->requirement( array( self::class, 'cloaker' ) )
			->options(
				array(
					Settings::OPTION   => Settings::defaults(),
					ImageRoles::OPTION => ImageRoles::defaults(),
				)
			)
			->settings( Ai\Settings::store() )
			->options(
				array(
					Ai\Writer::LOG   => array(),
					Ai\Queue::OPTION => array(),
					Ai\Queue::STATUS => array(),
				)
			)
			->cron( DeadLinks::HOOK, 'weekly' )
			->deleteDataOnUninstall( true )
			->onReady( static fn ( Plugin $plugin ) => App::boot( $plugin ) )
			// On init, so its translated text isn't loaded too early.
			->onReady(
				static function ( Plugin $plugin ): void {
					add_action( 'init', static fn () => $plugin->support( self::support() ) );
				}
			);
	}

	/**
	 * Offer Link Cloaker must be active. Checked by its constant rather than its folder, so it
	 * works from either folder: offer-link-cloaker, or aff-link-cloaker from before the rename.
	 */
	public static function cloaker(): ?string {
		if ( defined( 'ALC_FILE' ) ) {
			return null;
		}
		/* translators: %s: plugin name */
		return sprintf( __( 'The plugin "%s" must be installed and active.', 'where-to-buy-affiliate-tools' ), 'Offer Link Cloaker' );
	}

	/** Where to Buy must be new enough to have the item editor and Social posts hooks Pro uses. */
	public static function coreVersion(): ?string {
		if ( ! defined( 'WTB_FILE' ) ) {
			return null; // Not active: the plugin requirement reports that.
		}
		$version = (string) get_file_data( WTB_FILE, array( 'Version' => 'Version' ) )['Version'];
		if ( version_compare( $version, self::CORE_VERSION, '>=' ) ) {
			return null;
		}
		/* translators: 1: required version, 2: installed version */
		return sprintf( __( 'Where to Buy Affiliate Tools needs Where to Buy %1$s or newer (you have %2$s).', 'where-to-buy-affiliate-tools' ), self::CORE_VERSION, $version );
	}
}
