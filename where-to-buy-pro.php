<?php
/**
 * Plugin Name:       Where to Buy Pro
 * Plugin URI:        https://rbcreativesolutions.net/where-to-buy-pro/
 * Description:       Writes item descriptions and social posts with AI, turns your WarriorPlus and JVZoo offers into Where to Buy items, cloaks store links from the item screen, shows clicks for each item and store, and emails you about links that stopped paying.
 * Version:           0.2.1
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  where-to-buy, aff-link-cloaker
 * Author:            RB Creative Solutions
 * Author URI:        https://rbcreativesolutions.net/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       where-to-buy-pro
 *
 * @package WhereToBuyPro
 */

defined( 'ABSPATH' ) || exit;

// Keep this file PHP 5.6-compatible so old hosts get a notice instead of a parse error.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Where to Buy Pro requires PHP 8.1 or newer.', 'where-to-buy-pro' ) . '</p></div>';
		}
	);
	return;
}

if ( ! file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Where to Buy Pro is missing its dependencies. Run "composer install" in the plugin folder, or install a release zip.', 'where-to-buy-pro' ) . '</p></div>';
		}
	);
	return;
}

if ( file_exists( __DIR__ . '/vendor-prefixed/autoload.php' ) ) {
	require_once __DIR__ . '/vendor-prefixed/autoload.php';
}
require_once __DIR__ . '/vendor/autoload.php';

define( 'WTBP_FILE', __FILE__ );

// Freemius must start as the plugin file loads.
WhereToBuyPro\Licence::init( __FILE__ );

WhereToBuyPro\Bootstrap::plugin( __FILE__ )->boot();
