<?php
/**
 * REST routes for the Where to Buy browser extension. It signs in with an Application Password.
 *
 *   GET  wtbp/v1/extractor/setup          Site name, stores, categories and image roles.
 *   GET  wtbp/v1/extractor/links?search=  Cloaked links to choose from.
 *   GET  wtbp/v1/extractor/items?search=  Items to choose from, for updating one.
 *   POST wtbp/v1/extractor/items          Make an item (see Extractor::create()).
 *   GET  wtbp/v1/extractor/items/<id>     One item, as the extension shows it.
 *   POST wtbp/v1/extractor/items/<id>     Change an item (see Extractor::update()).
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuy\Items;

final class ExtractorRest {

	public const NS = 'wtbp/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/** Whether the user may make items. */
	public static function canEdit(): bool {
		$type = get_post_type_object( Items::POST_TYPE );
		return null !== $type && current_user_can( $type->cap->edit_posts );
	}

	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/extractor/setup',
			array(
				'methods'             => 'GET',
				'callback'            => static fn () => rest_ensure_response( Extractor::setup() ),
				'permission_callback' => array( self::class, 'canEdit' ),
			)
		);
		register_rest_route(
			self::NS,
			'/extractor/links',
			array(
				'methods'             => 'GET',
				'callback'            => static fn ( \WP_REST_Request $r ) => rest_ensure_response( Extractor::links( (string) $r['search'] ) ),
				'permission_callback' => array( self::class, 'canEdit' ),
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/extractor/items',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static fn ( \WP_REST_Request $r ) => rest_ensure_response( Extractor::search( (string) $r['search'] ) ),
					'permission_callback' => array( self::class, 'canEdit' ),
					'args'                => array(
						'search' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create' ),
					'permission_callback' => array( self::class, 'canEdit' ),
				),
			)
		);
		$can_item = static fn ( \WP_REST_Request $r ): bool => Extractor::canEditItem( (int) $r['id'] );
		register_rest_route(
			self::NS,
			'/extractor/items/(?P<id>\\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static fn ( \WP_REST_Request $r ) => rest_ensure_response( Extractor::load( (int) $r['id'] ) ),
					'permission_callback' => $can_item,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'update' ),
					'permission_callback' => $can_item,
				),
			)
		);
	}

	public static function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$data = $request->get_json_params();
		$made = Extractor::create( is_array( $data ) ? $data : array() );
		return is_wp_error( $made ) ? $made : new \WP_REST_Response( $made, 201 );
	}

	public static function update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$data  = $request->get_json_params();
		$saved = Extractor::update( (int) $request['id'], is_array( $data ) ? $data : array() );
		return is_wp_error( $saved ) ? $saved : rest_ensure_response( $saved );
	}
}
