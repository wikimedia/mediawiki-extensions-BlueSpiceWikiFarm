<?php

namespace BlueSpice\WikiFarm;

use MediaWiki\Config\Config;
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
			$this->config->get( 'managementDBprefix' )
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
		[ $name, $prefix ] = $this->getSharedUserDbData();
		return $this->createDatabaseConnection( $name, $prefix );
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
	 * @return Database
	 */
	private function createDatabaseConnection( string $name, string $prefix ): IDatabase {
		$type = $this->config->get( 'managementDBtype' );
		return ( new DatabaseFactory() )->create( $type, [
			'host' => $this->config->get( 'managementDBserver' ),
			'user' => $this->config->get( 'managementDBuser' ),
			'password' => $this->config->get( 'managementDBpassword' ),
			'tablePrefix' => $prefix,
			'dbname' => $name,
		] + static::getTypeSpecificParams( $type ) );
	}

	/**
	 * Additional parameters for `DatabaseFactory::create`, required by some database types.
	 * Without a schema, a PostgreSQL connection would use the default `search_path` ("public")
	 * instead of the schema of the MediaWiki tables (`$wgDBmwschema`)
	 *
	 * @param string $type
	 * @return array
	 */
	public static function getTypeSpecificParams( string $type ): array {
		if ( $type === 'postgres' ) {
			return [ 'schema' => $GLOBALS['wgDBmwschema'] ?? null ];
		}
		return [];
	}

	/**
	 * @return array
	 */
	private function getSharedUserDbData(): array {
		if ( $this->config->get( 'sharedUserDBname' ) ) {
			return [ $this->config->get( 'sharedUserDBname' ), $this->config->get( 'sharedUserDBprefix' ) ];
		}
		return [ $this->config->get( 'managementDBname' ), $this->config->get( 'managementDBprefix' ) ];
	}
}
