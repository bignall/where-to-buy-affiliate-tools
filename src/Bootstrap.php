<?php
/**
 * Plugin definition: lifecycle handled by WP Foundation.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuyPro\Vendor\Bignall\WPFoundation\Plugin;

final class Bootstrap {

	public const PREFIX       = 'wtbp';
	public const CORE         = 'where-to-buy/where-to-buy.php';
	public const CORE_VERSION = '0.12.0';
	public const CLOAKER      = 'aff-link-cloaker/aff-link-cloaker.php';

	public static function plugin( string $file ): Plugin {
		return Plugin::create( $file, self::PREFIX )
			->requires(
				php: '8.1',
				wp: '6.5',
				plugins: array(
					self::CORE    => 'Where to Buy',
					self::CLOAKER => 'Affiliate Link Cloaker',
				)
			)
			->requirement( array( self::class, 'coreVersion' ) )
			->options( array( Settings::OPTION => Settings::defaults() ) )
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
			->onReady( static fn ( Plugin $plugin ) => App::boot( $plugin ) );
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
		return sprintf( __( 'Where to Buy Pro needs Where to Buy %1$s or newer (you have %2$s).', 'where-to-buy-pro' ), self::CORE_VERSION, $version );
	}
}
