<?php
/**
 * Weekly email listing store links that no longer show on published items: cloaked offers the
 * network paused, banned or ended, cloaked links that were deleted, and pasted links that are
 * broken. Nothing is sent in a week with no problems.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuy\Items;
use WhereToBuy\Stores;

final class DeadLinks {

	public const HOOK = 'wtbp_dead_links';

	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'cron' ) );
	}

	public static function cron(): void {
		if ( Settings::get( 'dead_link_email' ) ) {
			self::send();
		}
	}

	/**
	 * Problems on published items.
	 *
	 * @return list<array{item_id: int, title: string, store: string, reason: string, cloaked: bool}>
	 */
	public static function find(): array {
		$stores = array();
		foreach ( Stores::all() as $store ) {
			$stores[ (string) $store['id'] ] = $store;
		}

		$out = array();
		$ids = get_posts(
			array(
				'post_type'      => Items::POST_TYPE,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $item_id ) {
			foreach ( Items::links( (int) $item_id ) as $store_id => $entry ) {
				$store = $stores[ $store_id ] ?? null;
				if ( null === $store || empty( $store['enabled'] ) ) {
					continue; // Switched-off stores are hidden on purpose.
				}
				$check = Items::check( $store, $entry, (int) $item_id );
				if ( $check['ok'] ) {
					continue;
				}
				$out[] = array(
					'item_id' => (int) $item_id,
					'title'   => get_the_title( (int) $item_id ),
					'store'   => (string) $store['name'],
					'reason'  => $check['reason'],
					'cloaked' => $entry['alc'] > 0,
				);
			}
		}
		return $out;
	}

	/**
	 * Send the email.
	 *
	 * @param bool $always Send even when nothing is wrong (the "Send a test email" button).
	 * @return int Problems found, or -1 if the email couldn't be sent.
	 */
	public static function send( bool $always = false ): int {
		$problems = self::find();
		if ( ! $problems && ! $always ) {
			return 0;
		}
		$sent = wp_mail( Settings::emailTo(), self::subject( $problems ), self::body( $problems ) );
		return $sent ? count( $problems ) : -1;
	}

	/** @param list<array{item_id: int, title: string, store: string, reason: string, cloaked: bool}> $problems */
	public static function subject( array $problems ): string {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		if ( ! $problems ) {
			/* translators: %s: site name */
			return sprintf( __( '[%s] Where to Buy: all store links are working', 'where-to-buy-affiliate-tools' ), $site );
		}
		return sprintf(
			/* translators: 1: site name, 2: number of links */
			_n( '[%1$s] Where to Buy: %2$d store link needs attention', '[%1$s] Where to Buy: %2$d store links need attention', count( $problems ), 'where-to-buy-affiliate-tools' ),
			$site,
			count( $problems )
		);
	}

	/** @param list<array{item_id: int, title: string, store: string, reason: string, cloaked: bool}> $problems */
	public static function body( array $problems ): string {
		if ( ! $problems ) {
			return __( 'Every store link on your published Where to Buy items is working. You’ll only get this email in weeks when something needs fixing.', 'where-to-buy-affiliate-tools' ) . "\n";
		}
		$lines   = array();
		$lines[] = __( 'These store buttons are hidden on your site, so visitors can’t use them:', 'where-to-buy-affiliate-tools' );
		$lines[] = '';
		$by_item = array();
		foreach ( $problems as $p ) {
			$by_item[ $p['item_id'] ][] = $p;
		}
		foreach ( $by_item as $item_id => $rows ) {
			$lines[] = $rows[0]['title'];
			foreach ( $rows as $p ) {
				$lines[] = '  - ' . $p['store'] . ': ' . $p['reason'];
			}
			$lines[] = '  ' . __( 'Edit:', 'where-to-buy-affiliate-tools' ) . ' ' . admin_url( 'post.php?post=' . $item_id . '&action=edit' );
			$lines[] = '';
		}
		$lines[] = __( 'Paused or banned offers come back by themselves if the network approves you again; Offer Link Cloaker checks twice a day.', 'where-to-buy-affiliate-tools' );
		$lines[] = __( 'Turn this email off in Where to Buy → Affiliate Tools.', 'where-to-buy-affiliate-tools' ) . ' ' . admin_url( 'edit.php?post_type=wtb_item&page=' . Admin\SettingsPage::SLUG );
		return implode( "\n", $lines ) . "\n";
	}
}
