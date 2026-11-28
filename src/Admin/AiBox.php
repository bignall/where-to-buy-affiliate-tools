<?php
/**
 * Write with AI in Where to Buy's Social posts box (through its wtb_social_box_top and
 * wtb_social_box_saved hooks), and the "Write with AI" bulk action and progress notice in the
 * Items list.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Admin;

use WhereToBuy\Items;
use WhereToBuyPro\Ai\Meta;
use WhereToBuyPro\Ai\Queue;
use WhereToBuyPro\Ai\Settings as AiSettings;
use WhereToBuyPro\App;
use WhereToBuyPro\Licence;

final class AiBox {

	private const BULK = 'wtbp_ai_write';

	public static function init(): void {
		add_action( 'wtb_social_box_top', array( self::class, 'render' ) );
		add_action( 'wtb_social_box_saved', array( self::class, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'bulk_actions-edit-' . Items::POST_TYPE, array( self::class, 'bulkActions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Items::POST_TYPE, array( self::class, 'handleBulk' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/** Without a licence: a short note in the box instead of the button. */
	public static function initLocked(): void {
		add_action(
			'wtb_social_box_top',
			static function (): void {
				echo '<p class="description">' . wp_kses_post(
					sprintf(
						/* translators: %s: licence page link. */
						__( 'Write with AI is part of Where to Buy Pro. <a href="%s">Activate your licence</a> to use it.', 'where-to-buy-pro' ),
						esc_url( Licence::url() )
					)
				) . '</p>';
			}
		);
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || Items::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'wtbp-ai-editor', App::url( 'assets/ai-editor.css' ), array(), App::version() );
		wp_enqueue_script( 'wtbp-ai-editor', App::url( 'assets/ai-editor.js' ), array( 'wp-api-fetch' ), App::version(), true );
		wp_localize_script(
			'wtbp-ai-editor',
			'wtbAi',
			array(
				'item' => (int) get_the_ID(),
				'ns'   => 'wtbp/v1',
				'text' => array(
					'working'   => __( 'Claude is reading and writing. This can take a minute or two…', 'where-to-buy-pro' ),
					'done'      => __( 'Done. Read it through, change anything that isn’t right, then save.', 'where-to-buy-pro' ),
					'readPage'  => __( 'Claude read the store page.', 'where-to-buy-pro' ),
					'fromItem'  => __( 'Written from the item’s own text.', 'where-to-buy-pro' ),
					'kept'      => __( 'Fields that already had text were kept. Tick “Replace what’s there” to rewrite them.', 'where-to-buy-pro' ),
					'failed'    => __( 'Writing failed:', 'where-to-buy-pro' ),
					'imageDone' => __( 'Photo set.', 'where-to-buy-pro' ),
					'saveFirst' => __( 'Save the item once (as a draft is fine) before writing with AI.', 'where-to-buy-pro' ),
				),
			)
		);
	}

	public static function render( \WP_Post $post ): void {
		$at     = (int) get_post_meta( $post->ID, Meta::AI_AT, true );
		$source = (string) get_post_meta( $post->ID, Meta::AI_SOURCE, true );
		?>
		<div class="wtb-ai">
			<?php if ( AiSettings::isConfigured() ) : ?>
				<p class="wtb-ai__bar">
					<button type="button" class="button button-secondary wtb-ai__write"><?php esc_html_e( 'Write with AI', 'where-to-buy-pro' ); ?></button>
					<span class="wtb-ai__opts">
						<label><input type="checkbox" class="wtb-ai__fill" value="description" checked /> <?php esc_html_e( 'Short description', 'where-to-buy-pro' ); ?></label>
						<label><input type="checkbox" class="wtb-ai__fill" value="notes" checked /> <?php esc_html_e( 'Longer notes', 'where-to-buy-pro' ); ?></label>
						<label><input type="checkbox" class="wtb-ai__fill" value="social" checked /> <?php esc_html_e( 'Social posts', 'where-to-buy-pro' ); ?></label>
						<label><input type="checkbox" class="wtb-ai__replace" /> <?php esc_html_e( 'Replace what’s there', 'where-to-buy-pro' ); ?></label>
					</span>
				</p>
				<p class="wtb-ai__page">
					<label for="wtb-read-page"><?php esc_html_e( 'Product page for AI (optional)', 'where-to-buy-pro' ); ?></label>
					<input type="url" id="wtb-read-page" name="wtb_social[read_page]" class="large-text" placeholder="https://" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, Meta::READ_PAGE, true ) ); ?>" />
					<span class="description"><?php esc_html_e( 'The product’s own sales page, for Claude to read. Only needed when the store link goes through a page Claude can’t get past (WarriorPlus does this). Save the item after changing it.', 'where-to-buy-pro' ); ?></span>
				</p>
				<p class="wtb-ai__status" role="status" aria-live="polite"></p>
				<div class="wtb-ai__image" hidden>
					<img alt="" />
					<p><button type="button" class="button wtb-ai__use-image"><?php esc_html_e( 'Use as the item’s photo', 'where-to-buy-pro' ); ?></button>
					<span class="description"><?php esc_html_e( 'Product image from the sales page. Only use images the seller lets affiliates use.', 'where-to-buy-pro' ); ?></span></p>
				</div>
				<?php if ( $at ) : ?>
					<p class="description">
					<?php
					printf(
						/* translators: 1: date, 2: where the text came from. */
						esc_html__( 'Last written with AI on %1$s (%2$s).', 'where-to-buy-pro' ),
						esc_html( wp_date( (string) get_option( 'date_format' ), $at ) ),
						'page' === $source ? esc_html__( 'read the store page', 'where-to-buy-pro' ) : esc_html__( 'from the item’s own text', 'where-to-buy-pro' )
					);
					?>
					</p>
				<?php endif; ?>
			<?php else : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the AI Writing settings. */
						wp_kses_post( __( 'Add an Anthropic API key under <a href="%s">AI Writing</a> to write these with AI.', 'where-to-buy-pro' ) ),
						esc_url( AiSettingsPage::url() )
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Save the product page and, when the AI button filled the form, when it was written.
	 *
	 * @param int                  $post_id Item.
	 * @param array<string, mixed> $raw     Submitted wtb_social fields.
	 */
	public static function save( int $post_id, array $raw ): void {
		if ( array_key_exists( 'read_page', $raw ) ) {
			$page = esc_url_raw( trim( (string) $raw['read_page'] ), array( 'http', 'https' ) );
			if ( '' !== $page ) {
				update_post_meta( $post_id, Meta::READ_PAGE, $page );
			} else {
				delete_post_meta( $post_id, Meta::READ_PAGE );
			}
		}
		if ( ! empty( $raw['ai_at'] ) ) {
			update_post_meta( $post_id, Meta::AI_AT, time() );
			update_post_meta( $post_id, Meta::AI_SOURCE, 'page' === ( $raw['ai_source'] ?? '' ) ? 'page' : 'item' );
		}
	}

	/** @param array<string, string> $actions */
	public static function bulkActions( array $actions ): array {
		if ( AiSettings::isConfigured() ) {
			$actions[ self::BULK ] = __( 'Write with AI', 'where-to-buy-pro' );
		}
		return $actions;
	}

	/**
	 * @param string    $redirect Where to go after.
	 * @param string    $action   Bulk action.
	 * @param list<int> $ids      Chosen items.
	 */
	public static function handleBulk( string $redirect, string $action, array $ids ): string {
		if ( self::BULK !== $action || ! current_user_can( 'edit_posts' ) ) {
			return $redirect;
		}
		$ids = array_values( array_filter( array_map( 'intval', $ids ), static fn ( int $id ): bool => current_user_can( 'edit_post', $id ) ) );
		Queue::add( $ids );
		return add_query_arg( 'wtbp_ai_queued', count( $ids ), $redirect );
	}

	/** On the Items list: how bulk writing is going. */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . Items::POST_TYPE !== $screen->id ) {
			return;
		}
		$pending = count( Queue::pending() );
		$status  = Queue::status();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$queued = isset( $_GET['wtbp_ai_queued'] ) ? absint( $_GET['wtbp_ai_queued'] ) : 0;
		if ( $queued ) {
			/* translators: %d: number of items. */
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( sprintf( _n( '%d item is queued for writing with AI. They’re written one at a time in the background and marked “Needs review”.', '%d items are queued for writing with AI. They’re written one at a time in the background and marked “Needs review”.', $queued, 'where-to-buy-pro' ), $queued ) ) . '</p></div>';
		} elseif ( $pending ) {
			/* translators: 1: items left, 2: items done. */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Writing with AI: %1$d left, %2$d done. Reload to see progress.', 'where-to-buy-pro' ), $pending, $status['done'] ) ) . '</p></div>';
		}
		if ( $status['failed'] && ! $pending ) {
			/* translators: 1: number of failed items, 2: the last error. */
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( __( 'Writing with AI failed for %1$d item(s). Last error: %2$s', 'where-to-buy-pro' ), $status['failed'], $status['error'] ) ) . '</p></div>';
			// Shown once.
			update_option(
				Queue::STATUS,
				array_merge(
					$status,
					array(
						'failed' => 0,
						'error'  => '',
					)
				),
				false
			);
		}
	}
}
