<?php
/**
 * Bulk "Write with AI": the chosen items wait in a queue and are written one at a time in the
 * background (WP-Cron), so a slow page never times out an admin screen.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

final class Queue {

	public const OPTION = 'wtbp_ai_queue';
	public const HOOK   = 'wtbp_ai_queue_run';

	/** Results of the current or last run: done, failed, last error. */
	public const STATUS = 'wtbp_ai_queue_status';

	/** Seconds between items. */
	private const GAP = 15;

	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
	}

	/**
	 * Add items to the queue and start it.
	 *
	 * @param list<int> $ids Items.
	 * @return int How many are waiting now.
	 */
	public static function add( array $ids ): int {
		$queue = self::pending();
		if ( ! $queue ) {
			update_option(
				self::STATUS,
				array(
					'done'   => 0,
					'failed' => 0,
					'error'  => '',
				),
				false
			);
		}
		$queue = array_values( array_unique( array_merge( $queue, array_map( 'intval', $ids ) ) ) );
		update_option( self::OPTION, $queue, false );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::HOOK );
		}
		return count( $queue );
	}

	/** @return list<int> */
	public static function pending(): array {
		$queue = get_option( self::OPTION, array() );
		return is_array( $queue ) ? array_values( array_map( 'intval', $queue ) ) : array();
	}

	/** @return array{done: int, failed: int, error: string} */
	public static function status(): array {
		$s = get_option( self::STATUS, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'done'   => (int) ( $s['done'] ?? 0 ),
			'failed' => (int) ( $s['failed'] ?? 0 ),
			'error'  => (string) ( $s['error'] ?? '' ),
		);
	}

	public static function clear(): void {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** Write the next item, then schedule the one after. */
	public static function run(): void {
		$queue = self::pending();
		$id    = array_shift( $queue );
		update_option( self::OPTION, $queue, false );
		if ( null !== $id ) {
			$status = self::status();
			$result = get_post( $id ) ? Writer::write( $id ) : new \WP_Error( 'gone', '' );
			if ( is_wp_error( $result ) ) {
				++$status['failed'];
				$status['error'] = $result->get_error_message();
				// A bad key or no key fails every item: stop instead of burning through the queue.
				if ( in_array( $result->get_error_code(), array( 'wtb_ai_auth', 'wtb_ai_no_key' ), true ) ) {
					$status['failed'] += count( $queue );
					$queue             = array();
					update_option( self::OPTION, $queue, false );
					wp_clear_scheduled_hook( self::HOOK );
				}
			} else {
				Apply::toItem( $id, $result );
				++$status['done'];
			}
			update_option( self::STATUS, $status, false );
		}
		if ( $queue && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + self::GAP, self::HOOK );
		}
	}
}
