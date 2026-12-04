<?php
/**
 * Offer extractor: what the Where to Buy browser extension sends (title, descriptions, a store
 * link or cloaked link, categories, images with image roles) becomes a Where to Buy item.
 * The REST routes are in ExtractorRest.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use AffLinkCloaker\Links;
use WhereToBuy\Items;
use WhereToBuy\Stores;
use WhereToBuyPro\Ai\Apply;
use WP_Error;

final class Extractor {

	/** The page the item was taken from. */
	public const META_SOURCE = '_wtbp_source_url';

	/** Most images one item can bring with it. */
	public const MAX_IMAGES = 20;

	/**
	 * The store a link belongs to: the store whose domain matches the link's host most closely.
	 * Stores with no domains (they accept any link) are never picked automatically.
	 *
	 * @param list<array<string, mixed>> $stores Stores, each with id and domains.
	 */
	public static function matchStore( array $stores, string $url ): string {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Also runs in unit tests.
		$best = '';
		$len  = 0;
		if ( '' === $host ) {
			return '';
		}
		foreach ( $stores as $store ) {
			foreach ( preg_split( '/[\s,]+/', strtolower( (string) ( $store['domains'] ?? '' ) ) ) ?: array() as $domain ) {
				$domain = ltrim( (string) preg_replace( '#^https?://#', '', $domain ), '.' );
				if ( '' !== $domain && ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) && strlen( $domain ) > $len ) {
					$best = (string) $store['id'];
					$len  = strlen( $domain );
				}
			}
		}
		return $best;
	}

	/** Whether an image address is Amazon's (its rules say not to copy product images). */
	public static function isAmazonImage( string $url ): bool {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Also runs in unit tests.
		return (bool) preg_match( '/(^|\.)(amazon\.[a-z.]+|media-amazon\.com|ssl-images-amazon\.com|images-amazon\.com|amzn\.(to|com))$/', $host );
	}

	/** @return array<string, mixed> What the extension needs to know about this site. */
	public static function setup(): array {
		$user  = wp_get_current_user();
		$roles = array();
		foreach ( ImageRoles::all() as $role ) {
			$roles[] = $role + array( 'size' => ImageRoles::sizeText( $role ) );
		}
		$stores = array();
		foreach ( Stores::all() as $store ) {
			$stores[] = array(
				'id'      => (string) $store['id'],
				'name'    => (string) $store['name'],
				'domains' => (string) $store['domains'],
				'enabled' => ! empty( $store['enabled'] ),
			);
		}
		$categories = array();
		$terms      = get_terms(
			array(
				'taxonomy'   => Items::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$categories[] = array(
				'id'     => (int) $term->term_id,
				'name'   => html_entity_decode( $term->name, ENT_QUOTES ),
				'parent' => (int) $term->parent,
			);
		}

		return array(
			'site'        => html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'user'        => $user->display_name,
			'version'     => App::version(),
			'status'      => self::status(),
			'can_upload'  => current_user_can( 'upload_files' ),
			'cloaker'     => Cloak::active(),
			'stores'      => $stores,
			'categories'  => $categories,
			'roles'       => $roles,
			'cat_manage'  => current_user_can( get_taxonomy( Items::TAXONOMY )->cap->manage_terms ?? 'manage_categories' ),
		);
	}

	/** Draft or publish, from the "Imported items" setting and what this user may do. */
	public static function status(): string {
		return 'publish' === Settings::get( 'import_status' ) && current_user_can( get_post_type_object( Items::POST_TYPE )->cap->publish_posts ?? 'publish_posts' ) ? 'publish' : 'draft';
	}

	/**
	 * Cloaked links matching a search, newest first, with the store each would go under.
	 *
	 * @return list<array{id: int, title: string, cloaked: string, target: string, store: string}>
	 */
	public static function links( string $search ): array {
		if ( ! Cloak::active() ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'      => Links::POST_TYPE,
				'post_status'    => 'publish',
				's'              => $search,
				'posts_per_page' => 30,
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			$target = Links::meta( $post->ID, 'target_url' );
			$out[]  = array(
				'id'      => (int) $post->ID,
				'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES ),
				'cloaked' => Cloak::cloakedUrl( $post->ID ),
				'target'  => $target,
				'store'   => self::storeForLink( $post->ID, $target ),
			);
		}
		return $out;
	}

	/** The store a cloaked link goes under: its network's store, or the store its destination matches. */
	private static function storeForLink( int $link_id, string $target ): string {
		$source = Links::meta( $link_id, 'source' );
		if ( '' !== NetworkStores::storeIdFor( $source ) ) {
			return NetworkStores::storeIdFor( $source );
		}
		return self::matchStore( Stores::all(), $target );
	}

	/**
	 * Make an item from what the extension sent.
	 *
	 * @param array<string, mixed> $data {
	 *     title, description, notes, source_url,
	 *     link: { url } or { alc }, store,
	 *     categories: list<int>, new_categories: list<string>,
	 *     images: list<{ url, alt, roles: list<string> }>, primary: index into images or -1
	 * }
	 * @return array{id: int, status: string, edit: string, view: string, problems: list<string>}|WP_Error
	 */
	public static function create( array $data ): array|WP_Error {
		$title = trim( sanitize_text_field( (string) ( $data['title'] ?? '' ) ) );
		if ( '' === $title ) {
			return new WP_Error( 'wtbp_extract_title', __( 'The item needs a title.', 'where-to-buy-affiliate-tools' ), array( 'status' => 400 ) );
		}
		$problems = array();

		// The store link: a cloaked link, or a pasted one.
		$link     = is_array( $data['link'] ?? null ) ? $data['link'] : array();
		$alc      = absint( $link['alc'] ?? 0 );
		$url      = esc_url_raw( trim( (string) ( $link['url'] ?? '' ) ) );
		$store_id = sanitize_key( (string) ( $data['store'] ?? '' ) );
		if ( $alc > 0 ) {
			if ( ! Cloak::active() || Links::POST_TYPE !== get_post_type( $alc ) ) {
				return new WP_Error( 'wtbp_extract_link', __( 'That cloaked link wasn’t found.', 'where-to-buy-affiliate-tools' ), array( 'status' => 400 ) );
			}
			$network = Links::meta( $alc, 'source' );
			if ( '' !== NetworkStores::storeIdFor( $network ) ) {
				NetworkStores::ensure( $network ); // Adds the WarriorPlus or JVZoo store the first time.
			}
			$store_id = '' !== $store_id ? $store_id : self::storeForLink( $alc, Links::meta( $alc, 'target_url' ) );
			$url      = '';
		} elseif ( '' !== $url ) {
			if ( ! Items::isUrl( $url ) ) {
				return new WP_Error( 'wtbp_extract_link', __( 'The store link isn’t a full web address.', 'where-to-buy-affiliate-tools' ), array( 'status' => 400 ) );
			}
			$store_id = '' !== $store_id ? $store_id : self::matchStore( Stores::all(), $url );
		}
		$store = '' !== $store_id ? Stores::find( $store_id ) : null;
		if ( ( $alc > 0 || '' !== $url ) && null === $store ) {
			return new WP_Error( 'wtbp_extract_store', __( 'Choose the store this link is for.', 'where-to-buy-affiliate-tools' ), array( 'status' => 400 ) );
		}

		$status  = self::status();
		$item_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Items::POST_TYPE,
					'post_title'   => $title,
					'post_excerpt' => sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ),
					'post_content' => Apply::paragraphs( sanitize_textarea_field( (string) ( $data['notes'] ?? '' ) ) ),
					'post_status'  => $status,
				)
			),
			true
		);
		if ( is_wp_error( $item_id ) ) {
			return $item_id;
		}
		$item_id = (int) $item_id;

		$source = esc_url_raw( (string) ( $data['source_url'] ?? '' ) );
		if ( '' !== $source ) {
			update_post_meta( $item_id, self::META_SOURCE, $source );
		}

		if ( null !== $store ) {
			if ( '' !== $url && ! Items::hostAllowed( $store, $url ) ) {
				$problems[] = sprintf(
					/* translators: %s: store name */
					__( 'The link was saved, but it doesn’t go to %s, so its button stays hidden until the link or the store’s domains are fixed.', 'where-to-buy-affiliate-tools' ),
					(string) $store['name']
				);
			}
			Items::saveLinks(
				$item_id,
				array(
					(string) $store['id'] => array(
						'url' => '' !== $url ? Items::normalizeUrl( $store, $url ) : '',
						'alc' => $alc,
					),
				)
			);
		}

		$problems = array_merge( $problems, self::categories( $item_id, $data ) );
		$problems = array_merge( $problems, self::images( $item_id, $title, $data ) );

		return array(
			'id'       => $item_id,
			'status'   => $status,
			'edit'     => (string) get_edit_post_link( $item_id, 'raw' ),
			'view'     => (string) get_permalink( $item_id ),
			'problems' => $problems,
		);
	}

	/**
	 * @param array<string, mixed> $data Request.
	 * @return list<string> Problems.
	 */
	private static function categories( int $item_id, array $data ): array {
		$ids      = array_filter( array_map( 'absint', (array) ( $data['categories'] ?? array() ) ) );
		$problems = array();
		$tax      = get_taxonomy( Items::TAXONOMY );
		foreach ( (array) ( $data['new_categories'] ?? array() ) as $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $name ) {
				continue;
			}
			$found = term_exists( $name, Items::TAXONOMY );
			if ( ! $found ) {
				if ( ! $tax || ! current_user_can( $tax->cap->manage_terms ) ) {
					/* translators: %s: category name */
					$problems[] = sprintf( __( 'The new category “%s” wasn’t added: you can’t add categories.', 'where-to-buy-affiliate-tools' ), $name );
					continue;
				}
				$found = wp_insert_term( $name, Items::TAXONOMY );
			}
			if ( is_wp_error( $found ) ) {
				$problems[] = $found->get_error_message();
				continue;
			}
			$ids[] = (int) ( is_array( $found ) ? $found['term_id'] : $found );
		}
		if ( $ids ) {
			wp_set_object_terms( $item_id, array_values( array_unique( $ids ) ), Items::TAXONOMY );
		}
		return $problems;
	}

	/**
	 * Copy the chosen images into the Media Library, attach them to the item and give them roles.
	 *
	 * @param array<string, mixed> $data Request.
	 * @return list<string> Problems.
	 */
	private static function images( int $item_id, string $title, array $data ): array {
		$images = array_slice( array_values( array_filter( (array) ( $data['images'] ?? array() ), 'is_array' ) ), 0, self::MAX_IMAGES );
		if ( ! $images ) {
			return array();
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return array( __( 'The images weren’t added: this user can’t upload files.', 'where-to-buy-affiliate-tools' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$primary  = isset( $data['primary'] ) ? (int) $data['primary'] : -1;
		$problems = array();
		$rows     = array();
		$thumb    = 0;
		foreach ( $images as $i => $image ) {
			$src = esc_url_raw( (string) ( $image['url'] ?? '' ) );
			if ( ! Items::isUrl( $src ) ) {
				continue;
			}
			$alt = trim( sanitize_text_field( (string) ( $image['alt'] ?? '' ) ) );
			$id  = media_sideload_image( $src, $item_id, '' !== $alt ? $alt : $title, 'id' );
			if ( is_wp_error( $id ) ) {
				/* translators: 1: image address, 2: error message */
				$problems[] = sprintf( __( 'Couldn’t copy %1$s: %2$s', 'where-to-buy-affiliate-tools' ), $src, $id->get_error_message() );
				continue;
			}
			update_post_meta( (int) $id, '_wp_attachment_image_alt', '' !== $alt ? $alt : $title );
			$rows[] = array(
				'id'    => (int) $id,
				'roles' => array_map( 'sanitize_key', (array) ( $image['roles'] ?? array() ) ),
			);
			if ( $i === $primary ) {
				$thumb = (int) $id;
			}
		}

		$problems = array_merge( $problems, ImageRoles::save( $item_id, $rows ) );
		if ( $thumb > 0 ) {
			$role               = ImageRoles::find( ImageRoles::PRIMARY );
			[ $width, $height ] = ImageRoles::size( $thumb );
			if ( null !== $role && ! ImageRoles::fits( $role, $width, $height ) ) {
				$problems[] = ImageRoles::problem( $thumb, $role, $width, $height );
			} else {
				set_post_thumbnail( $item_id, $thumb );
			}
		}
		return $problems;
	}
}
