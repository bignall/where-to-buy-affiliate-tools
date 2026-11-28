<?php
/**
 * REST routes for the item editor: write with AI (returns text, saves nothing) and use the
 * suggested product image as the item's photo.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

use WhereToBuy\Items;

final class Rest {

	public const NS = 'wtbp/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		$item = array(
			'required'          => true,
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
		);
		$can  = static fn ( \WP_REST_Request $r ): bool => current_user_can( 'edit_post', (int) $r['item'] ) && Items::POST_TYPE === get_post_type( (int) $r['item'] );
		register_rest_route(
			self::NS,
			'/ai/write',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'write' ),
				'permission_callback' => $can,
				'args'                => array( 'item' => $item ),
			)
		);
		register_rest_route(
			self::NS,
			'/ai/image',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'image' ),
				'permission_callback' => static fn ( \WP_REST_Request $r ): bool => $can( $r ) && current_user_can( 'upload_files' ),
				'args'                => array(
					'item' => $item,
					'url'  => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	public static function write( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Writer::write( (int) $request['item'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		$result['notes_html'] = Apply::paragraphs( $result['notes'] );
		return rest_ensure_response( $result );
	}

	public static function image( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$item = (int) $request['item'];
		$id   = Apply::setImage( $item, (string) $request['url'] );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		return rest_ensure_response(
			array(
				'id'   => $id,
				'html' => _wp_post_thumbnail_html( $id, $item ),
			)
		);
	}
}
