<?php
/**
 * Turns affiliate offers into Where to Buy items: one item per offer, sold through the
 * network's store (WarriorPlus or JVZoo) with the offer's cloaked link.
 *
 * Running it again for the same offer finds the item made last time instead of making another.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use AffLinkCloaker\Sources\Offer;
use WhereToBuy\Items;
use WP_Error;

final class OfferImport {

	/** On items made here: the cloaked link id they were made for. */
	public const META_LINK = '_wtbp_alc';

	/**
	 * @param list<Offer>                           $offers  Offers to import.
	 * @param array{status?: string, category?: int} $options Item status ("draft"/"publish") and category term id.
	 * @return list<array{offer: Offer, status: string, item_id: int, error: ?WP_Error}>
	 *         status: "created", "exists" (item_id is the earlier item) or "error".
	 */
	public static function run( array $offers, array $options = array() ): array {
		$status   = 'publish' === ( $options['status'] ?? '' ) ? 'publish' : 'draft';
		$category = absint( $options['category'] ?? 0 );
		$out      = array();

		foreach ( $offers as $offer ) {
			$out[] = self::one( $offer, $status, $category );
		}
		return $out;
	}

	/** @return array{offer: Offer, status: string, item_id: int, error: ?WP_Error} */
	private static function one( Offer $offer, string $status, int $category ): array {
		$fail = static fn ( WP_Error $e ): array => array( 'offer' => $offer, 'status' => 'error', 'item_id' => 0, 'error' => $e );

		$store_id = NetworkStores::ensure( $offer->source );
		if ( '' === $store_id ) {
			return $fail( new WP_Error( 'wtbp_network', __( 'This link isn’t from WarriorPlus or JVZoo.', 'where-to-buy-affiliate-tools' ) ) );
		}

		$link_id = Cloak::linkForOffer( $offer );
		if ( is_wp_error( $link_id ) ) {
			return $fail( $link_id );
		}

		$existing = self::itemFor( $link_id );
		if ( $existing ) {
			return array( 'offer' => $offer, 'status' => 'exists', 'item_id' => $existing, 'error' => null );
		}

		$item_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => Items::POST_TYPE,
					'post_title'  => '' !== $offer->name ? $offer->name : __( 'Untitled offer', 'where-to-buy-affiliate-tools' ),
					'post_status' => $status,
				)
			),
			true
		);
		if ( is_wp_error( $item_id ) ) {
			return $fail( $item_id );
		}

		Items::saveLinks(
			$item_id,
			array(
				$store_id => array(
					'url' => '',
					'alc' => $link_id,
				),
			)
		);
		update_post_meta( $item_id, self::META_LINK, $link_id );
		if ( $category ) {
			wp_set_object_terms( $item_id, $category, Items::TAXONOMY );
		}

		return array( 'offer' => $offer, 'status' => 'created', 'item_id' => (int) $item_id, 'error' => null );
	}

	/** The item made earlier for a cloaked link (any status but trash), or 0. */
	public static function itemFor( int $link_id ): int {
		$ids = get_posts(
			array(
				'post_type'      => Items::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'meta_key'       => self::META_LINK, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => (string) $link_id, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}
}
