<?php

namespace BlueSpice\WikiFarm\Export\Step;

use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\InstanceManager;
use BlueSpice\WikiFarm\Util\DoctrineDatabaseConnection;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use InvalidArgumentException;
use MediaWiki\Language\FormatterFactory;
use MediaWiki\Language\Language;
use MediaWiki\Message\Message;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use Wikimedia\Rdbms\IDatabase;

abstract class AbstractExportDatabaseStep extends ExportStep {

	/**
	 * @param InstanceManager $instanceManager
	 * @param DoctrineDatabaseConnection $doctrineDatabaseConnection
	 * @param StorageHandler $storage
	 * @param FormatterFactory $formatterFactory
	 * @param Language $language
	 * @param string $loggerName
	 * @param string $instanceId
	 */
	public function __construct(
		protected readonly InstanceManager $instanceManager,
		protected readonly DoctrineDatabaseConnection $doctrineDatabaseConnection,
		StorageHandler $storage,
		FormatterFactory $formatterFactory,
		Language $language,
		string $loggerName,
		protected readonly string $instanceId
	) {
		parent::__construct( $storage, $formatterFactory, $language, $loggerName );
	}

	/**
	 * @return InstanceEntity
	 */
	protected function getExportInstance(): InstanceEntity {
		return $this->getInstance( $this->instanceManager, $this->instanceId );
	}

	/**
	 * @param InstanceEntity $instance
	 * @return IDatabase
	 */
	protected function getInstanceDatabase( InstanceEntity $instance ): IDatabase {
		$db = $this->instanceManager->getDatabaseConnectionForInstance( $instance );
		if ( !$db ) {
			$this->logger->error(
				"Export failed: InstanceManager cannot retrieve database connection for the instance", [
					'instanceId' => $this->getInstanceId(),
				]
			);
			throw new InvalidArgumentException( Message::newFromKey( 'wikifarm-export-error-instance-no-db' )->text() );
		}
		return $db;
	}

	/**
	 * @param IDatabase $db
	 * @return Connection
	 * @throws Exception
	 */
	protected function getDoctrineConnection( IDatabase $db ): Connection {
		return $this->doctrineDatabaseConnection->getDoctrineConnectionForMediawikiConnection( $db );
	}

	/**
	 * @param IDatabase $db
	 * @param AbstractPlatform $platform
	 * @param Connection $connection
	 * @param string|null $instanceSchema
	 * @return void
	 * @throws Exception
	 */
	protected function configureDoctrinePlatform(
		IDatabase $db, AbstractPlatform $platform, Connection $connection, ?string $instanceSchema
	) {
		if ( $db->getType() === 'postgres' ) {
			$res = $db->query(
				sql: "SELECT t.typname FROM pg_catalog.pg_type t
				INNER JOIN pg_catalog.pg_namespace n ON n.oid = t.typnamespace
				WHERE t.typtype = 'e'",
				fname: __METHOD__
			);
			while ( true ) {
				$row = $res->fetchRow();
				if ( $row === false ) {
					break;
				}

				$typeName = (string)( $row['typname'] ?? $row[0] ?? '' );
				if ( $typeName === '' ) {
					continue;
				}

				$platform->registerDoctrineTypeMapping( $typeName, 'string' );
			}
			$this->applyPostgresSchemaScope( $connection, $instanceSchema ?? '' );
		} elseif ( $db->getType() === 'mysql' ) {
			$platform->registerDoctrineTypeMapping( 'enum', 'string' );
			$platform->registerDoctrineTypeMapping( 'set', 'string' );
		}
	}

	/**
	 * @param string $tableName
	 * @param string $prefix
	 * @return bool
	 */
	protected function shouldExportTable( string $tableName, string $prefix ): bool {
		return $prefix === '' || str_starts_with( $tableName, $prefix );
	}

	/**
	 * @param Connection $connection
	 * @param string $schemaName
	 * @return void
	 * @throws Exception
	 */
	protected function applyPostgresSchemaScope( Connection $connection, string $schemaName ): void {
		$schemaName = trim( $schemaName );
		$connection->executeStatement(
			'SET search_path TO "' . str_replace( '"', '""', $schemaName ) . '"'
		);
	}

	/**
	 * @param IDatabase $db
	 * @param string $tableName
	 * @param string|null $schemaName
	 * @return bool
	 */
	protected function tableMatchesInstanceSchema( IDatabase $db, string $tableName, ?string $schemaName ): bool {
		if ( $db->getType() !== 'postgres' ) {
			return true;
		}

		$schemaName = trim( (string)$schemaName );
		if ( $schemaName === '' ) {
			return false;
		}

		$parts = explode( '.', trim( $tableName ), 2 );
		if ( count( $parts ) === 1 ) {
			// Unqualified names are accepted because search_path is scoped before table introspection.
			return true;
		}

		return $this->normalizePgIdentifier( $parts[0] ) === $schemaName;
	}

	/**
	 * @param string $identifier
	 * @return string
	 */
	private function normalizePgIdentifier( string $identifier ): string {
		$identifier = trim( $identifier );
		if ( str_starts_with( $identifier, '"' ) && str_ends_with( $identifier, '"' ) && strlen( $identifier ) >= 2 ) {
			$identifier = substr( $identifier, 1, -1 );
			$identifier = str_replace( '""', '"', $identifier );
			return $identifier;
		}
		return strtolower( $identifier );
	}
}
