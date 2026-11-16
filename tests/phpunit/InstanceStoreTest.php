<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\WikiFarm\DirectInstanceStore;
use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\InstanceStore;
use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use BlueSpice\WikiFarm\RootInstanceEntity;
use DateTime;
use InvalidArgumentException;
use MediaWiki\Config\Config;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\IDatabase;

/**
 * @covers \BlueSpice\WikiFarm\InstanceStore
 * @covers \BlueSpice\WikiFarm\DirectInstanceStore
 */
class InstanceStoreTest extends TestCase {
	/**
	 * @covers \BlueSpice\WikiFarm\InstanceStore::store
	 * @dataProvider provideStoreData
	 * @param InstanceEntity $entity
	 * @param bool $queryRes
	 * @param array $expected
	 * @return void
	 */
	public function testStore( InstanceEntity $entity, bool $queryRes, array $expected ) {
		$dbMock = $this->getMockBuilder( IDatabase::class )
			->addMethods( [ 'tableExists' ] )
			->getMockForAbstractClass();
		$dbMock->expects( $this->once() )->method( $expected['method'] )->with( ...$expected['data'] );
		$dbMock->method( 'tableExists' )->willReturn( true );
		$dbMock->method( 'timestamp' )->willReturnCallback( static function ( $value ) {
			return $value;
		} );
		$dbMock->method( 'getType' )->willReturn( 'mysql' );

		$queryResMock = $queryRes ? new FakeResultWrapper( [
			(object)$entity->dbSerialize()
		] ) : new FakeResultWrapper( [] );
		$selectQueryMock = $this->createMock( \Wikimedia\Rdbms\SelectQueryBuilder::class );
		$selectQueryMock->expects( $this->exactly( 2 ) )->method( 'from' )
			->with( 'simple_farmer_instances' )
			->willReturnSelf();
		$selectQueryMock->expects( $this->exactly( 2 ) )->method( 'select' )
			->with( '*' )
			->willReturnSelf();
		$selectQueryMock->expects( $this->once() )->method( 'where' )
			->willReturnSelf();
		$selectQueryMock->expects( $this->exactly( 2 ) )->method( 'caller' )
			->willReturnSelf();
		$selectQueryMock->expects( $this->once() )->method( 'fetchResultSet' )
			->willReturn( $queryResMock );
		$dbMock->method( 'newSelectQueryBuilder' )->willReturn( $selectQueryMock );

		$managementDBFactoryMock = $this->createMock( ManagementDatabaseFactory::class );
		$managementDBFactoryMock->method( 'getManagementConnection' )->willReturn( $dbMock );

		$store = new InstanceStore( $managementDBFactoryMock );
		$store->store( $entity );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\InstanceStore::getInstanceById
	 * @covers \BlueSpice\WikiFarm\InstanceStore::getInstanceByPath
	 * @covers \BlueSpice\WikiFarm\InstanceStore::getInstanceByIdOrPath
	 * @return void
	 */
	public function testGetInstance() {
		$queryResMock = new FakeResultWrapper( [ (object)$this->getEntity()->dbSerialize() ] );
		$dbMock = $this->getMockBuilder( IDatabase::class )
			->addMethods( [ 'tableExists' ] )
			->getMockForAbstractClass();
		$selectQueryMock = $this->createMock( \Wikimedia\Rdbms\SelectQueryBuilder::class );
		$selectQueryMock->method( 'from' )->willReturnSelf();
		$selectQueryMock->method( 'select' )->willReturnSelf();
		$selectQueryMock->method( 'where' )->willReturnSelf();
		$selectQueryMock->method( 'caller' )->willReturnSelf();
		$selectQueryMock->method( 'options' )->willReturnSelf();
		$selectQueryMock->expects( $this->exactly( 5 ) )->method( 'fetchResultSet' )->willReturn( $queryResMock );
		$dbMock->expects( $this->exactly( 5 ) )->method( 'newSelectQueryBuilder' )->willReturn( $selectQueryMock );

		$dbMock->method( 'tableExists' )->willReturn( true );

		$managementDBFactoryMock = $this->createMock( ManagementDatabaseFactory::class );
		$managementDBFactoryMock->method( 'getManagementConnection' )->willReturn( $dbMock );

		$store = new InstanceStore( $managementDBFactoryMock );
		$instance = $store->getInstanceById( '1234567891123456' );
		$this->assertInstanceOf( InstanceEntity::class, $instance );
		$this->assertSame( 'dummyPath', $instance->getPath() );
		$this->assertNull( $store->getInstanceById( '123' ) );
		$queryResMock->rewind();

		$instance = $store->getInstanceByPath( 'dummyPath' );
		$this->assertInstanceOf( InstanceEntity::class, $instance );
		$this->assertSame( 'dummyPath', $instance->getPath() );
		$queryResMock->rewind();

		$instance = $store->getInstanceByPath( 'w' );
		$this->assertInstanceOf( RootInstanceEntity::class, $instance );

		$instance = $store->getInstanceByIdOrPath( 'dummyPath' );
		$this->assertInstanceOf( InstanceEntity::class, $instance );
		$this->assertSame( 'dummyPath', $instance->getPath() );
		$queryResMock->rewind();

		$instance = $store->getInstanceByAny( 'dummyPath' );
		$this->assertInstanceOf( InstanceEntity::class, $instance );
		$this->assertSame( 'dummyPath', $instance->getPath() );
	}

	/**
	 * @dataProvider provideInterwikiPrefixes
	 * @param string $prefix
	 * @param bool $found
	 */
	public function testGetInstanceByInterwiki( string $prefix, bool $found ) {
		$entity = $this->getEntity();
		$entity->setPath( 'TW' );
		$store = $this->getMockBuilder( InstanceStore::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getAllInstances' ] )
			->getMock();
		$store->expects( $this->once() )->method( 'getAllInstances' )->willReturn( [ $entity ] );

		$this->assertSame( $found ? $entity : null, $store->getInstanceByInterwiki( $prefix ) );
		$this->assertSame( 'TW', $entity->getPath() );
	}

	public static function provideInterwikiPrefixes(): array {
		return [
			'lowercase-prefix-uppercase-path' => [ 'wiki-tw', true ],
			'uppercase-prefix-uppercase-path' => [ 'WIKI-TW', true ],
			'unknown-prefix' => [ 'wiki-unknown', false ],
			'path-is-not-an-interwiki-prefix' => [ 'TW', false ],
		];
	}

	public function testGetRootInstanceByInterwiki() {
		$root = $this->createMock( RootInstanceEntity::class );
		$store = $this->getMockBuilder( InstanceStore::class )
			->disableOriginalConstructor()
			->onlyMethods( [ 'getInstanceByPath', 'getAllInstances' ] )
			->getMock();
		$store->expects( $this->once() )->method( 'getInstanceByPath' )->with( 'w' )->willReturn( $root );
		$store->expects( $this->never() )->method( 'getAllInstances' );

		$this->assertSame( $root, $store->getInstanceByInterwiki( 'w' ) );
	}

	/**
	 * @return void
	 */
	public function getRemoveEntry() {
		$dbMock = $this->createMock( IDatabase::class );
		$dbMock->expects( $this->once() )->method( 'delete' )->with(
			'simple_farmer_instances',
			[ 'sfi_id' => 1234567891123456 ],
			DirectInstanceStore::class . '::removeEntry'
		);
	}

	/**
	 * @dataProvider provideEmptyData
	 * @covers       \BlueSpice\WikiFarm\InstanceStore::newEmptyInstance
	 * @covers       \BlueSpice\WikiFarm\InstanceStore::generateId
	 * @return void
	 * @throws RandomException
	 */
	public function testNewEmptyInstance( string $path, array $config, ?array $expected ) {
		$dbMock = $this->createMock( IDatabase::class );
		$managementDBFactoryMock = $this->createMock( ManagementDatabaseFactory::class );
		$managementDBFactoryMock->method( 'getManagementConnection' )->willReturn( $dbMock );
		$store = new InstanceStore( $managementDBFactoryMock );
		if ( $expected === null ) {
			$this->expectException( InvalidArgumentException::class );
		}
		$configMock = $this->createMock( Config::class );
		$configMock->method( 'get' )->willReturnCallback( static function ( $key ) use ( $config ) {
			return $config[$key] ?? null;
		} );
		$instance = $store->newEmptyInstance( $path, $configMock );
		if ( is_array( $expected ) ) {
			$this->assertInstanceOf( InstanceEntity::class, $instance );
			$this->assertNotEmpty( preg_match( $expected['db'], $instance->getDbName() ) );
			$this->assertNotEmpty( preg_match( $expected['prefix'], $instance->getDbPrefix() ) );
		}
	}

	public function provideEmptyData() {
		return [
			'valid-shared' => [
				'path' => 'dummyPath',
				'config' => [
					'useSharedDB' => true,
					'sharedDBname' => 'dummySharedDBName',
				],
				'expected' => [
					'db' => '/dummySharedDBName/',
					'prefix' => '/^.{8}_$/',
				]
			],
			'valid-separate' => [
				'path' => 'dummyPath',
				'config' => [
					'useSharedDB' => false,
					'sharedDBname' => 'dummySharedDBName',
					'dbPrefix' => 'sfr_'
				],
				'expected' => [
					'db' => '/^sfr_.{8}$/',
					'prefix' => '//',
				]
			]
		];
	}

	/**
	 * @return array[]
	 */
	public function provideStoreData(): array {
		$entity = $this->getEntity();
		$insertData = $entity->dbSerialize();
		$insertData['sfi_database_type'] = 'mysql';
		$updateData = $entity->dbSerialize();
		unset( $updateData['sfi_id'] );
		$updateData['sfi_database_type'] = 'mysql';

		return [
			'new-instance' => [
				'entity' => $entity,
				'queryRes' => false,
				'expected' => [
					'method' => 'insert',
					'data' => [
						'simple_farmer_instances',
						$insertData,
						DirectInstanceStore::class . '::store'
					]
				]
			],
			'existing-instance' => [
				'entity' => $entity,
				'queryRes' => true,
				'expected' => [
					'method' => 'update',
					'data' => [
						'simple_farmer_instances',
						$updateData,
						[ 'sfi_id' => '1234567891123456' ],
						DirectInstanceStore::class . '::store'
					]
				]
			]
		];
	}

	/**
	 * @return InstanceEntity
	 */
	private function getEntity(): InstanceEntity {
		return new InstanceEntity(
			id: '1234567891123456',
			path: 'dummyPath',
			displayName: 'dummyName',
			created: DateTime::createFromFormat( 'YmdHis', '20240101101010' ),
			updated: DateTime::createFromFormat( 'YmdHis', '20240101101011' ),
			status: InstanceEntity::STATUS_INIT,
			dbName: 'dummyDbName',
			dbPrefix: 'dummyDbPrefix',
			dbSchemaName: null,
			metadata: [ 'group' => 'dummyGroup', 'keywords' => [ 'dummyKeyword' ], 'desc' => 'dummyDesc' ],
			config: [ 'dummyKey' => 'dummyValue' ]
		);
	}
}
