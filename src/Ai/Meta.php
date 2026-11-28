<?php
/**
 * Item meta Write with AI keeps. The keys start with _wtb_ (not _wtbp_) so they match what
 * Where to Buy 0.12.0's preview of this feature saved.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

use WhereToBuy\Items;

final class Meta {

	/** When the AI last wrote for this item (Unix time), and whether it read the store page. */
	public const AI_AT     = '_wtb_ai_at';
	public const AI_SOURCE = '_wtb_ai_source';

	/** The product's own page for the AI to read, when store links redirect through a bot check. */
	public const READ_PAGE = '_wtb_read_page';

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	public static function register(): void {
		$auth = static fn ( $allowed, $key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id );
		foreach ( array( self::AI_SOURCE => 'string', self::READ_PAGE => 'string', self::AI_AT => 'integer' ) as $key => $type ) {
			register_post_meta(
				Items::POST_TYPE,
				$key,
				array(
					'type'          => $type,
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => $auth,
				)
			);
		}
	}
}
