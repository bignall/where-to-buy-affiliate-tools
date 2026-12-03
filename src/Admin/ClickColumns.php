<?php
/**
 * "Clicks (30 days)" on the Where to Buy items list, sortable by nothing but readable at a
 * glance. Items with no cloaked links show a dash.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Admin;

use WhereToBuy\Items;
use WhereToBuyPro\Stats;

final class ClickColumns {

	public static function init(): void {
		add_filter( 'manage_' . Items::POST_TYPE . '_posts_columns', array( self::class, 'columns' ), 20 );
		add_action( 'manage_' . Items::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
	}

	/** @param array<string, string> $cols */
	public static function columns( array $cols ): array {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'wtb_stores' === $key ) {
				$new['wtbp_clicks'] = __( 'Clicks (30 days)', 'where-to-buy-affiliate-tools' );
			}
		}
		if ( ! isset( $new['wtbp_clicks'] ) ) {
			$new['wtbp_clicks'] = __( 'Clicks (30 days)', 'where-to-buy-affiliate-tools' );
		}
		return $new;
	}

	public static function column( string $col, int $post_id ): void {
		if ( 'wtbp_clicks' !== $col ) {
			return;
		}
		$total = Stats::itemTotal( $post_id );
		if ( null === $total ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No cloaked links', 'where-to-buy-affiliate-tools' ) . '</span>';
			return;
		}
		echo esc_html( number_format_i18n( $total ) );
	}
}
