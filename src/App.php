<?php
/**
 * Starts the add-on once WP Foundation says it's ready.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuyPro\Vendor\Bignall\WPFoundation\Plugin;

final class App {

	private static ?Plugin $plugin = null;

	public static function boot( Plugin $plugin ): void {
		self::$plugin = $plugin;
		load_plugin_textdomain( 'where-to-buy-pro', false, dirname( $plugin->basename() ) . '/languages' );

		Settings::init();
		DeadLinks::init();

		if ( is_admin() ) {
			Admin\LicencePage::init();
			Admin\SettingsPage::init();
			if ( Licence::active() ) {
				Admin\ImportPage::init();
				Admin\CloakField::init();
				Admin\ClickColumns::init();
			} else {
				Admin\ImportPage::initLocked();
			}
		}
	}

	public static function plugin(): Plugin {
		if ( null === self::$plugin ) {
			throw new \LogicException( 'Where to Buy Pro is not ready yet.' );
		}
		return self::$plugin;
	}

	public static function url( string $path = '' ): string {
		return plugins_url( $path, WTBP_FILE );
	}

	public static function version(): string {
		return self::plugin()->currentVersion();
	}
}
