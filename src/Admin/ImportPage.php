<?php
/**
 * Where to Buy → Import Offers: make items from your WarriorPlus offers (listed from the
 * WarriorPlus API through Affiliate Link Cloaker) or from pasted JVZoo links.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Admin;

use AffLinkCloaker\Importer;
use AffLinkCloaker\Sources\Offer;
use WhereToBuy\Items;
use WhereToBuyPro\Cloak;
use WhereToBuyPro\OfferImport;
use WhereToBuyPro\Settings;

final class ImportPage {

	public const SLUG = 'wtbp-import';

	private const RESULTS = 'wtbp_import_results_';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_post_wtbp_import', array( self::class, 'handle' ) );
	}

	/** Without a licence the page still shows, explaining how to unlock it. */
	public static function initLocked(): void {
		add_action(
			'admin_menu',
			static function (): void {
				add_submenu_page( 'edit.php?post_type=wtb_item', __( 'Import Offers', 'where-to-buy-pro' ), __( 'Import Offers', 'where-to-buy-pro' ), 'edit_posts', self::SLUG, array( self::class, 'renderLocked' ) );
			},
			20
		);
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'edit.php?post_type=wtb_item&page=' . self::SLUG ) );
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=wtb_item', __( 'Import Offers', 'where-to-buy-pro' ), __( 'Import Offers', 'where-to-buy-pro' ), 'edit_posts', self::SLUG, array( self::class, 'render' ) );
	}

	public static function renderLocked(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Import Offers', 'where-to-buy-pro' ) . '</h1>';
		LicencePage::lockedMessage();
		echo '</div>';
	}

	private static function tab(): string {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return 'jvzoo' === $tab ? 'jvzoo' : 'warriorplus';
	}

	public static function handle(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You can’t do that.', 'where-to-buy-pro' ), 403 );
		}
		check_admin_referer( 'wtbp_import' );

		$tab     = 'jvzoo' === ( $_POST['tab'] ?? '' ) ? 'jvzoo' : 'warriorplus';
		$status  = 'publish' === ( $_POST['status'] ?? '' ) && current_user_can( 'publish_posts' ) ? 'publish' : 'draft';
		$options = array(
			'status'   => $status,
			'category' => absint( $_POST['category'] ?? 0 ),
		);

		$offers = array();
		$errors = array();
		if ( 'warriorplus' === $tab ) {
			$keys   = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['offers'] ?? array() ) );
			$source = Cloak::source( 'warriorplus' );
			$all    = $source ? $source->listOffers() : array();
			if ( is_wp_error( $all ) ) {
				$errors[] = $all->get_error_message();
				$all      = array();
			}
			foreach ( $all as $offer ) {
				if ( in_array( $offer->key(), $keys, true ) ) {
					$offers[] = $offer;
				}
			}
		} else {
			$text = sanitize_textarea_field( wp_unslash( (string) ( $_POST['links'] ?? '' ) ) );
			foreach ( Importer::parsePasted( $text ) as $row ) {
				$offer = Cloak::sources()->offerFromUrl( $row['url'], $row['name'] );
				if ( is_wp_error( $offer ) ) {
					$errors[] = $row['url'] . ': ' . $offer->get_error_message();
				} elseif ( 'jvzoo' !== $offer->source && 'warriorplus' !== $offer->source ) {
					/* translators: %s: pasted URL */
					$errors[] = sprintf( __( '%s isn’t a JVZoo or WarriorPlus affiliate link.', 'where-to-buy-pro' ), $row['url'] );
				} else {
					$offers[] = $offer;
				}
			}
		}

		$results = array();
		foreach ( OfferImport::run( $offers, $options ) as $r ) {
			$results[] = array(
				'name'    => $r['offer']->name,
				'status'  => $r['status'],
				'item_id' => $r['item_id'],
				'error'   => $r['error'] ? $r['error']->get_error_message() : '',
			);
		}
		set_transient( self::RESULTS . get_current_user_id(), compact( 'results', 'errors' ), HOUR_IN_SECONDS );

		wp_safe_redirect( self::url( array( 'tab' => $tab, 'done' => 1 ) ) );
		exit;
	}

	public static function render(): void {
		$tab = self::tab();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Offers', 'where-to-buy-pro' ); ?></h1>
			<p><?php esc_html_e( 'Make a Where to Buy item for each offer you promote. Each item gets the offer’s cloaked link, so clicks are counted and the button hides itself if the offer stops paying.', 'where-to-buy-pro' ); ?></p>

			<?php self::results(); ?>

			<nav class="nav-tab-wrapper">
				<a href="<?php echo esc_url( self::url( array( 'tab' => 'warriorplus' ) ) ); ?>" class="nav-tab <?php echo 'warriorplus' === $tab ? 'nav-tab-active' : ''; ?>">WarriorPlus</a>
				<a href="<?php echo esc_url( self::url( array( 'tab' => 'jvzoo' ) ) ); ?>" class="nav-tab <?php echo 'jvzoo' === $tab ? 'nav-tab-active' : ''; ?>">JVZoo</a>
			</nav>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wtbp_import" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
				<?php wp_nonce_field( 'wtbp_import' ); ?>
				<?php
				$ready = 'warriorplus' === $tab ? self::warriorPlus() : self::jvzoo();
				if ( $ready ) {
					self::options();
					submit_button( __( 'Create items', 'where-to-buy-pro' ) );
				}
				?>
			</form>
		</div>
		<?php
	}

	/** @return bool Whether there's anything to submit. */
	private static function warriorPlus(): bool {
		$source = Cloak::source( 'warriorplus' );
		if ( ! $source || ! $source->canListOffers() ) {
			echo '<p>' . wp_kses_post( sprintf( /* translators: %s: settings URL */ __( 'Add your WarriorPlus API key in <a href="%s">Affiliate Links → Settings</a> first, then come back here.', 'where-to-buy-pro' ), esc_url( Cloak::settingsUrl() ) ) ) . '</p>';
			return false;
		}
		$fresh  = isset( $_GET['refresh'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$offers = $source->listOffers( $fresh );
		if ( is_wp_error( $offers ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $offers->get_error_message() ) . '</p></div>';
			return false;
		}
		$all = ! empty( $_GET['all'] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $all ) {
			$offers = array_values( array_filter( $offers, static fn ( Offer $o ): bool => $o->isPromotable() ) );
		}
		usort( $offers, static fn ( Offer $a, Offer $b ): int => strcasecmp( $a->name, $b->name ) );
		?>
		<p>
			<?php if ( $all ) : ?>
				<a href="<?php echo esc_url( self::url( array( 'tab' => 'warriorplus' ) ) ); ?>"><?php esc_html_e( 'Show approved offers only', 'where-to-buy-pro' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( self::url( array( 'tab' => 'warriorplus', 'all' => 1 ) ) ); ?>"><?php esc_html_e( 'Show all offers, including ones you’re not approved for', 'where-to-buy-pro' ); ?></a>
			<?php endif; ?>
			· <a href="<?php echo esc_url( self::url( array( 'tab' => 'warriorplus', 'refresh' => 1 ) + ( $all ? array( 'all' => 1 ) : array() ) ) ); ?>"><?php esc_html_e( 'Refresh from WarriorPlus', 'where-to-buy-pro' ); ?></a>
		</p>
		<?php
		if ( ! $offers ) {
			echo '<p>' . esc_html__( 'No offers to show.', 'where-to-buy-pro' ) . '</p>';
			return false;
		}
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<td class="check-column"><input type="checkbox" id="wtbp-all" aria-label="<?php esc_attr_e( 'Select all', 'where-to-buy-pro' ); ?>" onclick="document.querySelectorAll('.wtbp-offer').forEach(c=>{if(!c.disabled)c.checked=this.checked})" /></td>
					<th><?php esc_html_e( 'Offer', 'where-to-buy-pro' ); ?></th>
					<th><?php esc_html_e( 'Vendor', 'where-to-buy-pro' ); ?></th>
					<th><?php esc_html_e( 'Your status', 'where-to-buy-pro' ); ?></th>
					<th><?php esc_html_e( 'Item', 'where-to-buy-pro' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $offers as $offer ) : ?>
				<?php
				$item_id = self::existingItem( $offer );
				$can     = $offer->isPromotable() && ! $item_id;
				$id      = 'wtbp-offer-' . md5( $offer->key() );
				?>
				<tr>
					<th scope="row" class="check-column"><input type="checkbox" class="wtbp-offer" id="<?php echo esc_attr( $id ); ?>" name="offers[]" value="<?php echo esc_attr( $offer->key() ); ?>" <?php disabled( ! $can ); ?> /></th>
					<td><label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $offer->name ); ?></strong></label></td>
					<td><?php echo esc_html( $offer->vendor ); ?></td>
					<td><?php echo esc_html( '' !== $offer->requestStatus ? ucfirst( strtolower( $offer->requestStatus ) ) : '—' ); ?></td>
					<td>
						<?php if ( $item_id ) : ?>
							<a href="<?php echo esc_url( (string) get_edit_post_link( $item_id ) ); ?>"><?php echo esc_html( get_the_title( $item_id ) ); ?></a>
						<?php elseif ( ! $offer->isPromotable() ) : ?>
							<?php esc_html_e( 'Not approved yet', 'where-to-buy-pro' ); ?>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		return true;
	}

	private static function jvzoo(): bool {
		?>
		<p><?php esc_html_e( 'Paste your JVZoo affiliate links, one per line, as “Product name | link” or just the link (JVZoo product names are filled in for you). WarriorPlus links work here too.', 'where-to-buy-pro' ); ?></p>
		<p><label class="screen-reader-text" for="wtbp-links"><?php esc_html_e( 'Affiliate links', 'where-to-buy-pro' ); ?></label>
		<textarea id="wtbp-links" name="links" rows="8" class="large-text code" placeholder="https://www.jvzoo.com/c/12345/67890"></textarea></p>
		<?php
		return true;
	}

	private static function options(): void {
		$terms = get_terms(
			array(
				'taxonomy'   => Items::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$status = (string) Settings::get( 'import_status' );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="wtbp-category"><?php esc_html_e( 'Category', 'where-to-buy-pro' ); ?></label></th>
				<td>
					<select id="wtbp-category" name="category">
						<option value="0"><?php esc_html_e( '— none —', 'where-to-buy-pro' ); ?></option>
						<?php foreach ( is_array( $terms ) ? $terms : array() as $term ) : ?>
							<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'New items', 'where-to-buy-pro' ); ?></th>
				<td>
					<label><input type="radio" name="status" value="draft" <?php checked( 'draft', $status ); ?> /> <?php esc_html_e( 'Drafts', 'where-to-buy-pro' ); ?></label>
					&nbsp;
					<label><input type="radio" name="status" value="publish" <?php checked( 'publish', $status ); ?> /> <?php esc_html_e( 'Published', 'where-to-buy-pro' ); ?></label>
				</td>
			</tr>
		</table>
		<?php
	}

	/** The item made earlier for this offer's cloaked link, without creating anything. */
	private static function existingItem( Offer $offer ): int {
		$link_id = \AffLinkCloaker\Links::findExisting( $offer->source, $offer->offerId, $offer->affiliateUrl );
		return $link_id ? OfferImport::itemFor( $link_id ) : 0;
	}

	private static function results(): void {
		if ( empty( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$key  = self::RESULTS . get_current_user_id();
		$data = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $data ) ) {
			return;
		}
		$labels = array(
			'created' => __( 'Item created', 'where-to-buy-pro' ),
			'exists'  => __( 'Already had an item', 'where-to-buy-pro' ),
			'error'   => __( 'Not imported', 'where-to-buy-pro' ),
		);
		foreach ( $data['errors'] as $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
		if ( ! $data['results'] ) {
			if ( ! $data['errors'] ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nothing was selected.', 'where-to-buy-pro' ) . '</p></div>';
			}
			return;
		}
		echo '<div class="notice notice-success"><table class="widefat striped" style="margin:.75em 0"><tbody>';
		foreach ( $data['results'] as $r ) {
			echo '<tr><td>';
			if ( $r['item_id'] ) {
				echo '<a href="' . esc_url( (string) get_edit_post_link( (int) $r['item_id'] ) ) . '">' . esc_html( $r['name'] ) . '</a>';
			} else {
				echo esc_html( $r['name'] );
			}
			echo '</td><td>' . esc_html( $labels[ $r['status'] ] ?? $r['status'] ) . ( '' !== $r['error'] ? ': ' . esc_html( $r['error'] ) : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
