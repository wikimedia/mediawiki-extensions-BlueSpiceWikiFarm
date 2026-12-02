<?php

namespace BlueSpice\WikiFarm\Process\Step;

use BlueSpice\WikiFarm\AccessControl\GroupAccessStore;
use BlueSpice\WikiFarm\AccessControl\GroupRoleManager;
use BlueSpice\WikiFarm\AccessControl\IAccessStore;
use BlueSpice\WikiFarm\AccessControl\WikiAccessLookup;
use BlueSpice\WikiFarm\InstanceManager;
use BlueSpice\WikiFarm\Storage\InstanceTransaction;
use MediaWiki\Config\Config;
use MediaWiki\Message\Message;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use RuntimeException;
use Wikimedia\Rdbms\IDatabase;

class PurgeInstance extends InstanceAwareStep {

	/** @var bool */
	protected bool $sharedDBSetup = false;

	public function __construct(
		InstanceManager $instanceManager, Config $mainConfig, StorageHandler $storageHandler,
		private readonly WikiAccessLookup $accessLookup,
		private readonly IAccessStore $accessStore,
		private readonly GroupRoleManager $groupRoleManager,
		string $instanceId,
	) {
		parent::__construct( $instanceManager, $instanceId );
		$this->mainConfig = $mainConfig;
		$this->storageHandler = $storageHandler;
	}

	/** @var Config */
	protected Config $mainConfig;

	/** @var StorageHandler */
	protected StorageHandler $storageHandler;

	/**
	 * @param array $data
	 * @return array
	 * @throws \Exception
	 */
	public function execute( $data = [] ): array {
		$this->getInstanceManager()->getLogger()->info(
			"Purging instance {path} ...",
			[ 'path' => $this->getInstance()->getPath() ]
		);

		$this->setSharedSetupFlag();

		// Drop vault
		$backend = $this->storageHandler->getBackend(
			$this->getInstanceManager()->getFarmConfig()->get( 'instanceStorageBackend' )
		);
		( new InstanceTransaction( $backend ) )
			->deleteInstanceDirectory( $this->getInstance()->getPath() )
			->commit();

		$this->dropInstanceDatabase();

		// Drop operational data
		$this->removeInstanceData();

		return array_merge( $data, [ 'success' => true ] );
	}

	/**
	 * @return void
	 */
	protected function removeInstanceData(): void {
		$this->accessLookup->removeAccessLevelForInstance( $this->instance );

		$farmConfig = $this->getInstanceManager()->getFarmConfig();
		if ( $farmConfig->get( 'useGlobalAccessControl' ) && $this->accessStore instanceof GroupAccessStore ) {
			$this->accessStore->deleteForInstance( $this->instance );
			$this->groupRoleManager->deleteForInstance( $this->instance );
		}
	}

