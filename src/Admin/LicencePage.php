<?php
/**
 * Where to Buy → Pro licence. Before a licence is activated Freemius shows its activation
 * screen here; afterwards this page shows the licence status and links to manage it.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Admin;

use WhereToBuyPro\Licence;

final class LicencePage {

	public static function init(): void {
		if ( Licence::configured() ) {
			add_action( 'admin_menu', array( self::class, 'menu' ), 22 );
		}
	}

	public static function menu(): void {
		add_submenu_page( 'edit.php?post_type=wtb_item', __( 'Where to Buy Pro licence', 'where-to-buy-pro' ), __( 'Pro licence', 'where-to-buy-pro' ), 'manage_options', Licence::PAGE, array( self::class, 'render' ) );
	}

	public static function render(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Where to Buy Pro licence', 'where-to-buy-pro' ); ?></h1>
			<?php if ( Licence::active() ) : ?>
				<p><?php esc_html_e( 'Your licence is active.', 'where-to-buy-pro' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( ImportPage::url() ); ?>"><?php esc_html_e( 'Import offers', 'where-to-buy-pro' ); ?></a>
					<a class="button" href="<?php echo esc_url( Licence::url() ); ?>"><?php esc_html_e( 'Manage licence', 'where-to-buy-pro' ); ?></a>
				</p>
			<?php else : ?>
				<?php self::lockedMessage(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Shown wherever a Pro screen needs a licence. */
	public static function lockedMessage(): void {
		?>
		<p><?php esc_html_e( 'There’s no active Where to Buy Pro licence on this site. Items and cloaked links you’ve already made keep working.', 'where-to-buy-pro' ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( Licence::url() ); ?>"><?php esc_html_e( 'Activate a licence', 'where-to-buy-pro' ); ?></a>
			<a class="button" href="<?php echo esc_url( Licence::buyUrl() ); ?>"><?php esc_html_e( 'Buy a licence', 'where-to-buy-pro' ); ?></a>
		</p>
		<?php
	}
}
