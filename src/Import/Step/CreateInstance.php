<?php

namespace BlueSpice\WikiFarm\Import\Step;

use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\InstanceManager;
use DateTime;
use InvalidArgumentException;
use JsonException;
use MediaWiki\Language\FormatterFactory;
use MediaWiki\Language\Language;
use MediaWiki\Message\Message;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use MWStake\MediaWiki\Component\ProcessManager\InterruptingProcessStep;
use Throwable;
use Wikimedia\Rdbms\Database;

class CreateInstance extends ImportStep implements InterruptingProcessStep {

	/**
	 * @param InstanceManager $instanceManager
	 * @param StorageHandler $storage
	 * @param FormatterFactory $formatterFactory
	 * @param Language $language
	 * @param string $loggerName
	 */
	public function __construct(
		private readonly InstanceManager $instanceManager,
		StorageHandler $storage, FormatterFactory $formatterFactory, Language $language,
		string $loggerName
	) {
		parent::__construct( $storage, $formatterFactory, $language, $loggerName );
	}

	/**
	 * @return void
	 * @throws JsonException
	 */
	protected function runStep(): void {
		$instanceData = $this->getInstanceData();
		$targetDbType = $this->normalizeDbType( (string)$this->instanceManager->getFarmConfig()->get( 'dbType' ) );
		$sourceDbType = $this->normalizeDbType( (string)( $instanceData['dbtype'] ?? '' ) );

		if ( $sourceDbType === '' || $sourceDbType !== $targetDbType ) {
			$this->logger->error( 'Import DB type mismatch', [
				'source' => $sourceDbType,
				'target' => $targetDbType,
			] );
			throw new InvalidArgumentException(
				Message::newFromKey( 'wikifarm-import-invalid-instance-data' )->text()
			);
		}

		$mustHaveKeys = [ 'name', 'path', 'dbtype', 'dbname', 'dbprefix' ];
		if ( $targetDbType === 'postgres' ) {
			$mustHaveKeys[] = 'dbschema';
		}
		foreach ( $mustHaveKeys as $key ) {
			if ( !isset( $instanceData[$key] ) ) {
				$this->logger->error( "Instance data is missing key \"{key}\"", [ 'key' => $key ] );
				throw new InvalidArgumentException(
					Message::newFromKey( 'wikifarm-import-invalid-instance-data' )->text()
				);
			}
		}

		if ( $this->instanceManager->getStore()->getInstanceByPath( $instanceData['path'] ) ) {
			$this->logger->error( 'Instance already exists', [ 'path' => $instanceData['path'] ] );
			throw new InvalidArgumentException(
				Message::newFromKey( 'wikifarm-import-instance-already-exists' )->text()
			);
		}

		$dbName = $instanceData['dbname'];
		$dbPrefix = $instanceData['dbprefix'];
		$dbSchema = null;
		if ( $targetDbType === 'postgres' ) {
			$this->logger->info( 'Imported instance is a PostgreSQL database, re-using local database' );
			$dbName = $this->instanceManager->getFarmConfig()->get( 'managementDBname' );
			$dbPrefix = '';
			$dbSchema = $instanceData['dbschema'];
		}
		$newInstanceDB = $this->instanceManager->getDatabaseConnectionForRawParams( $dbName, $dbPrefix, $dbSchema );
		if ( $newInstanceDB && $this->checkDbExists( $newInstanceDB, $dbName, $dbSchema ) ) {
			$this->logger->error( 'Instance database already exists', [
				'dbname' => $instanceData['dbname'],
				'dbprefix' => $instanceData['dbprefix'],
				'dbschema' => $dbSchema,
			] );
			throw new InvalidArgumentException(
				Message::newFromKey( 'wikifarm-import-instance-db-already-exists' )->text()
			);
		}

		try {
			$instanceId = $this->instanceManager->getStore()->generateId();
			$instance = new InstanceEntity(
				id: $instanceId,
				path: $instanceData['path'],
				displayName: $instanceData['name'],
				created: new DateTime(),
				updated: new DateTime(),
				status: InstanceEntity::STATUS_INIT,
				dbName: $dbName,
				dbPrefix: $dbPrefix,
				dbSchemaName: $dbSchema,
				metadata: $instanceData['metadata'] ?? [],
				config: $instanceData['config'] ?? [],
			);

			$this->instanceManager->getStore()->store( $instance );
		} catch ( Throwable $e ) {
			$this->logger->error( 'Failed to create instance', [ 'error' => $e->getMessage() ] );
			throw new \RuntimeException( Message::newFromKey( 'wikifarm-import-instance-creation-failed' )->text() );
		}

		$this->addToData( 'createdInstanceId', $instanceId );
	}

	/**
	 * @param string $dbType
	 * @return string
	 */
	private function normalizeDbType( string $dbType ): string {
		return match ( strtolower( $dbType ) ) {
			'postgresql' => 'postgres',
			default => strtolower( $dbType ),
		};
	}

	/**
	 * @param Database $newInstanceDB
	 * @param string $dbName
	 * @param string|null $dbSchema
	 * @return bool
	 */
	private function checkDbExists( Database $newInstanceDB, string $dbName, ?string $dbSchema ): bool {
		if ( $newInstanceDB->getType() === 'postgres' ) {
			return $newInstanceDB->getDBname() === $dbSchema && $newInstanceDB->getCurrentSchema() === $dbSchema;
		}
		return $newInstanceDB->getDBname() === $dbName && $newInstanceDB->tableExists( 'page' );
	}

}
