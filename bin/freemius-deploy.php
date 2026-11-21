<?php
/**
 * Upload a release zip to Freemius (Deployment), for the release workflow.
 *
 *   php bin/freemius-deploy.php <zip> <version> [--release-mode=pending|beta|released] [--sandbox] [--check]
 *
 * --check only confirms the keys work and lists the versions already on Freemius; nothing is uploaded.
 *
 * Needs the developer keys from Freemius → My Profile (not the product's keys), in environment
 * variables: FREEMIUS_DEV_ID, FREEMIUS_DEV_PUBLIC_KEY, FREEMIUS_DEV_SECRET_KEY. The product ID is
 * read from src/Licence.php.
 *
 * Requests are signed the same way as Freemius's PHP SDK (freemius/freemius-php-sdk), but sent
 * with certificate checking on, and any failure stops with an error instead of being ignored.
 * If the version is already on Freemius, nothing is uploaded and the script succeeds, so a
 * release workflow can be re-run safely.
 *
 * @package WhereToBuyPro
 */

declare(strict_types=1);

namespace WhereToBuyPro\Deploy;

const API = 'https://api.freemius.com';
const SANDBOX_API = 'https://sandbox-api.freemius.com';

final class FreemiusApi {

	public function __construct(
		private string $devId,
		private string $publicKey,
		private string $secretKey,
		private bool $sandbox = false,
		private string $base = '',
	) {}

	/** The Authorization, Date and Content-MD5 headers for a request, as Freemius's SDK signs them. */
	public static function sign( string $method, string $path, string $contentType, string $jsonBody, string $id, string $public, string $secret, int $now ): array {
		$date = gmdate( 'r', $now );
		$md5  = ( in_array( $method, array( 'POST', 'PUT' ), true ) && '' !== $jsonBody ) ? md5( $jsonBody ) : '';
		$hmac = hash_hmac( 'sha256', implode( "\n", array( $method, $md5, $contentType, $date, $path ) ), $secret );
		$sig  = str_replace( '=', '', strtr( base64_encode( $hmac ), '+/', '-_' ) );

		$headers = array( 'Date: ' . $date, 'Authorization: FS ' . $id . ':' . $public . ':' . $sig );
		if ( '' !== $md5 ) {
			$headers[] = 'Content-MD5: ' . $md5;
		}
		return $headers;
	}

	/** GET or PUT (JSON) a developer-scope path such as "plugins/123/tags.json". */
	public function json( string $method, string $path, ?array $data = null ): object {
		$body = null === $data ? '' : (string) json_encode( $data );
		return $this->request( $method, $path, 'application/json', $body, $body );
	}

	/** POST a file as multipart form data. */
	public function upload( string $path, string $field, string $file ): object {
		$boundary = '----wtbt' . bin2hex( random_bytes( 8 ) );
		$body     = '--' . $boundary . "\r\n"
			. 'Content-Disposition: form-data; name="' . $field . '"; filename="' . basename( $file ) . '"' . "\r\n"
			. "Content-Type: application/zip\r\n\r\n"
			. file_get_contents( $file ) . "\r\n"
			. '--' . $boundary . "--\r\n";
		return $this->request( 'POST', $path, 'multipart/form-data; boundary=' . $boundary, $body, '' );
	}

	private function request( string $method, string $path, string $contentType, string $body, string $signedJson ): object {
		$resource = '/v1/developers/' . $this->devId . '/' . ltrim( $path, '/' );
		$headers  = self::sign( $method, $resource, $contentType, $signedJson, $this->devId, $this->publicKey, $this->secretKey, time() );
		$headers[] = 'Content-Type: ' . $contentType;
		$headers[] = 'Expect:';

		$ch = curl_init( ( '' !== $this->base ? $this->base : ( $this->sandbox ? SANDBOX_API : API ) ) . $resource );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_HTTPHEADER     => $headers,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 15,
				CURLOPT_TIMEOUT        => 300,
				CURLOPT_USERAGENT      => 'where-to-buy-pro-deploy',
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			)
		);
		if ( 'GET' !== $method ) {
			curl_setopt( $ch, CURLOPT_POSTFIELDS, $body );
		}
		$raw    = curl_exec( $ch );
		$status = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		$error  = curl_error( $ch );

		if ( false === $raw ) {
			throw new \RuntimeException( "Couldn't reach Freemius: {$error}" );
		}
		$decoded = json_decode( (string) $raw );
		if ( $status >= 400 || ( is_object( $decoded ) && isset( $decoded->error ) ) ) {
			$message = is_object( $decoded ) && isset( $decoded->error->message ) ? $decoded->error->message : substr( (string) $raw, 0, 300 );
			throw new \RuntimeException( "Freemius said no ({$method} {$path}, HTTP {$status}): {$message}" );
		}
		if ( ! is_object( $decoded ) ) {
			throw new \RuntimeException( "Freemius sent an unexpected reply ({$method} {$path}, HTTP {$status}): " . substr( (string) $raw, 0, 300 ) );
		}
		return $decoded;
	}
}

