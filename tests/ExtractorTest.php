<?php
/**
 * @package WhereToBuyPro
 */

use PHPUnit\Framework\TestCase;
use WhereToBuyPro\Extractor;

final class ExtractorTest extends TestCase {

	private const STORES = array(
		array( 'id' => 'amazon', 'domains' => 'amazon.com, amzn.to' ),
		array( 'id' => 'amazon-uk', 'domains' => 'amazon.co.uk' ),
		array( 'id' => 'warriorplus', 'domains' => 'warriorplus.com, wplus.net' ),
		array( 'id' => 'shop', 'domains' => 'shop.example.com' ),
		array( 'id' => 'example', 'domains' => 'https://example.com' ),
		array( 'id' => 'anything', 'domains' => '' ),
	);

	public function test_match_store_by_domain(): void {
		$this->assertSame( 'amazon', Extractor::matchStore( self::STORES, 'https://www.amazon.com/dp/B000' ) );
		$this->assertSame( 'amazon', Extractor::matchStore( self::STORES, 'https://amzn.to/abc' ) );
		$this->assertSame( 'amazon-uk', Extractor::matchStore( self::STORES, 'https://www.amazon.co.uk/dp/B000' ) );
		$this->assertSame( 'warriorplus', Extractor::matchStore( self::STORES, 'https://warriorplus.com/o2/a/xyz/0' ) );
	}

	public function test_most_specific_domain_wins(): void {
		$this->assertSame( 'shop', Extractor::matchStore( self::STORES, 'https://shop.example.com/item' ) );
		$this->assertSame( 'example', Extractor::matchStore( self::STORES, 'https://www.example.com/item' ) );
	}

	public function test_no_match(): void {
		$this->assertSame( '', Extractor::matchStore( self::STORES, 'https://notamazon.com/x' ) );
		$this->assertSame( '', Extractor::matchStore( self::STORES, 'not a url' ) );
		$this->assertSame( '', Extractor::matchStore( array(), 'https://amazon.com' ) );
	}

	public function test_amazon_images(): void {
		$this->assertTrue( Extractor::isAmazonImage( 'https://m.media-amazon.com/images/I/71abc.jpg' ) );
		$this->assertTrue( Extractor::isAmazonImage( 'https://images-na.ssl-images-amazon.com/images/I/x.jpg' ) );
		$this->assertTrue( Extractor::isAmazonImage( 'https://www.amazon.co.uk/x.jpg' ) );
		$this->assertFalse( Extractor::isAmazonImage( 'https://bookbloom.net/cover.png' ) );
		$this->assertFalse( Extractor::isAmazonImage( 'https://notamazon.com/x.jpg' ) );
	}

	public function test_notes_as_plain_text(): void {
		$this->assertSame( "One.\n\nTwo & three.", Extractor::plainText( "<p>One.</p>\n<p>Two &amp; three.</p>" ) );
		$this->assertSame( "Great lamp. Review\nBright\nWarm", Extractor::plainText( '<p>Great lamp. <a href="#">Review</a></p><ul><li>Bright</li><li>Warm</li></ul>' ) );
		$this->assertSame( "Line one\nline two", Extractor::plainText( 'Line one<br>line two' ) );
	}
}
