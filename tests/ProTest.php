<?php
/**
 * @package WhereToBuyPro
 */

use PHPUnit\Framework\TestCase;
use WhereToBuyPro\Admin\CloakField;
use WhereToBuyPro\DeadLinks;
use WhereToBuyPro\NetworkStores;

final class ProTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['wtbp_test_options'] = array();
	}

	public function test_amazon_is_not_cloaked_by_default(): void {
		$this->assertFalse( CloakField::allowed( array( 'id' => 'amazon', 'domains' => 'amazon.com' ) ) );
		$this->assertFalse( CloakField::allowed( array( 'id' => 'my-books', 'domains' => 'amzn.to, amazon.co.uk' ) ) );
		$this->assertTrue( CloakField::allowed( array( 'id' => 'walmart', 'domains' => 'walmart.com' ) ) );
		$this->assertTrue( CloakField::allowed( array( 'id' => 'shop', 'domains' => 'notamazon.com' ) ) );
	}

	public function test_amazon_can_be_switched_on(): void {
		$GLOBALS['wtbp_test_options']['wtbp_settings'] = array( 'cloak_amazon' => 1 );
		$this->assertTrue( CloakField::allowed( array( 'id' => 'amazon', 'domains' => 'amazon.com' ) ) );
	}

	public function test_network_stores(): void {
		$this->assertSame( 'warriorplus', NetworkStores::storeIdFor( 'warriorplus' ) );
		$this->assertSame( 'jvzoo', NetworkStores::storeIdFor( 'jvzoo' ) );
		$this->assertSame( '', NetworkStores::storeIdFor( '' ) );
		$this->assertStringContainsString( 'jvz9.com', NetworkStores::definitions()['jvzoo']['domains'] );
	}

	public function test_email_groups_problems_by_item(): void {
		$problems = array(
			array( 'item_id' => 5, 'title' => 'AI Video Maker', 'store' => 'WarriorPlus', 'reason' => 'The offer has ended.', 'cloaked' => true ),
			array( 'item_id' => 5, 'title' => 'AI Video Maker', 'store' => 'JVZoo', 'reason' => 'No link.', 'cloaked' => false ),
			array( 'item_id' => 9, 'title' => 'Atomic Habits', 'store' => 'Walmart', 'reason' => 'Doesn’t go to Walmart.', 'cloaked' => false ),
		);
		$body = DeadLinks::body( $problems );
		$this->assertSame( 1, substr_count( $body, 'AI Video Maker' ) );
		$this->assertStringContainsString( '  - WarriorPlus: The offer has ended.', $body );
		$this->assertStringContainsString( 'post.php?post=9&action=edit', $body );
		$this->assertSame( '[Test Site] Where to Buy: 3 store links need attention', DeadLinks::subject( $problems ) );
		$this->assertSame( '[Test Site] Where to Buy: 1 store link needs attention', DeadLinks::subject( array_slice( $problems, 0, 1 ) ) );
		$this->assertStringContainsString( 'all store links are working', DeadLinks::subject( array() ) );
	}
}
