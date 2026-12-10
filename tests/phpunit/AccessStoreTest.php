<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\Config;
use BlueSpice\WikiFarm\AccessControl\GroupAccessStore;
use BlueSpice\WikiFarm\AccessControl\GroupRoleQuery;
use BlueSpice\WikiFarm\AccessControl\InstanceGroupCreator;
use BlueSpice\WikiFarm\AccessControl\WikiAccessLookup;
use BlueSpice\WikiFarm\DirectInstanceStore;
use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use MediaWiki\User\UserIdentity;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Wikimedia\Rdbms\IDatabase;

/**
 * @covers \BlueSpice\WikiFarm\AccessControl\AccessStore
 */
class AccessStoreTest extends TestCase {

	/**
	 * @covers \BlueSpice\WikiFarm\AccessControl\AccessStore::userHasRoleOnInstance
	 */
	public function testUserHasRoleOnInstance() {
		$storeMock = $this->createMock( DirectInstanceStore::class );
		$storeMock->method( 'getInstancePathsQuick' )->willReturn( [ 'Test1', 'Test2' ] );

		$creator = new InstanceGroupCreator( $storeMock, $this->getFarmConfigMock() );

		$dbMock = $this->createMock( IDatabase::class );
		$dbMock->method( 'makeList' )->willReturnCallback( static function ( $list ) {
			return implode( ',', $list );
		} );
		$expectedGlobalGroups = [
			'wiki__global_reader',
			'wiki__global_editor',
			'wiki__global_reviewer',
			'wiki__global_admin',
		];
		$expectedGroupsToCheckTest1 = [
			'wiki_Test1_reader',
			'wiki_Test1_editor',
			'wiki_Test1_reviewer',
			'wiki_Test1_admin',
			...$expectedGlobalGroups
		];
		$expectedGroupsToCheckTest2 = [
			'wiki_Test2_reader',
			'wiki_Test2_editor',
			'wiki_Test2_reviewer',
			'wiki_Test2_admin',
			...$expectedGlobalGroups
		];
		$dbMock->expects( $this->once() )
			->method( 'selectRow' )
			->withConsecutive(
				[ 'user_groups', [ 'ug_user' ], [
					'ug_user' => 1, 'ug_group IN (' . implode( ',', $expectedGroupsToCheckTest1 ) . ')'
				] ],
				[ 'user_groups', [ 'ug_user' ], [
					'ug_user' => 1, 'ug_group IN (' . implode( ',', $expectedGroupsToCheckTest2 ) . ')'
				] ]
			)
			->willReturn( (object)[ 'ug_user' => 1 ] );

		// Shared connection, must not be closed (ERM52072)
		$dbMock->expects( $this->never() )->method( 'close' );
		$managementDBFactoryMock = $this->createMock( ManagementDatabaseFactory::class );
		$managementDBFactoryMock->method( 'getSharedUserConnection' )->willReturn( $dbMock );

		$accessStore = new GroupAccessStore(
			$managementDBFactoryMock,
			$creator,
			$this->createMock( GroupRoleQuery::class ),
			$this->createMock( WikiAccessLookup::class ),
			$this->createMock( Config::class )
			);
		$accessStore->userHasRoleOnInstance( $this->getUserMock(), 'reader', $this->getInstanceMock( 'Test1' ) );
		$accessStore->userHasRoleOnInstance( $this->getUserMock(), 'reader', $this->getInstanceMock( 'Test2' ) );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\AccessControl\AccessStore::getInstancePathsWhereUserHasRole
	 */
	public function testGetInstancePathsWhereUserHasRole() {
		$storeMock = $this->createMock( DirectInstanceStore::class );
		$storeMock->method( 'getInstancePathsQuick' )->willReturn( [ 'Test1', 'Test2' ] );
		$creator = new InstanceGroupCreator( $storeMock, $this->getFarmConfigMock() );

		$dbMock = $this->createMock( IDatabase::class );
		$dbMock->expects( $this->once() )
			->method( 'select' )
			->with(
				'user_groups',
				[ 'ug_group' ],
				[ 'ug_user' => 1 ]
			)
			->willReturn( new \Wikimedia\Rdbms\FakeResultWrapper( [
				[ 'ug_group' => 'wiki_Test1_reader' ],
				[ 'ug_group' => 'wiki_Test2_reader' ],
				[ 'ug_group' => 'wiki_Test2_editor' ],
			] ) );
		// Shared connection, must not be closed (ERM52072)
		$dbMock->expects( $this->never() )->method( 'close' );
		$managementDBFactoryMock = $this->createMock( ManagementDatabaseFactory::class );
		$managementDBFactoryMock->method( 'getSharedUserConnection' )->willReturn( $dbMock );

		$accessStore = new GroupAccessStore(
			$managementDBFactoryMock,
			$creator,
			$this->createMock( GroupRoleQuery::class ),
			$this->createMock( WikiAccessLookup::class ),
			$this->createMock( Config::class )
		);
		$paths = $accessStore->getInstancePathsWhereUserHasRole( $this->getUserMock(), 'reader' );
		$this->assertEquals( [ 'Test1', 'Test2' ], $paths );
	}

	/**
	 * @return UserIdentity
	 */
	private function getUserMock() {
		$userMock = $this->createMock( UserIdentity::class );
		$userMock->method( 'getId' )->willReturn( 1 );
		return $userMock;
	}

	/**
	 * @param string $path
	 * @return InstanceEntity
	 */
	private function getInstanceMock( $path ) {
		$instanceMock = $this->createMock( InstanceEntity::class );
		$instanceMock->method( 'getPath' )->willReturn( $path );
		return $instanceMock;
	}

	/**
	 * @return Config|MockObject
	 */
	private function getFarmConfigMock(): Config|MockObject {
		$configMock = $this->createMock( Config::class );
		$configMock->method( 'get' )->willReturnCallback( static function ( $key ) {
			return match ( $key ) {
				'superAccessGroups' => [ 'sysop' ],
			};
		} );
		return $configMock;
	}
}
