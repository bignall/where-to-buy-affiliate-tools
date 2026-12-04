<?php
/**
 * Plugin Name:       Where to Buy Affiliate Tools
 * Plugin URI:        https://rbcreativesolutions.net/where-to-buy-affiliate-tools/
 * Description:       Writes item descriptions and social posts with AI, turns your WarriorPlus and JVZoo offers into Where to Buy items, cloaks store links from the item screen, shows clicks for each item and store, and emails you about links that stopped paying.
 * Version:           0.5.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  where-to-buy, offer-link-cloaker
 * Author:            RB Creative Solutions
 * Author URI:        https://rbcreativesolutions.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       where-to-buy-affiliate-tools
 *
 * @package WhereToBuyPro
 */

defined( 'ABSPATH' ) || exit;

// Keep this file PHP 5.6-compatible so old hosts get a notice instead of a parse error.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Where to Buy Affiliate Tools requires PHP 8.1 or newer.', 'where-to-buy-affiliate-tools' ) . '</p></div>';
		}
	);
	return;
}

// The old "where-to-buy-pro" folder from before the rename is still active, or another copy
// is already loaded. Both use the same settings, so the old one can simply be removed.
if ( defined( 'WTBP_FILE' ) || defined( 'WHERE_TO_BUY_AFFILIATE_TOOLS_FILE' ) || in_array( 'where-to-buy-pro/where-to-buy-pro.php', (array) get_option( 'active_plugins', array() ), true ) || isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )['where-to-buy-pro/where-to-buy-pro.php'] ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Where to Buy Affiliate Tools (formerly Where to Buy Pro) is installed twice. Deactivate and delete Where to Buy Pro. Your settings are kept.', 'where-to-buy-affiliate-tools' ) . '</p></div>';
		}
	);
	return;
}

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Where to Buy Affiliate Tools is missing its dependencies. Run "composer install" in the plugin folder, or install a release zip.', 'where-to-buy-affiliate-tools' ) . '</p></div>';
		}
	);
	return;
}

if ( file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';

define( 'WHERE_TO_BUY_AFFILIATE_TOOLS_FILE', __FILE__ );

WhereToBuyPro\Bootstrap::plugin( __FILE__ )->boot();
