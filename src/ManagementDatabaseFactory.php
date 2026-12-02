<?php

namespace BlueSpice\WikiFarm;

use MediaWiki\Config\Config;
use RuntimeException;
use Wikimedia\Rdbms\Database;
use Wikimedia\Rdbms\DatabaseFactory;
use Wikimedia\Rdbms\IDatabase;

class ManagementDatabaseFactory {

	/** @var Database|null */
	private ?Database $managementConnection = null;

	/**
	 * @param Config $config
	 */
	public function __construct(
		private readonly Config $config
	) {
	}

	/**
	 * @return Database
	 */
	private function createManagementConnection(): IDatabase {
		return $this->createDatabaseConnection(
			$this->config->get( 'managementDBname' ),
			$this->config->get( 'managementDBprefix' ),
			schema: $this->config->get( 'managementDBmwschema' ) ?? null
		);
	}

	/**
	 * @return Database
	 */
	public function getManagementConnection(): Database {
		if ( $this->managementConnection === null || $this->managementConnection->isOpen() === false ) {
			$this->managementConnection = $this->createManagementConnection();
		}
		return $this->managementConnection;
	}

	/**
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
	private function createDatabaseConnection( string $name, string $prefix, ?string $schema = null ): IDatabase {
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
