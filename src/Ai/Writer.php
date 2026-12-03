<?php
/**
 * Writes an item's short description, longer notes and social posts with Claude.
 *
 * Claude starts from what the item already says (title, short description, notes, categories,
 * stores). When that isn't enough to say what the product is and who it's for, it reads the
 * store or sales page with the web fetch tool. Wording is original: no copied text, prices,
 * ratings or review counts (Amazon's rules), and no claims that the owner uses something unless
 * the item's notes say so.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

use WhereToBuy\Cloaker;
use WhereToBuy\Items;
use WhereToBuy\Social;
use WhereToBuy\Stores;

final class Writer {

	public const LOG       = 'wtbp_ai_log';
	private const LOG_SIZE = 30;

	/** Server-side tool loops can pause; resume at most this many times. */
	private const MAX_CONTINUATIONS = 3;

	/**
	 * Write for an item. Nothing is saved: the caller decides what to keep.
	 *
	 * @param int $item_id Item.
	 * @return array{description: string, notes: string, social_short: string, social_long: string, hashtags: list<string>, image_url: string, read_page: bool, comment: string, model: string}|\WP_Error
	 */
	public static function write( int $item_id ): array|\WP_Error {
		$post = get_post( $item_id );
		if ( ! $post || Items::POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'wtb_ai_item', __( 'That item doesn’t exist.', 'where-to-buy-affiliate-tools' ) );
		}
		if ( ! Settings::isConfigured() ) {
			return new \WP_Error( 'wtb_ai_no_key', __( 'Add an Anthropic API key under Where to Buy → AI Writing first.', 'where-to-buy-affiliate-tools' ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- reading a page and writing can take a minute or two.
		}

		$facts    = self::facts( $post );
		$model    = (string) Settings::get( 'model' );
		$tools    = array();
		$pages    = array_values( array_filter( array_column( $facts['stores'], 'page' ) ) );
		if ( Settings::get( 'fetch_pages' ) && $pages ) {
			$tools[] = array(
				'type'               => 'web_fetch_20260209',
				'name'               => 'web_fetch',
				'max_uses'           => 3,
				'max_content_tokens' => 30000,
			);
		}
		$messages = array(
			array(
				'role'    => 'user',
				'content' => self::userPrompt( $facts, (bool) $tools ),
			),
		);

		try {
			$turns = 0;
			do {
				$args = array(
					'model'         => $model,
					'max_tokens'    => 16000,
					'system'        => self::systemPrompt(),
					'messages'      => $messages,
					'output_config' => array(
						'effort' => (string) Settings::get( 'effort' ),
						'format' => array(
							'type'   => 'json_schema',
							'schema' => self::schema(),
						),
					),
				);
				// Server-side fallbacks retry a declined request on another model. Haiku has none.
				if ( 'claude-haiku-5-5' !== $model ) {
					$args['fallbacks'] = 'default';
				}
				if ( $tools ) {
					$args['tools'] = $tools;
				}
				$message = Api::messages( $args, array( 'server-side-fallback-2026-07-01' ), 2 );
				if ( 'pause_turn' !== ( $message['stop_reason'] ?? '' ) ) {
					break;
				}
				// The server paused a long tool loop: send the turn back and it carries on.
				$messages = array(
					$messages[0],
					array(
						'role'    => 'assistant',
						'content' => self::resendable( (array) ( $message['content'] ?? array() ) ),
					),
				);
			} while ( ++$turns <= self::MAX_CONTINUATIONS );
		} catch ( ApiException $e ) {
			return self::fail( $item_id, self::apiError( $e ) );
		} catch ( \Throwable $e ) {
			/* translators: %s: error message. */
			return self::fail( $item_id, new \WP_Error( 'wtb_ai_error', sprintf( __( 'Writing failed: %s', 'where-to-buy-affiliate-tools' ), $e->getMessage() ) ) );
		}

		$stop = (string) ( $message['stop_reason'] ?? '' );
		if ( 'refusal' === $stop ) {
			return self::fail( $item_id, new \WP_Error( 'wtb_ai_refusal', __( 'Claude declined to write about this item.', 'where-to-buy-affiliate-tools' ) ) );
		}

		$json      = '';
		$used      = $model;
		$read_page = false;
		foreach ( (array) ( $message['content'] ?? array() ) as $block ) {
			$type = is_array( $block ) ? (string) ( $block['type'] ?? '' ) : '';
			if ( 'text' === $type ) {
				$json .= (string) ( $block['text'] ?? '' );
			} elseif ( 'fallback' === $type ) {
				$used = (string) ( $block['to']['model'] ?? $used );
			} elseif ( 'web_fetch_tool_result' === $type ) {
				$read_page = true;
			}
		}
		// After a pause the final turn holds only the answer; tool results came in earlier turns.
		$read_page = $read_page || $turns > 0;
		$data      = json_decode( $json, true );
		if ( ! is_array( $data ) || ! isset( $data['social_short'] ) ) {
			$why = 'max_tokens' === $stop ? __( 'The answer was cut off.', 'where-to-buy-affiliate-tools' ) : __( 'The answer wasn’t in the expected format.', 'where-to-buy-affiliate-tools' );
			/* translators: %s: reason. */
			return self::fail( $item_id, new \WP_Error( 'wtb_ai_format', sprintf( __( 'Writing failed: %s', 'where-to-buy-affiliate-tools' ), $why ) ) );
		}

		$image = esc_url_raw( trim( (string) ( $data['image_url'] ?? '' ) ), array( 'https' ) );
		if ( '' !== $image && ( ! Settings::get( 'auto_image' ) || self::isAmazon( $image ) || ! Items::isUrl( $image ) ) ) {
			$image = '';
		}
		$result = array(
			'description'  => trim( sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ) ),
			'notes'        => trim( sanitize_textarea_field( (string) ( $data['notes'] ?? '' ) ) ),
			'social_short' => trim( sanitize_textarea_field( (string) $data['social_short'] ) ),
			'social_long'  => trim( sanitize_textarea_field( (string) ( $data['social_long'] ?? '' ) ) ),
			'hashtags'     => Social::parseTags( implode( ' ', array_map( 'strval', (array) ( $data['hashtags'] ?? array() ) ) ) ),
			'image_url'    => $image,
			'read_page'    => $read_page,
			'comment'      => trim( sanitize_textarea_field( (string) ( $data['comment'] ?? '' ) ) ),
			'model'        => $used,
		);
		self::log( $item_id, true, $result['read_page'] ? __( 'Read the store page', 'where-to-buy-affiliate-tools' ) : __( 'From the item’s own text', 'where-to-buy-affiliate-tools' ), $used );
		return $result;
	}

	/**
	 * Content blocks ready to send back. Decoding turned empty JSON objects (a tool's "input": {})
	 * into empty arrays, which the API would refuse.
	 *
	 * @param array<int|string, mixed> $content Content blocks from a response.
	 * @return list<mixed>
	 */
	private static function resendable( array $content ): array {
		return array_map(
			static function ( $block ) {
				if ( is_array( $block ) && array_key_exists( 'input', $block ) && array() === $block['input'] ) {
					$block['input'] = new \stdClass();
				}
				return $block;
			},
			array_values( $content )
		);
	}

	/**
	 * A failed API call, in words for the site owner.
	 *
	 * @param ApiException $e Failure.
	 */
	private static function apiError( ApiException $e ): \WP_Error {
		if ( 0 === $e->status ) {
			/* translators: %s: error message. */
			return new \WP_Error( 'wtb_ai_connect', sprintf( __( 'Couldn’t reach the Anthropic API: %s', 'where-to-buy-affiliate-tools' ), $e->getMessage() ) );
		}
		if ( 401 === $e->status || 403 === $e->status ) {
			return new \WP_Error( 'wtb_ai_auth', __( 'The Anthropic API key was refused. Check it under Where to Buy → AI Writing.', 'where-to-buy-affiliate-tools' ) );
		}
		if ( 429 === $e->status ) {
			return new \WP_Error( 'wtb_ai_rate', __( 'The Anthropic API is busy (rate limit). Try again in a few minutes.', 'where-to-buy-affiliate-tools' ) );
		}
		if ( $e->status >= 500 ) {
			return new \WP_Error( 'wtb_ai_busy', __( 'Anthropic’s servers are busy or having trouble right now. Try again in a few minutes.', 'where-to-buy-affiliate-tools' ) );
		}
		$detail = '' !== $e->getMessage() ? $e->getMessage() : sprintf( 'HTTP %d', $e->status );
		/* translators: %s: error from the Anthropic API. */
		return new \WP_Error( 'wtb_ai_api', sprintf( __( 'The Anthropic API returned an error: %s', 'where-to-buy-affiliate-tools' ), $detail ) );
	}

	/**
	 * What the item already says, and where it can be bought.
	 *
	 * @param \WP_Post $post Item.
	 * @return array{title: string, description: string, notes: string, categories: list<string>, stores: list<array{name: string, page: string, amazon: bool}>, social: array{short: string, long: string}}
	 */
	public static function facts( \WP_Post $post ): array {
		$stores = array();
		foreach ( Items::links( $post->ID ) as $store_id => $entry ) {
			$store = Stores::find( (string) $store_id );
			if ( null === $store ) {
				continue;
			}
			$page = '' !== $entry['url'] ? $entry['url'] : '';
			if ( '' === $page && $entry['alc'] > 0 && Cloaker::active() ) {
				// A cloaked link: read the real sales page, not the /go/ redirect.
				$page = (string) Cloaker::resolve( $entry['alc'] )['target'];
			}
			$page   = Items::isUrl( $page ) ? $page : '';
			$amazon = self::isAmazon( $page ) || 'amazon' === (string) $store_id;
			// Affiliate links (WarriorPlus, JVZoo…) redirect to the real sales page, and Claude's
			// web fetch neither follows redirects nor opens addresses it wasn't given: give it the
			// final address.
			$final    = '' !== $page && ! $amazon ? self::finalUrl( $page ) : '';
			$stores[] = array(
				'name'   => (string) $store['name'],
				'page'   => '' !== $final ? $final : $page,
				'amazon' => $amazon,
			);
		}
		$read = (string) get_post_meta( $post->ID, Meta::READ_PAGE, true );
		if ( Items::isUrl( $read ) ) {
			array_unshift(
				$stores,
				array(
					'name'   => __( 'the product’s own page', 'where-to-buy-affiliate-tools' ),
					'page'   => $read,
					'amazon' => self::isAmazon( $read ),
				)
			);
		}
		$terms = get_the_terms( $post, Items::TAXONOMY );
		$plain = static fn ( string $html ): string => trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		$s     = Social::get( $post->ID );
		return array(
			'title'       => $plain( $post->post_title ),
			'description' => $plain( $post->post_excerpt ),
			'notes'       => $plain( $post->post_content ),
			'categories'  => is_array( $terms ) ? array_values( array_map( static fn ( \WP_Term $t ): string => $t->name, $terms ) ) : array(),
			'stores'      => $stores,
			'social'      => array(
				'short' => $s['short'],
				'long'  => $s['long'],
			),
		);
	}

	private static function systemPrompt(): string {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return "You write product recommendations for {$site}, a personal website, and the social media posts that point to them.\n\n"
			. "Voice:\n" . (string) Settings::get( 'voice' ) . "\n\n"
			. "Rules:\n"
			. "- Use the item's own text first. Only read a store page if the item doesn't say clearly what the product is and who it's for.\n"
			. "- Write everything in your own words. Never copy sentences from a store or sales page.\n"
			. "- Never mention prices, discounts, deals, star ratings, review counts, rankings, \"best seller\" badges or stock levels: they change and some stores forbid quoting them.\n"
			. "- No health, medical, income or results claims, and no promises about what the product will do for the reader.\n"
			. "- If something is unclear, leave it out rather than guess.\n"
			. "- A store page that shows a security check, captcha or \"are you a robot\" page just means it couldn't be read. It does not mean the link is wrong: never suggest changing or replacing the site owner's links.\n"
			. "- Plain text only: no Markdown, no links, no URLs. A link to the item's page and an affiliate disclosure are added automatically, so don't include them or #ad.\n"
			. "- If you can't find out enough to write honestly about the product, say so in the comment field and keep the other fields short and general.";
	}

	/**
	 * @param array<string, mixed> $facts     From facts().
	 * @param bool                 $can_fetch Whether the web fetch tool is offered.
	 */
	private static function userPrompt( array $facts, bool $can_fetch ): string {
		$lines   = array( 'Item: ' . $facts['title'] );
		$lines[] = 'Short description so far: ' . ( '' !== $facts['description'] ? $facts['description'] : '(none)' );
		$lines[] = 'Longer notes so far: ' . ( '' !== $facts['notes'] ? $facts['notes'] : '(none)' );
		if ( $facts['categories'] ) {
			$lines[] = 'Categories: ' . implode( ', ', $facts['categories'] );
		}
		foreach ( $facts['stores'] as $store ) {
			$lines[] = __( 'the product’s own page', 'where-to-buy-affiliate-tools' ) === $store['name']
				? 'Product page (read this first): ' . $store['page']
				: 'Sold at ' . $store['name'] . ( '' !== $store['page'] ? ': ' . $store['page'] : '' );
		}
		if ( '' !== $facts['social']['short'] || '' !== $facts['social']['long'] ) {
			$lines[] = 'Existing social posts (improve on them, keep anything specific and true): ' . trim( $facts['social']['short'] . ' / ' . $facts['social']['long'], ' /' );
		}
		$amazon  = (bool) array_filter( array_column( $facts['stores'], 'amazon' ) );
		$lines[] = '';
		$lines[] = $can_fetch
			? 'If the item text above is too thin, read the store page with web_fetch (at most three pages; you may follow a link on that page to the product’s own details). Amazon pages often block reading; if a page fails, work from what you have.'
			: 'Work only from the item text above.';
		$lines[] = sprintf(
			'Write: "description" (1–2 sentences, under 200 characters), "notes" (2–4 short paragraphs separated by blank lines, keep any personal detail from the existing notes), "social_short" (under %1$d characters), "social_long" (1–3 short paragraphs, under %2$d characters), "hashtags" (3–5, without spaces), "image_url" (%3$s), and "comment" (one line for the site owner: anything to check, or empty).',
			Social::SHORT_MAX - 20,
			Social::LONG_MAX,
			$amazon ? 'always empty for this item' : 'the address of the main product image on the page you read, from a non-Amazon page only, or empty'
		);
		return implode( "\n", $lines );
	}

	/** @return array<string, mixed> */
	private static function schema(): array {
		$text = array( 'type' => 'string' );
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'description'  => $text,
				'notes'        => $text,
				'social_short' => $text,
				'social_long'  => $text,
				'hashtags'     => array(
					'type'  => 'array',
					'items' => $text,
				),
				'image_url'    => $text,
				'comment'      => $text,
			),
			'required'             => array( 'description', 'notes', 'social_short', 'social_long', 'hashtags', 'image_url', 'comment' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Follow a link's redirects (up to 5) to the page it ends on. '' when it can't be followed or
	 * doesn't redirect.
	 *
	 * @param string $url Link.
	 */
	public static function finalUrl( string $url ): string {
		$start = $url;
		for ( $hop = 0; $hop < 5; $hop++ ) {
			$args     = array(
				'redirection' => 0,
				'timeout'     => 8,
				'user-agent'  => 'Mozilla/5.0 (compatible; WhereToBuyPro/' . \WhereToBuyPro\App::version() . '; +' . home_url( '/' ) . ')',
			);
			$response = wp_safe_remote_head( $url, $args );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( 405 === $code || 403 === $code ) {
				// Some servers refuse HEAD: ask for the page, but only read its headers.
				$response = wp_safe_remote_get( $url, $args + array( 'limit_response_size' => 1024 ) );
				$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			}
			if ( $code < 300 || $code >= 400 ) {
				break;
			}
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( '' === $location ) {
				break;
			}
			$url = str_starts_with( $location, '/' ) ? 'https://' . wp_parse_url( $url, PHP_URL_HOST ) . $location : $location;
			if ( ! Items::isUrl( $url ) ) {
				return '';
			}
		}
		// Stores often send automated requests to a bot check (eBay's "splashui/challenge"):
		// that isn't where people end up, so keep the original link.
		if ( preg_match( '#(challenge|captcha|splashui|/security|bot-?check|verify-?human)#i', (string) wp_parse_url( $url, PHP_URL_PATH ) . '?' . (string) wp_parse_url( $url, PHP_URL_QUERY ) ) ) {
			return '';
		}
		return $url !== $start ? $url : '';
	}

	public static function isAmazon( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return '' !== $host && (bool) preg_match( '/(^|\.)(amazon\.[a-z.]+|amzn\.(to|com)|media-amazon\.com|ssl-images-amazon\.com|images-amazon\.com)$/', $host );
	}

	/**
	 * @param int       $item_id Item.
	 * @param \WP_Error $error   Error.
	 */
	private static function fail( int $item_id, \WP_Error $error ): \WP_Error {
		self::log( $item_id, false, $error->get_error_message(), (string) Settings::get( 'model' ) );
		return $error;
	}

	/**
	 * Keep a short log of recent runs for Settings.
	 *
	 * @param int    $item_id Item.
	 * @param bool   $ok      Success.
	 * @param string $detail  What happened.
	 * @param string $model   Model used.
	 */
	private static function log( int $item_id, bool $ok, string $detail, string $model ): void {
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'   => time(),
				'item'   => $item_id,
				'ok'     => $ok,
				'detail' => $detail,
				'model'  => $model,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/**
	 * Recent runs, newest first.
	 *
	 * @return list<array{time: int, item: int, ok: bool, detail: string, model: string}>
	 */
	public static function history(): array {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}
}
