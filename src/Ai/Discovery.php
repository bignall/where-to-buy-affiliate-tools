<?php
/**
 * Tells the Anthropic SDK's HTTP discovery to use WordPress for requests and nyholm/psr7 for
 * messages. The SDK looks these up when a client is made, before it reads its options.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Ai;

use WhereToBuyPro\Vendor\Http\Discovery\ClassDiscovery;
use WhereToBuyPro\Vendor\Http\Discovery\Strategy\DiscoveryStrategy;
use WhereToBuyPro\Vendor\Nyholm\Psr7\Factory\Psr17Factory;
use WhereToBuyPro\Vendor\Psr\Http\Client\ClientInterface;
use WhereToBuyPro\Vendor\Psr\Http\Message\RequestFactoryInterface;
use WhereToBuyPro\Vendor\Psr\Http\Message\ResponseFactoryInterface;
use WhereToBuyPro\Vendor\Psr\Http\Message\ServerRequestFactoryInterface;
use WhereToBuyPro\Vendor\Psr\Http\Message\StreamFactoryInterface;
use WhereToBuyPro\Vendor\Psr\Http\Message\UploadedFileFactoryInterface;
use WhereToBuyPro\Vendor\Psr\Http\Message\UriFactoryInterface;

final class Discovery implements DiscoveryStrategy {

	private static bool $registered = false;

	public static function register(): void {
		if ( ! self::$registered ) {
			ClassDiscovery::prependStrategy( self::class );
			self::$registered = true;
		}
	}

	/**
	 * @param string $type Interface being looked for.
	 * @return list<array{class: class-string, condition: class-string}>
	 */
	public static function getCandidates( $type ) {
		if ( ClientInterface::class === $type ) {
			return array(
				array(
					'class'     => WpHttpClient::class,
					'condition' => WpHttpClient::class,
				),
			);
		}
		$factories = array( RequestFactoryInterface::class, ResponseFactoryInterface::class, StreamFactoryInterface::class, UriFactoryInterface::class, ServerRequestFactoryInterface::class, UploadedFileFactoryInterface::class );
		if ( in_array( $type, $factories, true ) ) {
			return array(
				array(
					'class'     => Psr17Factory::class,
					'condition' => Psr17Factory::class,
				),
			);
		}
		return array();
	}
}
