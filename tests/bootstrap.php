<?php
/**
 * Unit test bootstrap: WordPress isn't loaded, so stand in for the few functions the tested code calls.
 *
 * @package WhereToBuyPro
 */

require dirname( __DIR__ ) . '/vendor-prefixed/autoload.php';
require dirname( __DIR__ ) . '/vendor/autoload.php';

$GLOBALS['wtbp_test_options'] = array();

function __( string $text, string $domain = 'default' ): string { // phpcs:ignore
	return $text;
}
function _n( string $one, string $many, int $n, string $domain = 'default' ): string { // phpcs:ignore
	return 1 === $n ? $one : $many;
}
function get_option( string $name, $default = false ) { // phpcs:ignore
	return $GLOBALS['wtbp_test_options'][ $name ] ?? $default;
}
function admin_url( string $path = '' ): string { // phpcs:ignore
	return 'https://example.test/wp-admin/' . $path;
}
function get_bloginfo( string $show = '' ): string { // phpcs:ignore
	return 'Test Site';
}
function wp_specialchars_decode( string $text, $quote = 0 ): string { // phpcs:ignore
	return htmlspecialchars_decode( $text, ENT_QUOTES );
}
function sanitize_key( string $key ): string { // phpcs:ignore
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
}
function sanitize_text_field( string $text ): string { // phpcs:ignore
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $text ) ) );
}
function remove_accents( string $text ): string { // phpcs:ignore
	return $text;
}
function wp_strip_all_tags( string $text ): string { // phpcs:ignore
	return trim( strip_tags( $text ) );
}
