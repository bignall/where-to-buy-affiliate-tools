<?php
/**
 * Click counts for each item and store, read from Offer Link Cloaker's click log.
 *
 * Where to Buy sends clicks through a cloaked link as /go/<link>/<item slug>/, so the cloaker
 * logs the item's slug as the sub-ID. Counting by link and sub-ID gives the clicks for one
 * store on one item, even when several items share a cloaked link.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use AffLinkCloaker\ClicksTable;
use WhereToBuy\Items;

final class Stats {

	/** @var array<int, array<string, array{d7: int, d30: int, total: int}>> */
	private static array $cache = array();

	/**
	 * Clicks per store for an item. Only stores using a cloaked link are counted.
	 *
	 * @return array<string, array{d7: int, d30: int, total: int}> Store id => counts.
	 */
	public static function forItem( int $item_id ): array {
		if ( isset( self::$cache[ $item_id ] ) ) {
			return self::$cache[ $item_id ];
		}
		$by_link = array();
		foreach ( Items::links( $item_id ) as $store_id => $entry ) {
			if ( $entry['alc'] > 0 ) {
				$by_link[ $entry['alc'] ][] = (string) $store_id;
			}
		}
		$out = array();
		if ( $by_link && Cloak::active() ) {
			$rows = self::query( array_keys( $by_link ), sanitize_title( (string) get_post_field( 'post_name', $item_id ) ) );
			foreach ( $by_link as $link_id => $stores ) {
				$counts = $rows[ $link_id ] ?? array( 'd7' => 0, 'd30' => 0, 'total' => 0 );
				foreach ( $stores as $store_id ) {
					$out[ $store_id ] = $counts;
				}
			}
		}
		return self::$cache[ $item_id ] = $out;
	}

	/** Total clicks for an item over its cloaked links in the last N days (0 = all time), or null if none are cloaked. */
	public static function itemTotal( int $item_id, string $period = 'd30' ): ?int {
		$counts = self::forItem( $item_id );
		if ( ! $counts ) {
			return null;
		}
		// Stores sharing one link would count its clicks twice; count each link once.
		$seen  = array();
		$total = 0;
		foreach ( Items::links( $item_id ) as $store_id => $entry ) {
			if ( $entry['alc'] > 0 && ! isset( $seen[ $entry['alc'] ] ) && isset( $counts[ $store_id ] ) ) {
				$seen[ $entry['alc'] ] = true;
				$total                += $counts[ $store_id ][ $period ];
			}
		}
		return $total;
	}

	/**
	 * @param list<int> $link_ids Cloaked link ids.
	 * @return array<int, array{d7: int, d30: int, total: int}>
	 */
	private static function query( array $link_ids, string $subid ): array {
		global $wpdb;
		if ( '' === $subid ) {
			return array();
		}
		$table = ( new ClicksTable() )->tableName();
		$in    = implode( ',', array_map( 'absint', $link_ids ) );
		$now   = time();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT link_id, COUNT(*) AS total, SUM(clicked_at >= %s) AS d30, SUM(clicked_at >= %s) AS d7
				FROM %i WHERE subid = %s AND link_id IN ({$in}) GROUP BY link_id",
				gmdate( 'Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS ),
				$table,
				$subid
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['link_id'] ] = array(
				'd7'    => (int) $row['d7'],
				'd30'   => (int) $row['d30'],
				'total' => (int) $row['total'],
			);
		}
		return $out;
	}
}
