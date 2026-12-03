<?php
/**
 * Where to Buy → AI Writing: the Anthropic API key, model, effort and voice, and recent runs.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Admin;

use WhereToBuyPro\Ai\Settings;
use WhereToBuyPro\Ai\Writer;
use WhereToBuy\Items;
use WhereToBuyPro\Vendor\Bignall\WPFoundation\Plugin;
use WhereToBuyPro\Vendor\Bignall\WPFoundation\Settings\Fields;
use WhereToBuyPro\Vendor\Bignall\WPFoundation\Settings\SettingsPage as Page;

final class AiSettingsPage {

	public const SLUG = 'wtbp-ai';

	public static function init( Plugin $plugin ): void {
		$plugin->settingsPage( self::page() );
	}

	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . Items::POST_TYPE . '&page=' . self::SLUG );
	}

	public static function page(): Page {
		return ( new Page( Settings::store(), self::SLUG, __( 'AI Writing', 'where-to-buy-affiliate-tools' ) ) )
			->parent( 'edit.php?post_type=' . Items::POST_TYPE, __( 'AI Writing', 'where-to-buy-affiliate-tools' ) )
			->tab( 'wtb-ai-main', __( 'AI Writing', 'where-to-buy-affiliate-tools' ), array( self::class, 'rows' ), __( 'Write descriptions and social posts with Claude', 'where-to-buy-affiliate-tools' ) );
	}

	public static function rows( Fields $f ): void {
		$f->html(
			'',
			static function (): void {
				echo '<p>' . esc_html__( 'On each item, “Write with AI” fills in the short description, longer notes and social posts. Claude starts from what the item already says and reads the store or sales page when that isn’t enough. It writes in its own words, without prices or ratings. The editor button only fills the form: nothing is kept until you save. “Write with AI” in the Items list’s bulk actions writes several items in the background and marks them “Needs review”.', 'where-to-buy-affiliate-tools' ) . '</p>';
				echo '<p class="description">' . wp_kses_post(
					sprintf(
						/* translators: %s: Anthropic link. */
						__( 'This sends the item’s title, text and store links to Anthropic’s API, and Claude may visit the store page. See <a href="%s">Anthropic’s privacy policy</a>. Each item costs a few cents at most.', 'where-to-buy-affiliate-tools' ),
						'https://www.anthropic.com/legal/privacy'
					)
				) . '</p>';
			}
		);
		if ( Settings::keyFromConstant() ) {
			$f->html(
				__( 'Anthropic API key', 'where-to-buy-affiliate-tools' ),
				static function (): void {
					echo '<p>' . wp_kses_post( __( 'Set in <code>wp-config.php</code> (<code>WTBP_ANTHROPIC_API_KEY</code>).', 'where-to-buy-affiliate-tools' ) ) . '</p>';
				}
			);
		} else {
			$f->secret(
				'api_key',
				__( 'Anthropic API key', 'where-to-buy-affiliate-tools' ),
				wp_kses_post(
					sprintf(
						/* translators: %s: link to the Anthropic console. */
						__( 'Create one at <a href="%s" target="_blank" rel="noopener">platform.claude.com</a>. Or keep it out of the database with <code>define( \'WTBP_ANTHROPIC_API_KEY\', \'sk-ant-…\' );</code> in wp-config.php.', 'where-to-buy-affiliate-tools' ),
						'https://platform.claude.com/settings/keys'
					)
				),
				placeholder: 'sk-ant-…'
			);
		}
		$f->select(
			'model',
			__( 'Model', 'where-to-buy-affiliate-tools' ),
			array(
				'claude-opus-5-5'   => __( 'Claude Opus 5.5 (best writing)', 'where-to-buy-affiliate-tools' ),
				'claude-sonnet-5-5' => __( 'Claude Sonnet 5.5 (cheaper)', 'where-to-buy-affiliate-tools' ),
				'claude-haiku-5-5'  => __( 'Claude Haiku 5.5 (cheapest)', 'where-to-buy-affiliate-tools' ),
			)
		);
		$f->select(
			'effort',
			__( 'Effort', 'where-to-buy-affiliate-tools' ),
			array(
				'low'    => __( 'Low (fastest)', 'where-to-buy-affiliate-tools' ),
				'medium' => __( 'Medium', 'where-to-buy-affiliate-tools' ),
				'high'   => __( 'High (most careful)', 'where-to-buy-affiliate-tools' ),
			),
			esc_html__( 'How much Claude thinks before writing. Medium suits most items.', 'where-to-buy-affiliate-tools' )
		);
		$f->textarea( 'voice', __( 'Voice', 'where-to-buy-affiliate-tools' ), esc_html__( 'How the writing should sound, and anything Claude should always or never do.', 'where-to-buy-affiliate-tools' ), rows: 6 );
		$f->checkbox( 'fetch_pages', __( 'Store pages', 'where-to-buy-affiliate-tools' ), __( 'Let Claude read the store or sales page when the item says too little', 'where-to-buy-affiliate-tools' ), esc_html__( 'Amazon often blocks this; Claude then works from the item’s own text.', 'where-to-buy-affiliate-tools' ) );
		$f->checkbox( 'auto_image', __( 'Product images', 'where-to-buy-affiliate-tools' ), __( 'Suggest the product image from the sales page for items without a photo', 'where-to-buy-affiliate-tools' ), esc_html__( 'Never from Amazon. Bulk writing sets it as the item’s photo; in the editor you choose.', 'where-to-buy-affiliate-tools' ) );
		$f->html( __( 'Recent runs', 'where-to-buy-affiliate-tools' ), array( self::class, 'history' ) );
	}

	public static function history(): void {
		$runs = Writer::history();
		if ( ! $runs ) {
			echo '<p class="description">' . esc_html__( 'Nothing written yet.', 'where-to-buy-affiliate-tools' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped" style="max-width:52rem"><tbody>';
		foreach ( array_slice( $runs, 0, 10 ) as $run ) {
			$title = get_the_title( (int) $run['item'] );
			printf(
				'<tr><td>%1$s</td><td><a href="%2$s">%3$s</a></td><td>%4$s</td><td>%5$s</td></tr>',
				esc_html( wp_date( 'M j, g:i a', (int) $run['time'] ) ),
				esc_url( (string) get_edit_post_link( (int) $run['item'] ) ),
				esc_html( '' !== $title ? $title : '#' . (int) $run['item'] ),
				$run['ok'] ? '<span class="wtb-status wtb-status--ok">' . esc_html__( 'Written', 'where-to-buy-affiliate-tools' ) . '</span>' : '<span class="wtb-status wtb-status--bad">' . esc_html__( 'Failed', 'where-to-buy-affiliate-tools' ) . '</span>',
				esc_html( (string) $run['detail'] )
			);
		}
		echo '</tbody></table>';
	}
}
