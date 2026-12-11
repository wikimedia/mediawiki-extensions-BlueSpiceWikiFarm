<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\WikiFarm\ColorUtils;
use BlueSpice\WikiFarm\InstanceStore;
use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use BlueSpice\WikiFarm\RootInstanceColorLookup;
use BlueSpice\WikiFarm\RootInstanceEntity;
use JsonException;
use MediaWiki\Config\HashConfig;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use Wikimedia\Rdbms\Database;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @covers \BlueSpice\WikiFarm\RootInstanceColorLookup
 * @covers \BlueSpice\WikiFarm\RootInstanceEntity
 */
class RootInstanceColorLookupTest extends TestCase {

	public function testStoreUsesManagementSettingsForBothRootAliases() {
		$factory = $this->newFactory( '"#D6BD1A"' );
		$factory->method( 'getFarmConfig' )->willReturn( new HashConfig( [
			'managementDBname' => 'main',
			'managementDBprefix' => 'prefix_',
			'managementDBmwschema' => null,
			'rootInstanceWikiId' => 'main-prefix_',
		] ) );
		$store = new InstanceStore( $factory );
		foreach ( [ 'w', 'wiki' ] as $path ) {
			$root = $store->getInstanceByPath( $path );
			$this->assertInstanceOf( RootInstanceEntity::class, $root );
			$this->assertSame( 'main', $root->getDbName() );
			$this->assertSame( 'prefix_', $root->getDbPrefix() );
			$this->assertSame( [ 'background' => '#D6BD1A', 'lightText' => false ],
				$root->getMetadata()['instanceColor'] );
		}
	}

	/**
	 * @dataProvider provideColors
	 */
	public function testColor( $stored, array $expected ) {
		$lookup = $this->newLookup( $stored );
		$root = new RootInstanceEntity( 'main', 'prefix_', 'main-prefix_', null, $lookup );
		$this->assertSame( $expected, $root->getMetadata()['instanceColor'] );
		$this->assertSame( $expected, $root->getMetadata()['instanceColor'] );
		$this->assertSame( 'main-prefix_', $root->getWikiId() );
	}

	public static function provideColors(): array {
		return [
			'unset' => [ false, RootInstanceEntity::MAIN_INSTANCE_COLOR ],
			'default' => [ '"#3e5389"', RootInstanceEntity::MAIN_INSTANCE_COLOR ],
			'dark' => [ '"#366F3C"', [ 'background' => '#366F3C', 'lightText' => true ] ],
			'light' => [ '"#D6BD1A"', [ 'background' => '#D6BD1A', 'lightText' => false ] ],
		];
	}

	public function testMissingTableDuringInstallation() {
		$db = $this->createMock( Database::class );
		$db->method( 'tableExists' )->willReturn( false );
		$db->expects( $this->never() )->method( 'newSelectQueryBuilder' );
		$factory = $this->createMock( ManagementDatabaseFactory::class );
		$factory->method( 'getManagementConnection' )->willReturn( $db );
		$lookup = new RootInstanceColorLookup( $factory );
		$this->assertSame( RootInstanceEntity::MAIN_INSTANCE_COLOR, $lookup->getColor() );
	}

	public function testWebRequestDoesNotCheckTable() {
		$factory = $this->newFactory( '"#D6BD1A"' );
		$factory->getManagementConnection()->expects( $this->never() )->method( 'tableExists' );
		$lookup = new class( $factory ) extends RootInstanceColorLookup {
			protected function isCli(): bool {
				return false;
			}
		};
		$this->assertSame( [ 'background' => '#D6BD1A', 'lightText' => false ], $lookup->getColor() );
	}

	public function testConstructionDoesNotAccessDatabase() {
		$factory = $this->createMock( ManagementDatabaseFactory::class );
		$factory->expects( $this->never() )->method( 'getManagementConnection' );
		$root = new RootInstanceEntity( 'main', '', '', null, new RootInstanceColorLookup( $factory ) );
		$this->assertSame( 'w', $root->getPath() );
		$this->assertSame( [], $root->getConfig() );
	}

	public function testRootColorFallsBackWhenLookupThrows() {
		$lookup = $this->createMock( RootInstanceColorLookup::class );
		$lookup->method( 'getColor' )->willThrowException( new UnexpectedValueException() );
		$root = new RootInstanceEntity( 'main', '', '', null, $lookup );

		$this->assertSame( RootInstanceEntity::MAIN_INSTANCE_COLOR, $root->getMetadata()['instanceColor'] );
	}

	/**
	 * @dataProvider provideInvalidColors
	 */
	public function testInvalidStoredColor( string $stored, string $exception ) {
		$lookup = $this->newLookup( $stored );
		$this->expectException( $exception );
		$lookup->getColor();
	}

	public static function provideInvalidColors(): array {
		return [
			'unknown-color' => [ '"#123456"', UnexpectedValueException::class ],
			'css-injection' => [ '"red; display:none"', UnexpectedValueException::class ],
			'wrong-type' => [ '[]', UnexpectedValueException::class ],
			'null' => [ 'null', UnexpectedValueException::class ],
			'invalid-json' => [ '{', JsonException::class ],
		];
	}

	private function newLookup( $stored ): RootInstanceColorLookup {
		return new RootInstanceColorLookup( $this->newFactory( $stored ) );
	}

	private function newFactory( $stored ): ManagementDatabaseFactory {
		$query = $this->createMock( SelectQueryBuilder::class );
		$query->expects( $this->once() )->method( 'select' )->with( 's_value' )->willReturnSelf();
		$query->expects( $this->once() )->method( 'from' )->with( 'bs_settings3' )->willReturnSelf();
		$query->expects( $this->once() )->method( 'where' )
			->with( [ 's_name' => RootInstanceColorLookup::SETTING_NAME ] )->willReturnSelf();
		$query->method( 'caller' )->willReturnSelf();
		$query->expects( $this->once() )->method( 'fetchField' )->willReturn( $stored );

		$db = $this->createMock( Database::class );
		$db->method( 'tableExists' )->willReturn( true );
		$db->expects( $this->once() )->method( 'newSelectQueryBuilder' )->willReturn( $query );
		$factory = $this->createMock( ManagementDatabaseFactory::class );
		$factory->method( 'getManagementConnection' )->willReturn( $db );
		return $factory;
	}

	public function testLightRootColorContrast() {
		$root = new RootInstanceEntity( 'main', '', '', null, $this->newLookup( '"#D6BD1A"' ) );
		$utils = new ColorUtils();
		$foreground = $utils->getInstanceForeground( $root );
		$background = $utils->getLightBackground( '#D6BD1A', false );
		$luminance = static function ( string $hex ): float {
			$rgb = array_map( static function ( $channel ) {
				$value = hexdec( $channel ) / 255;
				return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
			}, str_split( substr( $hex, 1 ), 2 ) );
			return $rgb[0] * 0.2126 + $rgb[1] * 0.7152 + $rgb[2] * 0.0722;
		};
		$light = $luminance( $background );
		$dark = $luminance( $foreground );
		$this->assertGreaterThanOrEqual( 4.5, ( max( $light, $dark ) + 0.05 ) / ( min( $light, $dark ) + 0.05 ) );
	}
}
