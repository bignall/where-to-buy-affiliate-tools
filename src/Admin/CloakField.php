<?php
/**
 * "Cloak this link" under each pasted store link in the item editor. When ticked, saving the
 * item makes (or reuses) an Offer Link Cloaker link for the URL and points the store at it,
 * so its clicks are counted. Stores already on a cloaked link show their clicks instead.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Admin;

use WhereToBuy\Items;
use WhereToBuyPro\Cloak;
use WhereToBuyPro\Settings;
use WhereToBuyPro\Stats;

final class CloakField {

	private const NOTICE = 'wtbp_cloak_errors_';

	public static function init(): void {
		add_action( 'where_to_buy_item_link_fields', array( self::class, 'field' ), 10, 3 );
		add_action( 'where_to_buy_item_links_saved', array( self::class, 'save' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/** Whether "Cloak this link" is offered for a store. */
	public static function allowed( array $store ): bool {
		if ( Settings::get( 'cloak_amazon' ) ) {
			return true;
		}
		$amazon = 'amazon' === (string) $store['id'];
		foreach ( preg_split( '/[\s,]+/', strtolower( (string) $store['domains'] ) ) ?: array() as $domain ) {
			$amazon = $amazon || (bool) preg_match( '/(^|\.)(amazon\.[a-z.]+|amzn\.(to|com)|a\.co)$/', $domain );
		}
		return ! $amazon;
	}

	/**
	 * @param array<string, string|int>    $store Store.
	 * @param array{url: string, alc: int} $entry Saved link.
	 */
	public static function field( array $store, array $entry, \WP_Post $post ): void {
		$id = (string) $store['id'];
		if ( $entry['alc'] > 0 ) {
			$counts = Stats::forItem( $post->ID )[ $id ] ?? null;
			echo '<span class="description" style="display:block;margin-top:4px">';
			if ( null !== $counts ) {
				echo esc_html(
					sprintf(
						/* translators: 1: clicks in 7 days, 2: clicks in 30 days, 3: all-time clicks */
						__( 'Clicks: %1$d this week, %2$d in 30 days, %3$d in all.', 'where-to-buy-affiliate-tools' ),
						$counts['d7'],
						$counts['d30'],
						$counts['total']
					)
				) . ' ';
			}
			$edit = Cloak::editUrl( $entry['alc'] );
			if ( '' !== $edit ) {
				echo '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit cloaked link', 'where-to-buy-affiliate-tools' ) . '</a>';
			}
			echo '</span>';
			return;
		}
		if ( ! self::allowed( $store ) ) {
			return;
		}
		$name = 'wtb_links[' . $id . '][wtbp_cloak]';
		?>
		<label style="display:block;margin-top:4px">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" />
			<?php esc_html_e( 'Cloak this link (makes a /go/ link that counts clicks)', 'where-to-buy-affiliate-tools' ); ?>
		</label>
		<?php
	}

	/**
	 * @param array<string, array{url: string, alc: int}> $links Saved links.
	 * @param array<string, mixed>                         $raw   Submitted rows.
	 */
	public static function save( int $post_id, array $links, array $raw ): void {
		$changed = false;
		$errors  = array();
		$title   = get_the_title( $post_id );

		foreach ( $links as $store_id => $entry ) {
			$row = is_array( $raw[ $store_id ] ?? null ) ? $raw[ $store_id ] : array();
			if ( empty( $row['wtbp_cloak'] ) || $entry['alc'] > 0 || '' === $entry['url'] ) {
				continue;
			}
			$store = \WhereToBuy\Stores::find( (string) $store_id );
			if ( null === $store || ! self::allowed( $store ) ) {
				continue;
			}
			if ( ! Items::isUrl( $entry['url'] ) || ! Items::hostAllowed( $store, $entry['url'] ) ) {
				/* translators: %s: store name */
				$errors[] = sprintf( __( 'The %s link wasn’t cloaked because it isn’t a working link for that store yet. Fix it and try again.', 'where-to-buy-affiliate-tools' ), (string) $store['name'] );
				continue;
			}
			$link_id = Cloak::linkForUrl( Items::withTag( $store, $entry['url'] ), trim( $title . ' – ' . $store['name'] ) );
			if ( is_wp_error( $link_id ) ) {
				$errors[] = (string) $store['name'] . ': ' . $link_id->get_error_message();
				continue;
			}
			$links[ $store_id ]['alc'] = $link_id;
			$changed                   = true;
		}

		if ( $changed ) {
			Items::saveLinks( $post_id, $links );
		}
		if ( $errors ) {
			set_transient( self::NOTICE . get_current_user_id(), $errors, 5 * MINUTE_IN_SECONDS );
		}
	}

	public static function notices(): void {
		$key    = self::NOTICE . get_current_user_id();
		$errors = get_transient( $key );
		if ( ! is_array( $errors ) || ! $errors ) {
			return;
		}
		delete_transient( $key );
		foreach ( $errors as $error ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( (string) $error ) . '</p></div>';
		}
	}
}
