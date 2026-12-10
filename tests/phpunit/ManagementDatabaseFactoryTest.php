<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use MediaWiki\Config\HashConfig;
use PHPUnit\Framework\TestCase;
use Wikimedia\Rdbms\Database;
use Wikimedia\Rdbms\IDatabase;

/**
 * @covers \BlueSpice\WikiFarm\ManagementDatabaseFactory
 */
class ManagementDatabaseFactoryTest extends TestCase {

	/** @var array */
	private array $created = [];

	/**
	 * @covers \BlueSpice\WikiFarm\ManagementDatabaseFactory::getManagementConnection
	 * @return void
	 */
	public function testManagementConnectionIsSharedAcrossInstances() {
		$config = $this->getConfig( __FUNCTION__ );
		$first = $this->newFactory( $config )->getManagementConnection();
		$second = $this->newFactory( $config )->getManagementConnection();

		$this->assertSame( $first, $second );
		$this->assertSame( [ 'management|mgmt_' ], $this->created );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\ManagementDatabaseFactory::getSharedUserConnection
	 * @return void
	 */
	public function testSharedUserConnectionFallsBackToManagementConnection() {
		$factory = $this->newFactory( $this->getConfig( __FUNCTION__ ) );

		$this->assertSame( $factory->getManagementConnection(), $factory->getSharedUserConnection() );
		$this->assertCount( 1, $this->created );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\ManagementDatabaseFactory::getSharedUserConnection
	 * @return void
	 */
	public function testDedicatedSharedUserDatabaseGetsOwnSharedConnection() {
		$config = $this->getConfig( __FUNCTION__, [ 'sharedUserDBname' => 'users', 'sharedUserDBprefix' => 'u_' ] );
		$factory = $this->newFactory( $config );
		$management = $factory->getManagementConnection();
		$sharedUser = $factory->getSharedUserConnection();

		$this->assertNotSame( $management, $sharedUser );
		$this->assertSame( $sharedUser, $this->newFactory( $config )->getSharedUserConnection() );
		$this->assertSame( [ 'management|mgmt_', 'users|u_' ], $this->created );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\ManagementDatabaseFactory::getManagementConnection
	 * @return void
	 */
	public function testReconnectsIfConnectionWasClosed() {
		$config = $this->getConfig( __FUNCTION__ );
		$first = $this->newFactory( $config, false )->getManagementConnection();
		$second = $this->newFactory( $config )->getManagementConnection();

		$this->assertNotSame( $first, $second );
		$this->assertCount( 2, $this->created );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\ManagementDatabaseFactory::createSharedUserDatabaseConnection
	 * @return void
	 */
	public function testCreateSharedUserDatabaseConnectionAlwaysCreatesNewConnection() {
		$factory = $this->newFactory( $this->getConfig( __FUNCTION__ ) );

		$this->assertNotSame(
			$factory->createSharedUserDatabaseConnection(), $factory->createSharedUserDatabaseConnection()
		);
		$this->assertCount( 2, $this->created );
	}

	/**
	 * @param string $server Unique per test, as connections are shared per process
	 * @param array $overrides
	 * @return HashConfig
	 */
	private function getConfig( string $server, array $overrides = [] ): HashConfig {
		return new HashConfig( $overrides + [
			'managementDBtype' => 'mysql',
			'managementDBserver' => $server,
			'managementDBuser' => 'user',
			'managementDBpassword' => 'pass',
			'managementDBname' => 'management',
			'managementDBprefix' => 'mgmt_',
			'managementDBmwschema' => null,
			'sharedUserDBname' => '',
			'sharedUserDBprefix' => '',
			'sharedUserDBmwschema' => null,
		] );
	}

	/**
	 * @param HashConfig $config
	 * @param bool $isOpen State of the connections created by this factory
	 * @return ManagementDatabaseFactory
	 */
	private function newFactory( HashConfig $config, bool $isOpen = true ): ManagementDatabaseFactory {
		$test = $this;
		return new class( $config, $test, $isOpen ) extends ManagementDatabaseFactory {

			/**
			 * @param HashConfig $config
			 * @param ManagementDatabaseFactoryTest $test
			 * @param bool $isOpen
			 */
			public function __construct(
				HashConfig $config,
				private readonly ManagementDatabaseFactoryTest $test,
				private readonly bool $isOpen
			) {
				parent::__construct( $config );
			}

			/**
			 * @inheritDoc
			 */
			protected function createDatabaseConnection(
				string $name, string $prefix, ?string $schema = null
			): IDatabase {
				return $this->test->recordConnection( $name, $prefix, $this->isOpen );
			}
		};
	}

	/**
	 * @param string $name
	 * @param string $prefix
	 * @param bool $isOpen
	 * @return Database
	 */
	public function recordConnection( string $name, string $prefix, bool $isOpen ): Database {
		$this->created[] = "$name|$prefix";
		$db = $this->createMock( Database::class );
		$db->method( 'isOpen' )->willReturn( $isOpen );
		return $db;
	}
}
