<?php
/**
 * @package WhereToBuyPro
 */

use PHPUnit\Framework\TestCase;
use WhereToBuyPro\ImageRoles;

final class ImageRolesTest extends TestCase {

	public function test_primary_is_always_first_and_kept(): void {
		$roles = ImageRoles::sanitize( array( array( 'name' => 'Banner' ) ) );
		$this->assertSame( array( 'primary', 'banner' ), array_column( $roles, 'id' ) );
		$this->assertSame( array( 'primary' ), array_column( ImageRoles::sanitize( 'junk' ), 'id' ) );
	}

	public function test_primary_keeps_its_size_and_can_not_be_duplicated(): void {
		$roles = ImageRoles::sanitize(
			array(
				array( 'name' => 'Banner' ),
				array( 'id' => 'primary', 'rule' => 'min', 'width' => '600', 'height' => '' ),
			)
		);
		$this->assertSame( 'primary', $roles[0]['id'] );
		$this->assertSame( array( 'min', 600, 0 ), array( $roles[0]['rule'], $roles[0]['width'], $roles[0]['height'] ) );
		$this->assertCount( 2, $roles );
	}

	public function test_new_roles_get_unique_ids_and_old_ids_stay(): void {
		$roles = ImageRoles::sanitize(
			array(
				array( 'id' => 'banner', 'name' => 'Wide banner' ),
				array( 'name' => 'Banner' ),
				array( 'name' => 'Primary' ),
				array( 'name' => '   ' ),
				array( 'name' => 'Square Icon' ),
			)
		);
		$this->assertSame( array( 'primary', 'banner', 'banner-2', 'primary-2', 'square-icon' ), array_column( $roles, 'id' ) );
		$this->assertSame( 'Wide banner', $roles[1]['name'] );
	}

	public function test_incomplete_sizes_fall_back_to_any(): void {
		$roles = ImageRoles::sanitize(
			array(
				array( 'name' => 'A', 'rule' => 'exact', 'width' => 512, 'height' => 0 ),
				array( 'name' => 'B', 'rule' => 'min', 'width' => 0, 'height' => 0 ),
				array( 'name' => 'C', 'rule' => 'any', 'width' => 300, 'height' => 300 ),
				array( 'name' => 'D', 'rule' => 'exact', 'width' => 512, 'height' => 512 ),
				array( 'name' => 'E', 'rule' => 'bogus', 'width' => -5, 'height' => 99999 ),
			)
		);
		$this->assertSame( array( 'any', 'any', 'any', 'exact', 'any' ), array_column( array_slice( $roles, 1 ), 'rule' ) );
		$this->assertSame( array( 0, 0 ), array( $roles[3]['width'], $roles[3]['height'] ) );
		$this->assertSame( array( 512, 512 ), array( $roles[4]['width'], $roles[4]['height'] ) );
	}

	public function test_fits(): void {
		$exact = array( 'rule' => 'exact', 'width' => 512, 'height' => 512 );
		$this->assertTrue( ImageRoles::fits( $exact, 512, 512 ) );
		$this->assertFalse( ImageRoles::fits( $exact, 1024, 1024 ) );
		$this->assertFalse( ImageRoles::fits( $exact, 0, 0 ) );

		$min = array( 'rule' => 'min', 'width' => 1200, 'height' => 0 );
		$this->assertTrue( ImageRoles::fits( $min, 1200, 10 ) );
		$this->assertTrue( ImageRoles::fits( $min, 4000, 3000 ) );
		$this->assertFalse( ImageRoles::fits( $min, 1199, 3000 ) );

		$this->assertTrue( ImageRoles::fits( array( 'rule' => 'any', 'width' => 0, 'height' => 0 ), 0, 0 ) );
	}

	public function test_size_text(): void {
		$this->assertSame( 'Exactly 728 × 90', ImageRoles::sizeText( array( 'rule' => 'exact', 'width' => 728, 'height' => 90 ) ) );
		$this->assertSame( 'At least 1200 × any', ImageRoles::sizeText( array( 'rule' => 'min', 'width' => 1200, 'height' => 0 ) ) );
		$this->assertSame( '', ImageRoles::sizeText( array( 'rule' => 'any', 'width' => 0, 'height' => 0 ) ) );
	}
}