function fail( string $message ): never {
	fwrite( STDERR, ( getenv( 'GITHUB_ACTIONS' ) ? '::error::' : 'Error: ' ) . $message . "\n" );
	exit( 1 );
}

function main( array $argv ): void {
	$args  = array_values( array_filter( array_slice( $argv, 1 ), static fn( $a ) => ! str_starts_with( $a, '--' ) ) );
	$flags = array_filter( array_slice( $argv, 1 ), static fn( $a ) => str_starts_with( $a, '--' ) );
	$check = in_array( '--check', $flags, true );
	$mode  = 'pending';
	foreach ( $flags as $flag ) {
		if ( str_starts_with( $flag, '--release-mode=' ) ) {
			$mode = substr( $flag, 15 );
		} elseif ( ! in_array( $flag, array( '--check', '--sandbox' ), true ) ) {
			fail( "Unknown option {$flag}" );
		}
	}
	if ( ! in_array( $mode, array( 'pending', 'beta', 'released' ), true ) ) {
		fail( "--release-mode must be pending, beta or released, not {$mode}" );
	}
	[ $zip, $version ] = $args + array( '', '' );
	if ( ! $check && ( '' === $zip || '' === $version ) ) {
		fail( 'Usage: php bin/freemius-deploy.php <zip> <version> [--release-mode=pending|beta|released] [--sandbox] [--check]' );
	}
	if ( ! $check && ! is_file( $zip ) ) {
		fail( "No zip at {$zip}" );
	}

	$keys = array();
	foreach ( array( 'FREEMIUS_DEV_ID', 'FREEMIUS_DEV_PUBLIC_KEY', 'FREEMIUS_DEV_SECRET_KEY' ) as $name ) {
		$keys[ $name ] = trim( (string) getenv( $name ) );
		if ( '' === $keys[ $name ] ) {
			fail( "{$name} isn't set." );
		}
	}
	$licence = (string) file_get_contents( dirname( __DIR__ ) . '/src/Licence.php' );
	if ( ! preg_match( "/public const ID = '(\d+)';/", $licence, $m ) ) {
		fail( 'No Freemius product ID in src/Licence.php.' );
	}
	$product = $m[1];

	$api  = new FreemiusApi( $keys['FREEMIUS_DEV_ID'], $keys['FREEMIUS_DEV_PUBLIC_KEY'], $keys['FREEMIUS_DEV_SECRET_KEY'], in_array( '--sandbox', $flags, true ) );
	$tags = $api->json( 'GET', "plugins/{$product}/tags.json" )->tags ?? array();
	$have = array_map( static fn( $t ) => (string) $t->version, $tags );

	if ( $check ) {
		echo "Keys work. Versions on Freemius for product {$product}: " . ( $have ? implode( ', ', $have ) : 'none yet' ) . "\n";
		return;
	}
	if ( in_array( $version, $have, true ) ) {
		echo "Version {$version} is already on Freemius, so nothing was uploaded.\n";
		return;
	}

	$tag = $api->upload( "plugins/{$product}/tags.json", 'file', $zip );
	if ( ! isset( $tag->id ) ) {
		fail( 'Freemius accepted the upload but returned no version ID.' );
	}
	if ( (string) ( $tag->version ?? '' ) !== $version ) {
		fail( "Freemius read the zip as version {$tag->version}, not {$version}." );
	}
	$api->json( 'PUT', "plugins/{$product}/tags/{$tag->id}.json", array( 'release_mode' => $mode ) );

	echo "Uploaded {$version} to Freemius as " . ( 'pending' === $mode ? 'pending: release it in Freemius → Deployment.' : $mode . '.' ) . "\n";
}

if ( realpath( $_SERVER['SCRIPT_FILENAME'] ?? '' ) === __FILE__ ) {
	try {
		main( $argv );
	} catch ( \Throwable $e ) {
		fail( $e->getMessage() );
	}
}
