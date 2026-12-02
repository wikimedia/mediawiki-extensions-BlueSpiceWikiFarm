<?php

namespace BlueSpice\WikiFarm\Process\Step;

use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\InstanceManager;
use BlueSpice\WikiFarm\Storage\InstanceTransaction;
use Exception;
use MediaWiki\Message\Message;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use Throwable;
use Wikimedia\Rdbms\IDatabase;
use Wikimedia\Rdbms\ILoadBalancer;

class CopyInstanceDataPostgres extends InstanceAwareStep {

	/** @var ILoadBalancer */
	protected $lb;

	/** @var InstanceEntity */
	protected $sourceInstance;

	/** @var IDatabase */
	private $rootDatabase;

	/** @var StorageHandler */
	protected StorageHandler $storageHandler;

	/**
	 * @param InstanceManager $instanceManager
	 * @param ILoadBalancer $lb
	 * @param StorageHandler $storageHandler
	 * @param string $instanceId
	 * @param string $sourceInstanceId
	 * @throws Exception
	 */
	public function __construct(
		InstanceManager $instanceManager, ILoadBalancer $lb, StorageHandler $storageHandler,
		string $instanceId, string $sourceInstanceId
	) {
		parent::__construct( $instanceManager, $instanceId );
		$this->lb = $lb;
		$this->sourceInstance = $instanceManager->getStore()->getInstanceById( $sourceInstanceId );
		if ( !$this->sourceInstance ) {
			throw new Exception( Message::newFromKey( 'wikifarm-error-source-instance-not-ready' )->text() );
		}
		$this->storageHandler = $storageHandler;
	}

	/** @inheritDoc */
	public function execute( $data = [] ): array {
		$this->rootDatabase = $this->lb->getConnection( DB_PRIMARY );
		$this->copySchema();
		$this->copyData();
		try {
			$this->copyDynamicConfig();
		} catch ( Throwable $e ) {
			$data['copy-dynamic-config-error'] = $e->getMessage();
		}

		return $data;
	}

	/**
	 * Clone source instance schema into target instance schema.
	 * Both instances must live in the same PostgreSQL database.
	 *
	 * @return void
	 * @throws Exception
	 */
	private function copySchema(): void {
		$sourceDb = $this->sourceInstance->getDbName();
		$targetDb = $this->getInstance()->getDbName();
		if ( $sourceDb !== $targetDb ) {
			throw new Exception( Message::newFromKey( 'wikifarm-error-copy-instance-data-failed' )->text() );
		}

		$sourceSchema = $this->sourceInstance->getDbSchemaName();
		$targetSchema = $this->getInstance()->getDbSchemaName();
		if ( !$sourceSchema || !$targetSchema || $sourceSchema === $targetSchema ) {
			throw new Exception( Message::newFromKey( 'wikifarm-error-copy-instance-data-failed' )->text() );
		}

		$quotedSourceSchema = $this->quoteIdentifier( $sourceSchema );
		$quotedTargetSchema = $this->quoteIdentifier( $targetSchema );

		$this->rootDatabase->query( "DROP SCHEMA IF EXISTS {$quotedTargetSchema} CASCADE", __METHOD__ );
		$this->rootDatabase->query( "CREATE SCHEMA {$quotedTargetSchema}", __METHOD__ );

		$tableNames = $this->listSchemaTables( $sourceSchema );
		foreach ( $tableNames as $tableName ) {
			$quotedTable = $this->quoteIdentifier( $tableName );
			$this->rootDatabase->query(
				"CREATE TABLE {$quotedTargetSchema}.{$quotedTable} " .
				"(LIKE {$quotedSourceSchema}.{$quotedTable} INCLUDING ALL)",
				__METHOD__
			);
			$this->rootDatabase->query(
				"INSERT INTO {$quotedTargetSchema}.{$quotedTable} " .
				"SELECT * FROM {$quotedSourceSchema}.{$quotedTable}",
				__METHOD__
			);
		}
	}

	private function copyData() {
		$backend = $this->storageHandler->getBackend(
			$this->getInstanceManager()->getFarmConfig()->get( 'instanceStorageBackend' )
		);
		$status = ( new InstanceTransaction( $backend ) )
			->copyInstance(
				$this->sourceInstance->getPath(),
				$this->getInstance()->getPath()
			)->commit();

		if ( !$status->isOK() ) {
			throw new Exception(
				Message::newFromKey( 'wikifarm-error-copy-instance-data-failed' )->text()
			);
		}
	}

	/**
	 * @return void
	 */
	private function copyDynamicConfig() {
		$sourceWikiId = $this->sourceInstance->getWikiId();
		$targetWikiId = $this->getInstance()->getWikiId();
		$rows = $this->rootDatabase->newSelectQueryBuilder()
			->select( '*' )
			->from( 'mwstake_dynamic_config' )
			->where( [ 'mwdc_wiki_id' => $sourceWikiId ] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$newRows = [];
		foreach ( $rows as $row ) {
			$newRow = (array)$row;
			$newRow['mwdc_wiki_id'] = $targetWikiId;
			$newRows[] = $newRow;
		}
		if ( !empty( $newRows ) ) {
			$this->rootDatabase->newInsertQueryBuilder()
				->insert( 'mwstake_dynamic_config' )
				->rows( $newRows )
				->caller( __METHOD__ )
				->execute();
		}
	}

	/**
	 * @param InstanceEntity $instance
	 * @return string
	 */
	private function getSchemaForInstance( InstanceEntity $instance ): string {
		$config = $instance->getConfig();
		if ( isset( $config['wgDBmwschema'] ) && $config['wgDBmwschema'] !== '' ) {
			return $config['wgDBmwschema'];
		}
		return $GLOBALS['wgDBmwschema'] ?? 'public';
	}

	/**
	 * @param string $schema
	 * @return string[]
	 */
	private function listSchemaTables( string $schema ): array {
		$tables = [];
		$res = $this->rootDatabase->query(
			'SELECT tablename FROM pg_tables WHERE schemaname = ' . $this->rootDatabase->addQuotes( $schema ),
			__METHOD__
		);
		while ( $row = $res->fetchRow() ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$tables[] = $row['tablename'] ?? $row[0];
		}
		return $tables;
	}

	/**
	 * @param string $identifier
	 * @return string
	 */
	private function quoteIdentifier( string $identifier ): string {
		return '"' . str_replace( '"', '""', $identifier ) . '"';
	}
}
