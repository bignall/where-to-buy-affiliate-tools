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

	/** Item statuses the extension can find and update. */
	private const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/**
	 * Items matching a search, newest first, for "Update an item".
	 *
	 * @return list<array{id: int, title: string, status: string, thumb: string}>
	 */
	public static function search( string $search ): array {
		$posts = get_posts(
			array(
				'post_type'      => Items::POST_TYPE,
				'post_status'    => self::STATUSES,
				's'              => $search,
				'posts_per_page' => 20,
				'no_found_rows'  => true,
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$out[] = array(
					'id'     => (int) $post->ID,
					'title'  => html_entity_decode( get_the_title( $post ), ENT_QUOTES ),
					'status' => $post->post_status,
					'thumb'  => (string) get_the_post_thumbnail_url( $post, 'thumbnail' ),
				);
			}
		}
		return $out;
	}

	/** Whether this is an item the current user may change. */
	public static function canEditItem( int $item_id ): bool {
		return $item_id > 0 && Items::POST_TYPE === get_post_type( $item_id ) && in_array( get_post_status( $item_id ), self::STATUSES, true ) && current_user_can( 'edit_post', $item_id );
	}

	/**
	 * Everything the extension shows for an item it's updating.
	 *
	 * @return array<string, mixed>
	 */
	public static function load( int $item_id ): array {
		$post    = get_post( $item_id );
		$content = (string) $post->post_content;
		$links   = array();
		foreach ( Items::links( $item_id ) as $store_id => $entry ) {
			$store   = Stores::find( (string) $store_id );
			$links[] = array(
				'store'     => (string) $store_id,
				'storeName' => null !== $store ? (string) $store['name'] : (string) $store_id,
				'url'       => $entry['url'],
				'alc'       => $entry['alc'],
				'alcTitle'  => $entry['alc'] > 0 ? html_entity_decode( get_the_title( $entry['alc'] ), ENT_QUOTES ) : '',
				'cloaked'   => $entry['alc'] > 0 && Cloak::active() ? Cloak::cloakedUrl( $entry['alc'] ) : '',
			);
		}
		$images = array();
		foreach ( ImageRoles::forItem( $item_id ) as $image ) {
			[ $width, $height ] = ImageRoles::size( $image['id'] );
			$thumb              = wp_get_attachment_image_src( $image['id'], 'medium' );
			$images[]           = array(
				'id'      => $image['id'],
				'url'     => is_array( $thumb ) ? (string) $thumb[0] : (string) wp_get_attachment_url( $image['id'] ),
				'width'   => $width,
				'height'  => $height,
				'alt'     => (string) get_post_meta( $image['id'], '_wp_attachment_image_alt', true ),
				'roles'   => array_values( array_diff( $image['roles'], array( ImageRoles::PRIMARY ) ) ),
				'primary' => in_array( ImageRoles::PRIMARY, $image['roles'], true ),
			);
		}
		$terms = wp_get_object_terms( $item_id, Items::TAXONOMY, array( 'fields' => 'ids' ) );

		return array(
			'id'          => $item_id,
			'title'       => html_entity_decode( $post->post_title, ENT_QUOTES ),
			'status'      => $post->post_status,
			'description' => $post->post_excerpt,
			'notes'       => self::plainText( $content ),
			// Formatting beyond paragraphs (links, lists, headings) would be lost if the notes are edited here.
			'notesRich'   => (bool) preg_match( '#<(?!/?(p|br)\b)[a-z]#i', $content ),
			'links'       => $links,
			'categories'  => is_array( $terms ) ? array_map( 'intval', $terms ) : array(),
			'images'      => $images,
			'edit'        => (string) get_edit_post_link( $item_id, 'raw' ),
			'view'        => (string) get_permalink( $item_id ),
		);
	}

	/** Item notes (HTML) as plain text, with paragraphs separated by blank lines. */
	public static function plainText( string $html ): string {
		$text = preg_replace( '#</p>\s*<p[^>]*>|<br\s*/?>\s*<br\s*/?>#i', "\n\n", $html ) ?? $html;
		$text = preg_replace( '#<br\s*/?>|</(p|li|h[1-6]|div|ul|ol|blockquote)>#i', "\n", $text ) ?? $text;
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', $text ) ) );
	}

	/**
	 * Make an item from what the extension sent.
	 *
	 * @param array<string, mixed> $data {
	 *     title, description, notes, source_url,
	 *     links: list<{ store, url } or { store, alc }> (or one link: link { url } or { alc } plus store),
	 *     categories: list<int>, new_categories: list<string>,
	 *     images: list<{ url, alt, roles: list<string> }>, primary: index into images or -1
	 * }
	 * @return array{id: int, status: string, edit: string, view: string, problems: list<string>}|WP_Error
	 */
	public static function create( array $data ): array|WP_Error {
		return self::save( $data, 0 );
	}

	/**
	 * Change an item. Only what's sent changes: leave out notes to keep the notes as they are, and so
	 * on. links, categories and images are the item's whole list: anything left out is taken off it
	 * (images stay in the Media Library). Images already on the item are sent as { id, roles }.
	 *
	 * @param array<string, mixed> $data As for create().
	 * @return array{id: int, status: string, edit: string, view: string, problems: list<string>}|WP_Error
	 */
	public static function update( int $item_id, array $data ): array|WP_Error {
		return self::save( $data, $item_id );
	}

	/** @return array{id: int, status: string, edit: string, view: string, problems: list<string>}|WP_Error */
	private static function save( array $data, int $item_id ): array|WP_Error {
		$updating = $item_id > 0;
		$title    = trim( sanitize_text_field( (string) ( $data['title'] ?? '' ) ) );
		if ( '' === $title && ( ! $updating || array_key_exists( 'title', $data ) ) ) {
			return new WP_Error( 'wtbp_extract_title', __( 'The item needs a title.', 'where-to-buy-affiliate-tools' ), array( 'status' => 400 ) );
		}

		// Check every store link before changing anything.
		$rows = null;
		if ( is_array( $data['links'] ?? null ) ) {
			$rows = array_values( array_filter( $data['links'], 'is_array' ) );
		} elseif ( isset( $data['link'] ) && is_array( $data['link'] ) ) {
			$rows = array( $data['link'] + array( 'store' => $data['store'] ?? '' ) );
		}
		$links    = array();
		$problems = array();
		foreach ( $rows ?? array() as $row ) {
			$link = self::link( $row );
			if ( is_wp_error( $link ) ) {
				return $link;
			}
			if ( null !== $link ) {
				[ $store, $entry, $problem ] = $link;
				$links[ (string) $store['id'] ] = $entry; // The same store twice: the last link wins.
				if ( '' !== $problem ) {
					$problems[] = $problem;
				}
			}
		}

		$post = array( 'post_type' => Items::POST_TYPE );
		if ( '' !== $title ) {
			$post['post_title'] = $title;
		}
		if ( ! $updating || array_key_exists( 'description', $data ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( (string) ( $data['description'] ?? '' ) );
		}
		if ( ! $updating || array_key_exists( 'notes', $data ) ) {
			$post['post_content'] = Apply::paragraphs( sanitize_textarea_field( (string) ( $data['notes'] ?? '' ) ) );
		}
		if ( $updating ) {
			$post['ID'] = $item_id;
			$saved      = wp_update_post( wp_slash( $post ), true );
		} else {
			$post['post_status'] = self::status();
			$saved               = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$item_id = (int) $saved;

		$source = esc_url_raw( (string) ( $data['source_url'] ?? '' ) );
		if ( '' !== $source && ( ! $updating || '' === (string) get_post_meta( $item_id, self::META_SOURCE, true ) ) ) {
			update_post_meta( $item_id, self::META_SOURCE, $source );
		}
		if ( null !== $rows ) {
			Items::saveLinks( $item_id, $links );
		}
		if ( ! $updating || array_key_exists( 'categories', $data ) || array_key_exists( 'new_categories', $data ) ) {
			$problems = array_merge( $problems, self::categories( $item_id, $data, $updating ) );
		}
		if ( ! $updating || array_key_exists( 'images', $data ) ) {
			$problems = array_merge( $problems, self::images( $item_id, '' !== $title ? $title : get_the_title( $item_id ), $data, $updating ) );
		}

		return array(
			'id'       => $item_id,
			'status'   => (string) get_post_status( $item_id ),
			'edit'     => (string) get_edit_post_link( $item_id, 'raw' ),
			'view'     => (string) get_permalink( $item_id ),
			'problems' => $problems,
		);
	}

	/**
	 * One store link from the extension, checked: a cloaked link ({ alc }) or a pasted one ({ url }).
	 *
	 * @param array<string, mixed> $row { store, url } or { store, alc }.
	 * @return array{0: array<string, mixed>, 1: array{url: string, alc: int}, 2: string}|null|WP_Error Store, entry and a warning; null for an empty row.
	 */
	private static function link( array $row ): array|null|WP_Error {
		$alc      = absint( $row['alc'] ?? 0 );
		$url      = esc_url_raw( trim( (string) ( $row['url'] ?? '' ) ) );
		$store_id = sanitize_key( (string) ( $row['store'] ?? '' ) );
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
				/* translators: %s: the link */
				return new WP_Error( 'wtbp_extract_link', sprintf( __( 'This store link isn’t a full web address: %s', 'where-to-buy-affiliate-tools' ), $url ), array( 'status' => 400 ) );
			}
			$store_id = '' !== $store_id ? $store_id : self::matchStore( Stores::all(), $url );
		} else {
			return null;
		}
		$store = '' !== $store_id ? Stores::find( $store_id ) : null;
		if ( null === $store ) {
			return new WP_Error( 'wtbp_extract_store', __( 'Choose the store each link is for.', 'where-to-buy-affiliate-tools' ), array( 'status' => 400 ) );
		}
		$problem = '';
		if ( '' !== $url && ! Items::hostAllowed( $store, $url ) ) {
			$problem = sprintf(
				/* translators: %s: store name */
				__( 'The %s link was saved, but it doesn’t go to that store, so its button stays hidden until the link or the store’s domains are fixed.', 'where-to-buy-affiliate-tools' ),
				(string) $store['name']
			);
		}
		return array(
			$store,
			array(
				'url' => '' !== $url ? Items::normalizeUrl( $store, $url ) : '',
				'alc' => $alc,
			),
			$problem,
		);
	}

	/**
	 * @param array<string, mixed> $data Request.
	 * @return list<string> Problems.
	 */
	private static function categories( int $item_id, array $data, bool $replace = false ): array {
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
		if ( $ids || $replace ) {
			wp_set_object_terms( $item_id, array_values( array_unique( $ids ) ), Items::TAXONOMY );
		}
		return $problems;
	}

	/**
	 * Copy new images into the Media Library, attach them to the item and give them roles. When
	 * updating, images already on the item come as { id, roles }, and the list replaces the item's.
	 *
	 * @param array<string, mixed> $data Request.
	 * @return list<string> Problems.
	 */
	private static function images( int $item_id, string $title, array $data, bool $replace = false ): array {
		$images = array_slice( array_values( array_filter( (array) ( $data['images'] ?? array() ), 'is_array' ) ), 0, self::MAX_IMAGES );
		if ( ! $images && ! $replace ) {
			return array();
		}
		$adding = array_filter( $images, static fn ( array $i ): bool => empty( $i['id'] ) );
		if ( $adding && ! current_user_can( 'upload_files' ) ) {
			return array( __( 'The images weren’t changed: this user can’t upload files.', 'where-to-buy-affiliate-tools' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$primary  = isset( $data['primary'] ) ? (int) $data['primary'] : -1;
		$problems = array();
		$rows     = array();
		$thumb    = 0;
		foreach ( $images as $i => $image ) {
			$id = absint( $image['id'] ?? 0 );
			if ( $id > 0 ) {
				if ( ! wp_attachment_is_image( $id ) ) {
					continue;
				}
			} else {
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
				$id = (int) $id;
				update_post_meta( $id, '_wp_attachment_image_alt', '' !== $alt ? $alt : $title );
			}
			$rows[] = array(
				'id'    => $id,
				'roles' => array_map( 'sanitize_key', (array) ( $image['roles'] ?? array() ) ),
			);
			if ( $i === $primary ) {
				$thumb = $id;
			}
		}

		$problems = array_merge( $problems, ImageRoles::save( $item_id, $rows ) );
		if ( $thumb > 0 ) {
			$role               = ImageRoles::find( ImageRoles::PRIMARY );
			[ $width, $height ] = ImageRoles::size( $thumb );
			if ( null !== $role && ! ImageRoles::fits( $role, $width, $height ) && (int) get_post_thumbnail_id( $item_id ) !== $thumb ) {
				$problems[] = ImageRoles::problem( $thumb, $role, $width, $height );
			} else {
				set_post_thumbnail( $item_id, $thumb );
			}
		} elseif ( $replace && $primary < 0 ) {
			delete_post_thumbnail( $item_id );
		}
		return $problems;
	}
}
