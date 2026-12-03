<?php
/**
 * Everything Pro asks of Offer Link Cloaker, in one place, so a change on the cloaker's
 * side only needs fixing here.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use AffLinkCloaker\App as CloakerApp;
use AffLinkCloaker\Importer;
use AffLinkCloaker\Links;
use AffLinkCloaker\Sources\Offer;
use AffLinkCloaker\Sources\Source;
use AffLinkCloaker\Sources\SourceRegistry;
use WP_Error;

final class Cloak {

	public static function active(): bool {
		return class_exists( Links::class ) && class_exists( Importer::class );
	}

	public static function sources(): SourceRegistry {
		return CloakerApp::instance()->sources;
	}

	public static function source( string $slug ): ?Source {
		return self::active() ? self::sources()->get( $slug ) : null;
	}

	/** Make (or reuse) a cloaked link for an affiliate URL. */
	public static function linkForUrl( string $url, string $name ): int|WP_Error {
		$offer = self::sources()->offerFromUrl( $url, $name );
		if ( is_wp_error( $offer ) ) {
			return $offer;
		}
		return self::linkForOffer( $offer, true );
	}

	/**
	 * Make (or reuse) the cloaked link for an offer.
	 *
	 * @param bool $custom_name The name was chosen here, so the cloaker's sync must keep it.
	 */
	public static function linkForOffer( Offer $offer, bool $custom_name = false ): int|WP_Error {
		$saved = Importer::save( $offer, array( 'custom_name' => $custom_name ) );
		return is_wp_error( $saved ) ? $saved : (int) $saved['post_id'];
	}

	/** Why a cloaked link no longer works, or "" if it's fine. */
	public static function problem( int $link_id ): string {
		$post = get_post( $link_id );
		if ( ! $post || Links::POST_TYPE !== $post->post_type ) {
			return __( 'The cloaked link was deleted.', 'where-to-buy-affiliate-tools' );
		}
		if ( 'publish' !== $post->post_status ) {
			return __( 'The cloaked link isn’t published.', 'where-to-buy-affiliate-tools' );
		}
		if ( Links::isDead( $link_id ) ) {
			$status = Links::meta( $link_id, 'request_status' );
			return '' !== $status && 'ACTIVE' !== $status
				/* translators: %s: affiliate status such as PAUSED or BANNED */
				? sprintf( __( 'The network says your status for this offer is %s, so it no longer pays.', 'where-to-buy-affiliate-tools' ), $status )
				: __( 'The offer has ended.', 'where-to-buy-affiliate-tools' );
		}
		return '';
	}

	public static function editUrl( int $link_id ): string {
		return (string) get_edit_post_link( $link_id, 'raw' );
	}

	public static function cloakedUrl( int $link_id ): string {
		return Links::cloakedUrl( $link_id );
	}

	public static function settingsUrl(): string {
		return admin_url( 'edit.php?post_type=' . Links::POST_TYPE . '&page=alc-settings' );
	}
}
