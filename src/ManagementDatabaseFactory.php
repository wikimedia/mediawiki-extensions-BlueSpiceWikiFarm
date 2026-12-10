<?php

namespace BlueSpice\WikiFarm;

use MediaWiki\Config\Config;
use RuntimeException;
use Wikimedia\Rdbms\Database;
use Wikimedia\Rdbms\DatabaseFactory;
use Wikimedia\Rdbms\IDatabase;

class ManagementDatabaseFactory {

	/**
	 * Connections to the management and shared user database, shared by all instances of this
	 * class in the current process. Callers must not close them.
	 *
	 * @var Database[]
	 */
	private static array $sharedConnections = [];

	/**
	 * @param Config $config
	 */
	public function __construct(
		private readonly Config $config
	) {
	}

	/**
	 * Shared connection to the management database. Do not close it.
	 *
	 * @return Database
	 */
	public function getManagementConnection(): Database {
		return $this->getSharedConnection(
			$this->config->get( 'managementDBname' ),
			$this->config->get( 'managementDBprefix' ),
			$this->config->get( 'managementDBmwschema' ) ?? null
		);
	}

	/**
	 * Shared connection to the shared user database. Do not close it.
	 * If no dedicated shared user database is configured, this is the same connection as
	 * `getManagementConnection`.
	 *
	 * @return IDatabase
	 */
	public function getSharedUserConnection(): IDatabase {
		[ $name, $prefix, $schema ] = $this->getSharedUserDbData();
		return $this->getSharedConnection( $name, $prefix, $schema );
	}

	/**
	 * Creates a new connection to the shared user database. The caller is responsible for closing it.
	 * Use `getSharedUserConnection` if no dedicated connection is required.
	 *
	 * @return Database
	 */
	public function createSharedUserDatabaseConnection(): IDatabase {
		[ $name, $prefix, $schema ] = $this->getSharedUserDbData();
		return $this->createDatabaseConnection( $name, $prefix, $schema );
	}

	/**
	 * @param InstanceEntity $instance
	 * @return Database|null
	 */
	public function getInstanceDatabaseConnection( InstanceEntity $instance ): ?Database {
		return $this->createDatabaseConnection(
			$instance->getDbName(), $instance->getDBPrefix(), $instance->getDbSchemaName()
		);
	}

	/**
	 * @return Config
	 */
	public function getFarmConfig(): Config {
		return $this->config;
	}

	/**
	 * @param string $name
	 * @param string $prefix
	 * @param string|null $schema
	 * @return Database
	 */
	private function getSharedConnection( string $name, string $prefix, ?string $schema ): Database {
		$key = implode( '|', [
			$this->config->get( 'managementDBtype' ),
			$this->config->get( 'managementDBserver' ),
			$this->config->get( 'managementDBuser' ),
			$name,
			$prefix,
			$schema ?? ''
		] );
		if ( !isset( self::$sharedConnections[$key] ) || !self::$sharedConnections[$key]->isOpen() ) {
			self::$sharedConnections[$key] = $this->createDatabaseConnection( $name, $prefix, $schema );
		}
		return self::$sharedConnections[$key];
	}

	/**
	 * @param string $name
	 * @param string $prefix
	 * @param string|null $schema
	 * @return Database
	 */
	protected function createDatabaseConnection( string $name, string $prefix, ?string $schema = null ): IDatabase {
		$type = $this->config->get( 'managementDBtype' );
		$db = ( new DatabaseFactory() )->create( $type, [
			'host' => $this->config->get( 'managementDBserver' ),
			'user' => $this->config->get( 'managementDBuser' ),
			'password' => $this->config->get( 'managementDBpassword' ),
			'tablePrefix' => $prefix,
			'dbname' => $name,
			'schema' => $schema
		] );
		if ( !$db || ( $type === 'postgres' && $db->getCurrentSchema() !== $schema ) ) {
			throw new RuntimeException( "Database $name does not exist" );
		}
		return $db;
	}

	/**
	 * @return array
	 */
	private function getSharedUserDbData(): array {
		if ( $this->config->get( 'sharedUserDBname' ) ) {
			return [
				$this->config->get( 'sharedUserDBname' ),
				$this->config->get( 'sharedUserDBprefix' ),
				$this->config->get( 'sharedUserDBmwschema' )
			];
		}
		return [
			$this->config->get( 'managementDBname' ),
			$this->config->get( 'managementDBprefix' ),
			$this->config->get( 'managementDBmwschema' )
		];
	}
}
