<?php
/**
 * Image roles: an item can have any number of images, and each image can be given one or more
 * roles (Primary, Banner, Icon…). Roles are set up under Where to Buy → Affiliate Tools and can
 * require an image size, exactly or at least. Primary always exists and is the item's featured
 * image; a role can hold several images (Primary holds one).
 *
 * Roles live in the option wtbp_image_roles. An item's images live in its meta _wtbp_images as
 * a list of { id, roles }, in the order they were arranged. Primary isn't stored there: it is
 * read from the featured image, so the two can never disagree.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

final class ImageRoles {

	public const OPTION  = 'wtbp_image_roles';
	public const GROUP   = 'wtbp-image-roles';
	public const META    = '_wtbp_images';
	public const PRIMARY = 'primary';

	public const ANY   = 'any';
	public const EXACT = 'exact';
	public const MIN   = 'min';

	/** @return list<array{id: string, name: string, rule: string, width: int, height: int}> Untranslated: runs when the file loads. */
	public static function defaults(): array {
		return array( self::role( self::PRIMARY, '' ) );
	}

	/** @return array{id: string, name: string, rule: string, width: int, height: int} */
	private static function role( string $id, string $name, string $rule = self::ANY, int $width = 0, int $height = 0 ): array {
		return array(
			'id'     => $id,
			'name'   => $name,
			'rule'   => $rule,
			'width'  => $width,
			'height' => $height,
		);
	}

	public static function init(): void {
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'rest_api_init', array( self::class, 'restField' ) );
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
	 * All roles, Primary first. Primary's name is filled in here so it can be translated.
	 *
	 * @return list<array{id: string, name: string, rule: string, width: int, height: int}>
	 */
	public static function all(): array {
		$roles = self::sanitize( get_option( self::OPTION, self::defaults() ) );
		$roles[0]['name'] = __( 'Primary', 'where-to-buy-affiliate-tools' );
		return $roles;
	}

	/** @return array{id: string, name: string, rule: string, width: int, height: int}|null */
	public static function find( string $id ): ?array {
		foreach ( self::all() as $role ) {
			if ( $role['id'] === $id ) {
				return $role;
			}
		}
		return null;
	}

	/**
	 * Clean the roles from the settings form (or a saved option). Primary is always kept, first.
	 * New rows have no id yet and get one from their name; ids never change after that, so
	 * renaming a role keeps its images.
	 *
	 * @param mixed $input Rows: { id?, name, rule, width, height }.
	 * @return list<array{id: string, name: string, rule: string, width: int, height: int}>
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? array_values( array_filter( $input, 'is_array' ) ) : array();
		$primary = self::role( self::PRIMARY, '' );
		$roles   = array();
		$taken   = array( self::PRIMARY => true );

		foreach ( $input as $row ) {
			$id     = sanitize_key( (string) ( $row['id'] ?? '' ) );
			$name   = trim( sanitize_text_field( (string) ( $row['name'] ?? '' ) ) );
			$rule   = in_array( $row['rule'] ?? '', array( self::EXACT, self::MIN ), true ) ? (string) $row['rule'] : self::ANY;
			$width  = max( 0, min( 20000, (int) ( $row['width'] ?? 0 ) ) );
			$height = max( 0, min( 20000, (int) ( $row['height'] ?? 0 ) ) );

			// An exact size needs both sides; "at least" needs one. Otherwise it's any size.
			if ( ( self::EXACT === $rule && ( 0 === $width || 0 === $height ) ) || ( self::MIN === $rule && 0 === $width && 0 === $height ) ) {
				$rule = self::ANY;
			}
			if ( self::ANY === $rule ) {
				$width  = 0;
				$height = 0;
			}

			if ( self::PRIMARY === $id ) {
				$primary = self::role( self::PRIMARY, '', $rule, $width, $height );
				continue;
			}
			if ( '' === $name ) {
				continue; // A blank row: nothing to keep.
			}
			if ( '' === $id ) {
				$id = sanitize_key( str_replace( ' ', '-', remove_accents( strtolower( $name ) ) ) );
				$id = '' === $id ? 'role' : $id;
			}
			$base = $id;
			for ( $n = 2; isset( $taken[ $id ] ); $n++ ) {
				$id = $base . '-' . $n;
			}
			$taken[ $id ] = true;
			$roles[]      = self::role( $id, $name, $rule, $width, $height );
		}

		return array_merge( array( $primary ), $roles );
	}

	/**
	 * Whether an image of this size may be given the role.
	 *
	 * @param array{rule: string, width: int, height: int} $role Role.
	 */
	public static function fits( array $role, int $width, int $height ): bool {
		return match ( $role['rule'] ) {
			self::EXACT => $width === $role['width'] && $height === $role['height'],
			self::MIN   => $width >= $role['width'] && $height >= $role['height'],
			default     => true,
		};
	}

	/**
	 * The role's size rule in words, e.g. "Exactly 512 × 512", or "" for any size.
	 *
	 * @param array{rule: string, width: int, height: int} $role Role.
	 */
	public static function sizeText( array $role ): string {
		$w = $role['width'] > 0 ? (string) $role['width'] : __( 'any', 'where-to-buy-affiliate-tools' );
		$h = $role['height'] > 0 ? (string) $role['height'] : __( 'any', 'where-to-buy-affiliate-tools' );
		return match ( $role['rule'] ) {
			/* translators: 1: width in pixels, 2: height in pixels */
			self::EXACT => sprintf( __( 'Exactly %1$s × %2$s', 'where-to-buy-affiliate-tools' ), $w, $h ),
			/* translators: 1: width in pixels or "any", 2: height in pixels or "any" */
			self::MIN   => sprintf( __( 'At least %1$s × %2$s', 'where-to-buy-affiliate-tools' ), $w, $h ),
			default     => '',
		};
	}

	/** @return array{0: int, 1: int} An image's full width and height (0 × 0 if unknown, e.g. SVG). */
	public static function size( int $attachment_id ): array {
		$meta = wp_get_attachment_metadata( $attachment_id );
		return is_array( $meta ) ? array( (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) ) : array( 0, 0 );
	}

	/**
	 * An item's images in order, with their roles. The featured image is always in the list,
	 * with Primary in its roles. Roles that were deleted are left out.
	 *
	 * @return list<array{id: int, roles: list<string>}>
	 */
	public static function forItem( int $item_id ): array {
		$saved   = get_post_meta( $item_id, self::META, true );
		$primary = (int) get_post_thumbnail_id( $item_id );
		$known   = array_column( self::all(), 'id' );
		$images  = array();

		foreach ( is_array( $saved ) ? $saved : array() as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id <= 0 || isset( $images[ $id ] ) || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$roles         = array_values( array_intersect( array_map( 'strval', (array) ( $row['roles'] ?? array() ) ), $known ) );
			$roles         = array_values( array_diff( $roles, array( self::PRIMARY ) ) );
			$images[ $id ] = array(
				'id'    => $id,
				'roles' => $roles,
			);
		}

		if ( $primary > 0 ) {
			if ( ! isset( $images[ $primary ] ) ) {
				$images = array(
					$primary => array(
						'id'    => $primary,
						'roles' => array(),
					),
				) + $images;
			}
			array_unshift( $images[ $primary ]['roles'], self::PRIMARY );
		}

		return array_values( $images );
	}

	/**
	 * Save an item's images. Primary in a row's roles is ignored: set the featured image for that.
	 * Roles an image doesn't fit are dropped, and their names returned so the editor can say so.
	 *
	 * @param list<array{id: int, roles: list<string>}> $images Images in order.
	 * @return list<string> Problems, e.g. "photo.jpg isn’t the size Banner needs (Exactly 728 × 90)".
	 */
	public static function save( int $item_id, array $images ): array {
		$rows     = array();
		$problems = array();
		$seen     = array();

		foreach ( $images as $image ) {
			$id = (int) $image['id'];
			if ( $id <= 0 || isset( $seen[ $id ] ) || ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$seen[ $id ] = true;
			[ $width, $height ] = self::size( $id );
			$roles       = array();
			foreach ( array_unique( array_map( 'strval', $image['roles'] ) ) as $role_id ) {
				$role = self::PRIMARY === $role_id ? null : self::find( $role_id );
				if ( null === $role ) {
					continue;
				}
				if ( ! self::fits( $role, $width, $height ) ) {
					$problems[] = self::problem( $id, $role, $width, $height );
					continue;
				}
				$roles[] = $role_id;
			}
			$rows[] = array(
				'id'    => $id,
				'roles' => $roles,
			);
		}

		if ( $rows ) {
			update_post_meta( $item_id, self::META, $rows );
		} else {
			delete_post_meta( $item_id, self::META );
		}
		return $problems;
	}

	/** @param array{name: string, rule: string, width: int, height: int} $role Role. */
	public static function problem( int $attachment_id, array $role, int $width, int $height ): string {
		return sprintf(
			/* translators: 1: image file name, 2: its width × height, 3: role name, 4: the size the role needs, e.g. "Exactly 512 × 512" */
			__( '%1$s (%2$s) wasn’t given the %3$s role. Size needed: %4$s.', 'where-to-buy-affiliate-tools' ),
			wp_basename( (string) get_attached_file( $attachment_id ) ),
			$width > 0 ? $width . ' × ' . $height : __( 'size unknown', 'where-to-buy-affiliate-tools' ),
			$role['name'],
			self::sizeText( $role )
		);
	}

	/**
	 * The images an item has for a role, in order, as attachment IDs. Images that no longer fit
	 * the role (its size was changed after they were added) are left out.
	 *
	 * Example: ImageRoles::imagesFor( $item_id, 'banner' )
	 *
	 * @return list<int>
	 */
	public static function imagesFor( int $item_id, string $role_id ): array {
		$role = self::find( $role_id );
		if ( null === $role ) {
			return array();
		}
		$ids = array();
		foreach ( self::forItem( $item_id ) as $image ) {
			if ( in_array( $role_id, $image['roles'], true ) ) {
				[ $width, $height ] = self::size( $image['id'] );
				if ( self::fits( $role, $width, $height ) ) {
					$ids[] = $image['id'];
				}
			}
		}
		return $ids;
	}

	/** Read-only "wtbp_images" field on items in the REST API, for other tools to use. */
	public static function restField(): void {
		register_rest_field(
			\WhereToBuy\Items::POST_TYPE,
			'wtbp_images',
			array(
				'get_callback' => static function ( array $item ): array {
					$out = array();
					foreach ( self::forItem( (int) $item['id'] ) as $image ) {
						[ $width, $height ] = self::size( $image['id'] );
						$out[] = array(
							'id'     => $image['id'],
							'url'    => (string) wp_get_attachment_url( $image['id'] ),
							'width'  => $width,
							'height' => $height,
							'alt'    => (string) get_post_meta( $image['id'], '_wp_attachment_image_alt', true ),
							'roles'  => $image['roles'],
						);
					}
					return $out;
				},
				'schema'       => array(
					'description' => 'The item’s images and their image roles.',
					'type'        => 'array',
					'context'     => array( 'view', 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}
}
