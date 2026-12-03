<?php
/**
 * Saves what the writer wrote to an item, for bulk writing (the editor button only fills the
 * form; you save it yourself).
 *
 * Bulk writing never replaces text you wrote: the short description and notes are filled only
 * when empty, social posts only when they aren't reviewed yet, and they're marked "Needs review".
 * A product image is set only when the item has no photo, and never from Amazon.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

use WhereToBuy\Social;

final class Apply {

	/**
	 * @param int                  $item_id Item.
	 * @param array<string, mixed> $result  From Writer::write().
	 * @return list<string> What changed, for the log.
	 */
	public static function toItem( int $item_id, array $result ): array {
		$post    = get_post( $item_id );
		$changed = array();
		if ( ! $post ) {
			return $changed;
		}

		$update = array( 'ID' => $item_id );
		if ( '' === trim( $post->post_excerpt ) && '' !== (string) $result['description'] ) {
			$update['post_excerpt'] = (string) $result['description'];
			$changed[]              = 'description';
		}
		if ( '' === trim( wp_strip_all_tags( $post->post_content ) ) && '' !== (string) $result['notes'] ) {
			$update['post_content'] = self::paragraphs( (string) $result['notes'] );
			$changed[]              = 'notes';
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}

		if ( ! Social::get( $item_id )['reviewed'] ) {
			Social::save(
				$item_id,
				array(
					'short'  => (string) $result['social_short'],
					'long'   => (string) $result['social_long'],
					'tags'   => (array) $result['hashtags'],
					'status' => Social::NEEDS_REVIEW,
				)
			);
			$changed[] = 'social';
		}
		update_post_meta( $item_id, Meta::AI_AT, time() );
		update_post_meta( $item_id, Meta::AI_SOURCE, ! empty( $result['read_page'] ) ? 'page' : 'item' );

		if ( '' !== (string) $result['image_url'] && ! has_post_thumbnail( $item_id ) ) {
			$image = self::setImage( $item_id, (string) $result['image_url'] );
			if ( ! is_wp_error( $image ) ) {
				$changed[] = 'image';
			}
		}
		return $changed;
	}

	/**
	 * Download an image into the Media Library and make it the item's photo.
	 *
	 * @param int    $item_id Item.
	 * @param string $url     Image address (https, not Amazon).
	 * @return int|\WP_Error Attachment ID.
	 */
	public static function setImage( int $item_id, string $url ): int|\WP_Error {
		if ( Writer::isAmazon( $url ) || ! str_starts_with( $url, 'https://' ) ) {
			return new \WP_Error( 'wtb_ai_image', __( 'That image can’t be used.', 'where-to-buy-affiliate-tools' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_sideload_image( $url, $item_id, get_the_title( $item_id ), 'id' );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( (int) $id, '_wp_attachment_image_alt', wp_strip_all_tags( get_the_title( $item_id ) ) );
		set_post_thumbnail( $item_id, (int) $id );
		return (int) $id;
	}

	/**
	 * Plain paragraphs (separated by blank lines) as HTML paragraphs.
	 *
	 * @param string $text Text.
	 */
	public static function paragraphs( string $text ): string {
		$parts = preg_split( "/\n\s*\n/", trim( $text ) ) ?: array();
		return implode( "\n\n", array_map( static fn ( string $p ): string => '<p>' . esc_html( trim( $p ) ) . '</p>', array_filter( array_map( 'trim', $parts ) ) ) );
	}
}
