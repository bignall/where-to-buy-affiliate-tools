<?php
/**
 * Upgrade steps.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

final class Migrations {

	/**
	 * Write with AI moved here from a preview in Where to Buy 0.12.0. Take over its settings
	 * (including the API key) and clear what it left behind. Runs on load while the old option
	 * exists, so it works for fresh installs and upgrades alike.
	 */
	public static function takeOverAiSettings(): void {
		$old = get_option( 'wtb_ai' );
		if ( false === $old ) {
			return;
		}
		$current = get_option( Ai\Settings::OPTION );
		$current = is_array( $current ) ? $current : array();
		if ( is_array( $old ) && '' === (string) ( $current['api_key'] ?? '' ) ) {
			update_option( Ai\Settings::OPTION, array_merge( Ai\Settings::defaults(), array_intersect_key( $old, Ai\Settings::defaults() ) ) );
		}
		$log = get_option( 'wtb_ai_log' );
		if ( is_array( $log ) && ! get_option( Ai\Writer::LOG ) ) {
			update_option( Ai\Writer::LOG, $log, false );
		}
		foreach ( array( 'wtb_ai', 'wtb_ai_log', 'wtb_ai_queue', 'wtb_ai_queue_status' ) as $option ) {
			delete_option( $option );
		}
		wp_clear_scheduled_hook( 'wtb_ai_queue_run' );
		Ai\Settings::store()->flush();
	}
}