	/**
	 * @return void
	 */
	protected function dropInstanceDatabase() {
		$dbType = $this->mainConfig->get( 'DBtype' );
		if ( !$this->sharedDBSetup ) {
			if (
				$dbType === 'postgres' &&
				$this->mainConfig->get( 'DBmwschema' ) === $this->getInstance()->getDbSchemaName()
			) {
				$this->getInstanceManager()->getLogger()->error(
					"Cannot drop main schema on a postgres instance!"
				);
				throw new RuntimeException( Message::newFromKey( 'wikifarm-error-instance-db-not-ready' )->text() );
			}
			if ( $dbType !== 'postgres' && $this->mainConfig->get( 'DBname' ) === $this->getInstance()->getDbName() ) {
				$this->getInstanceManager()->getLogger()->error(
					"Trying to drop the main database for a non-shared db setup!"
				);
				throw new RuntimeException( Message::newFromKey( 'wikifarm-error-instance-db-not-ready' )->text() );
			}
		}

		if ( $dbType === 'postgres' ) {
			$schema = (string)$this->getInstance()->getDbSchemaName();
			if ( $schema === '' ) {
				$this->getInstanceManager()->getLogger()->error(
					"Drop schema failed: no schema configured for postgres instance"
				);
				throw new RuntimeException( Message::newFromKey( 'wikifarm-error-instance-db-not-ready' )->text() );
			}

			$db = $this->getInstanceManager()->getDatabaseConnectionForRawParams(
				$this->getInstance()->getDbName(),
				dbPrefix: '',
				dbSchemaName: ''
			);
			if ( !$db ) {
				$this->getInstanceManager()->getLogger()->error(
					"Drop schema failed: cannot get database connection"
				);
				return;
			}

			try {
				$db->query(
					'DROP SCHEMA IF EXISTS ' . $this->quoteIdentifier( $schema ) . ' CASCADE',
					__METHOD__
				);
			} catch ( \Throwable $e ) {
				$this->getInstanceManager()->getLogger()->error( "Drop schema failed: {error}", [
					'error' => $e->getMessage()
				] );
			}
		} else {
			$db = $this->getInstanceManager()->getDatabaseConnectionForInstance( $this->getInstance() );
			if ( !$db ) {
				$this->getInstanceManager()->getLogger()->error( "Drop database failed: cannot get connection" );
				return;
			}
			if ( $this->sharedDBSetup ) {
				$quotedDbName = $db->addQuotes( $this->getInstance()->getDbName() );
				$quotedPrefixPattern = $db->addQuotes( $this->getPrefixLikePattern() );
				// Allow next query to return a long response
				$db->query( "SET SESSION group_concat_max_len = 1000000", __METHOD__ );
				// DROP VIEWS
				$this->executeGeneratedStatement(
					"SELECT CONCAT( 'DROP VIEW ', GROUP_CONCAT( CONCAT( '`', REPLACE( table_name, '`', '``' ), '`' ) ), ';' ) AS statement" .
					" FROM information_schema.views WHERE table_schema = $quotedDbName" .
					" AND table_name LIKE $quotedPrefixPattern ESCAPE '\\\\'",
					$db
				);
				// DROP TABLES
				$this->executeGeneratedStatement(
					"SELECT CONCAT( 'DROP TABLE ', GROUP_CONCAT( CONCAT( '`', REPLACE( table_name, '`', '``' ), '`' ) ), ';' ) AS statement" .
					" FROM information_schema.tables WHERE table_schema = $quotedDbName" .
					" AND table_name LIKE $quotedPrefixPattern ESCAPE '\\\\'" .
					" AND TABLE_TYPE = 'BASE TABLE'",
					$db
				);
			} else {
				try {
					$db->query( "DROP DATABASE {$this->getInstance()->getDBName()}", __METHOD__ );
				} catch ( \Throwable $e ) {
					$this->getInstanceManager()->getLogger()->error( "Drop database failed: {error}", [
						'error' => $e->getMessage()
					] );
				}
			}
		}
	}

	/**
	 * @param string $identifier
	 * @return string
	 */
	private function quoteIdentifier( string $identifier ): string {
		return '"' . str_replace( '"', '""', $identifier ) . '"';
	}

	/**
	 * @return string
	 */
	private function getPrefixLikePattern(): string {
		return str_replace(
			[ '\\', '%', '_' ],
			[ '\\\\', '\\%', '\\_' ],
			$this->getInstance()->getDbPrefix()
		) . '%';
	}

	/**
	 * @return void
	 */
	protected function setSharedSetupFlag() {
		if ( $this->mainConfig->get( 'DBtype' ) === 'postgres' ) {
			if (
				$this->mainConfig->get( 'DBname' ) === $this->getInstance()->getDbName() &&
				$this->getInstance()->getDbSchemaName() &&
				$this->getInstance()->getDbSchemaName() !== $this->mainConfig->get( 'DBmwschema' )
			) {
				$this->sharedDBSetup = true;
			}
		} elseif (
			$this->mainConfig->get( 'DBname' ) === $this->getInstance()->getDbName() &&
			$this->getInstance()->getDbPrefix() &&
			$this->getInstance()->getDbPrefix() !== $this->mainConfig->get( 'DBprefix' )
		) {
			$this->sharedDBSetup = true;
		}
	}

	/**
	 * @param string $generationQuery
	 * @param IDatabase $db
	 * @return void
	 */
	protected function executeGeneratedStatement( string $generationQuery, IDatabase $db ) {
		$res = $db->query( $generationQuery, __METHOD__ );
		foreach ( $res as $row ) {
			$dropStatement = is_object( $row ) ? ( $row->statement ?? null ) : ( $row['statement'] ?? null );
			if ( $dropStatement ) {
				$db->query( $dropStatement, __METHOD__ );
			}
		}
	}
}
