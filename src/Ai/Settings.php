<?php
/**
 * AI writing settings, in their own option (wtbp_ai) so saving them never touches the other pages.
 *
 * The API key can live in wp-config.php instead: define( 'WTBP_ANTHROPIC_API_KEY', 'sk-ant-...' );
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

use WhereToBuyPro\Vendor\Bignall\WPFoundation\Settings\Settings as Store;

final class Settings {

	public const OPTION = 'wtbp_ai';

	public const MODELS = array( 'claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5' );

	public const EFFORTS = array( 'low', 'medium', 'high' );

	/** Default voice. Plain strings: this runs before translations load. */
	public const DEFAULT_VOICE = "Write in the first person, as the site owner, in a warm, plain and honest voice.\nI recommend things I use, things I've made, and things I haven't used myself but would be willing to use. Only say I use or own something when the item's own notes say so; otherwise describe what it is, who it's for and why it looks like a good fit.\nShort sentences. No hype, no exclamation marks, no \"game-changer\", no fake urgency.";

	private static ?Store $store = null;

	public static function store(): Store {
		if ( null === self::$store ) {
			self::$store = new Store( self::OPTION, self::defaults(), array( self::class, 'sanitize' ) );
		}
		return self::$store;
	}

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'api_key'     => '',
			'model'       => 'claude-opus-5-5',
			'effort'      => 'medium',
			'voice'       => self::DEFAULT_VOICE,
			'fetch_pages' => 1,
			'auto_image'  => 1,
		);
	}

	public static function get( string $key ): mixed {
		return self::store()->get( $key );
	}

	/**
	 * @param array<string, mixed> $input   Submitted values.
	 * @param Store                $current Current settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, Store $current ): array {
		$model  = (string) ( $input['model'] ?? '' );
		$effort = (string) ( $input['effort'] ?? '' );
		$voice  = trim( sanitize_textarea_field( (string) ( $input['voice'] ?? '' ) ) );
		return array(
			'api_key'     => $current->secret( $input, 'api_key' ),
			'model'       => in_array( $model, self::MODELS, true ) ? $model : 'claude-opus-5-5',
			'effort'      => in_array( $effort, self::EFFORTS, true ) ? $effort : 'medium',
			'voice'       => '' !== $voice ? $voice : self::DEFAULT_VOICE,
			'fetch_pages' => empty( $input['fetch_pages'] ) ? 0 : 1,
			'auto_image'  => empty( $input['auto_image'] ) ? 0 : 1,
		);
	}

	public static function apiKey(): string {
		if ( self::keyFromConstant() ) {
			return (string) WTBP_ANTHROPIC_API_KEY; // @phpstan-ignore constant.notFound
		}
		return (string) self::get( 'api_key' );
	}

	public static function keyFromConstant(): bool {
		return defined( 'WTBP_ANTHROPIC_API_KEY' ) && is_string( WTBP_ANTHROPIC_API_KEY ) && '' !== WTBP_ANTHROPIC_API_KEY;
	}

	public static function isConfigured(): bool {
		return '' !== self::apiKey();
	}
}
