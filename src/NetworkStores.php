<?php
/**
 * The WarriorPlus and JVZoo "stores" that imported offers are sold through. Added to Where to
 * Buy's store list the first time they're needed, and left alone after that (you can rename,
 * reorder, switch off or give them a logo in Store Settings).
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro;

use WhereToBuy\Stores;

final class NetworkStores {

	/** @return array<string, array{name: string, domains: string}> Store id (= cloaker source slug) => details. */
	public static function definitions(): array {
		return array(
			'warriorplus' => array(
				'name'    => 'WarriorPlus',
				'domains' => 'warriorplus.com',
			),
			'jvzoo'       => array(
				'name'    => 'JVZoo',
				'domains' => 'jvzoo.com, jvz1.com, jvz2.com, jvz3.com, jvz4.com, jvz5.com, jvz6.com, jvz7.com, jvz8.com, jvz9.com',
			),
		);
	}

	/** Store id for a cloaker source, or "" if Pro has no store for it. */
	public static function storeIdFor( string $source ): string {
		return isset( self::definitions()[ $source ] ) ? $source : '';
	}

	/** Make sure the store exists; returns its id, or "" for an unknown source. */
	public static function ensure( string $source ): string {
		$id = self::storeIdFor( $source );
		if ( '' === $id || null !== Stores::find( $id ) ) {
			return $id;
		}
		$def    = self::definitions()[ $id ];
		$stores = Stores::all();
		$stores[] = array_merge(
			Stores::blank(),
			array(
				'id'      => $id,
				'name'    => $def['name'],
				'domains' => $def['domains'],
			)
		);
		update_option( Stores::OPTION, $stores );
		return $id;
	}
}
