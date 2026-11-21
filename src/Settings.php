<?php
/**
 * Pro settings (option wtbp_settings).
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

final class Settings {

	public const OPTION = 'wtbp_settings';
	public const GROUP  = 'wtbp-settings';

	/** @return array<string, mixed> Defaults. Untranslated: they run when the file loads. */
	public static function defaults(): array {
		return array(
			'import_status'   => 'draft', // New items from Import offers: draft or publish.
			'cloak_amazon'    => 0,       // Offer "Cloak this link" for Amazon (its rules discourage hiding Amazon links).
			'dead_link_email' => 1,       // Weekly email about links that stopped paying.
			'email_to'        => '',      // "" = the site's admin email.
		);
	}

	/** @return array<string, mixed> */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
	}

	public static function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * @param mixed $input Raw form values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$email = sanitize_email( (string) ( $input['email_to'] ?? '' ) );
		return array(
			'import_status'   => 'publish' === ( $input['import_status'] ?? '' ) ? 'publish' : 'draft',
			'cloak_amazon'    => empty( $input['cloak_amazon'] ) ? 0 : 1,
			'dead_link_email' => empty( $input['dead_link_email'] ) ? 0 : 1,
			'email_to'        => is_email( $email ) ? $email : '',
		);
	}

	/** Where the weekly email goes. */
	public static function emailTo(): string {
		$to = (string) self::get( 'email_to' );
		return '' !== $to ? $to : (string) get_option( 'admin_email' );
	}
}
