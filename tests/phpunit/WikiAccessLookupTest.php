<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\WikiFarm\AccessControl\WikiAccessLookup;
use BlueSpice\WikiFarm\InstanceEntity;
use MediaWiki\Config\HashConfig;
use PHPUnit\Framework\TestCase;
use Wikimedia\Rdbms\ILoadBalancer;
use Wikimedia\Rdbms\IMaintainableDatabase;
use Wikimedia\Rdbms\SelectQueryBuilder;

/**
 * @covers \BlueSpice\WikiFarm\AccessControl\WikiAccessLookup
 */
class WikiAccessLookupTest extends TestCase {

	/**
	 * @covers \BlueSpice\WikiFarm\AccessControl\WikiAccessLookup::getAccessLevelForInstance
	 */
	public function testGetAccessLevelForInstanceOnWebDoesNotCheckTable(): void {
		$db = $this->createDbMock( (object)[ 'wal_level' => 'public' ] );
		$db->expects( $this->never() )->method( 'tableExists' );

		$lookup = $this->createLookup( $db, false );
		$this->assertSame( 'public', $lookup->getAccessLevelForInstance( $this->createInstance() ) );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\AccessControl\WikiAccessLookup::getAccessLevelForInstance
	 */
	public function testGetAccessLevelForInstanceOnCliChecksTable(): void {
		$db = $this->createDbMock( (object)[ 'wal_level' => 'protected' ] );
		$db->expects( $this->once() )->method( 'tableExists' )
			->with( 'wiki_access_levels' )
			->willReturn( true );

		$lookup = $this->createLookup( $db, true );
		$this->assertSame( 'protected', $lookup->getAccessLevelForInstance( $this->createInstance() ) );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\AccessControl\WikiAccessLookup::getAccessLevelForInstance
	 */
	public function testGetAccessLevelForInstanceOnCliWithoutTable(): void {
		$db = $this->createDbMock( false );
		$db->method( 'tableExists' )->willReturn( false );
		$db->expects( $this->never() )->method( 'selectRow' );

		$lookup = $this->createLookup( $db, true );
		$this->assertSame( 'private', $lookup->getAccessLevelForInstance( $this->createInstance() ) );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\AccessControl\WikiAccessLookup::getAccessLevelForInstance
	 */
	public function testGetAccessLevelForInstanceFallsBackToLegacyLevel(): void {
		$db = $this->createDbMock( false );

		$lookup = $this->createLookup( $db, false );
		$instance = $this->createInstance( [ 'wgWikiFarmInitialAccessLevel' => 'protected' ] );
		$this->assertSame( 'protected', $lookup->getAccessLevelForInstance( $instance ) );
	}

	/**
	 * @param \stdClass|false $row
	 * @return IMaintainableDatabase
	 */
	private function createDbMock( $row ): IMaintainableDatabase {
		$db = $this->createMock( IMaintainableDatabase::class );
		$db->method( 'newSelectQueryBuilder' )->willReturnCallback( static function () use ( $db ) {
			return new SelectQueryBuilder( $db );
		} );
		$db->method( 'selectRow' )->willReturn( $row );
		return $db;
	}

	/**
	 * @param IMaintainableDatabase $db
	 * @param bool $isCli
	 * @return WikiAccessLookup
	 */
	private function createLookup( IMaintainableDatabase $db, bool $isCli ): WikiAccessLookup {
		$lb = $this->createMock( ILoadBalancer::class );
		$lb->method( 'getConnection' )->willReturn( $db );
		return new class( $lb, new HashConfig( [] ), $isCli ) extends WikiAccessLookup {
			public function __construct( ILoadBalancer $lb, HashConfig $config, private readonly bool $cli ) {
				parent::__construct( $lb, $config );
			}

			protected function isCli(): bool {
				return $this->cli;
			}
		};
	}

	/**
	 * @param array $config
	 * @return InstanceEntity
	 */
	private function createInstance( array $config = [] ): InstanceEntity {
		$instance = $this->createMock( InstanceEntity::class );
		$instance->method( 'getId' )->willReturn( 'inst-1' );
		$instance->method( 'getConfig' )->willReturn( $config );
		return $instance;
	}
}
