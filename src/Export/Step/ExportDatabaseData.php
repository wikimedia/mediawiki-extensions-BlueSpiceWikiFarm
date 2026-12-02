<?php

namespace BlueSpice\WikiFarm\Export\Step;

use BlueSpice\WikiFarm\InstanceManager;
use BlueSpice\WikiFarm\Util\DoctrineDatabaseConnection;
use Doctrine\DBAL\Exception;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Language\FormatterFactory;
use MediaWiki\Language\Language;
use MediaWiki\Message\Message;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use MWStake\MediaWiki\Component\ProcessManager\InterruptingProcessStep;
use RuntimeException;
use Throwable;
use XMLWriter;

class ExportDatabaseData extends AbstractExportDatabaseStep implements InterruptingProcessStep {

	/**
	 * @param HookContainer $hookContainer
	 * @param InstanceManager $instanceManager
	 * @param DoctrineDatabaseConnection $doctrineDatabaseConnection
	 * @param StorageHandler $storage
	 * @param FormatterFactory $formatterFactory
	 * @param Language $language
	 * @param string $loggerName
	 * @param string $instanceId
	 */
	public function __construct(
		private readonly HookContainer $hookContainer,
		InstanceManager $instanceManager,
		DoctrineDatabaseConnection $doctrineDatabaseConnection,
		StorageHandler $storage,
		FormatterFactory $formatterFactory,
		Language $language,
		string $loggerName, string $instanceId
	) {
		parent::__construct(
			$instanceManager, $doctrineDatabaseConnection, $storage,
			$formatterFactory, $language, $loggerName, $instanceId
		);
	}

	/**
	 * @return void
	 * @throws Exception
	 */
	protected function runStep(): void {
		$instance = $this->getExportInstance();
		$db = $this->getInstanceDatabase( $instance );
		$connection = $this->getDoctrineConnection( $db );
		$tmpFilePath = $this->storage->getTempFilePath( 'database-data.xml', $this->getExportDirectory(), true );
		$writer = new XMLWriter();

		if ( !$writer->openUri( $tmpFilePath ) ) {
			$this->logger->error( 'ExportDatabaseData failed: unable to open temp file', [
				'instanceId' => $this->getInstanceId(),
				'file' => $tmpFilePath,
			] );
			throw new RuntimeException( Message::newFromKey( 'wikifarm-export-error-cannot-open-xml' )->text() );
		}

		$skipTables = [
			'objectcache',
			'l10n_cache',
			'querycache',
			'querycachetwo',
			'querycache_info',
			'parser_cache',
			'pagelinks',
			'templatelinks',
			'imagelinks',
			'categorylinks',
			'externallinks',
			'iwlinks',
			'langlinks',
			'redirect',
			'page_props',
			'searchindex'
		];
		$this->hookContainer->run( 'BlueSpiceWikiFarmExportDatabaseDataSkipTables', [ &$skipTables ] );
		$this->logger->debug( 'ExportDatabaseData: skipping tables: ' . implode( ', ', $skipTables ) );

		try {
			$schemaManager = $connection->createSchemaManager();
			$platform = $connection->getDatabasePlatform();
			$this->configureDoctrinePlatform( $db, $platform, $connection, $instance->getDbSchemaName );

			$tablePrefix = $db->tablePrefix();
			$tableNames = $schemaManager->listTableNames();

			$writer->startDocument( '1.0', 'UTF-8' );
			$writer->setIndent( true );
			$writer->startElement( 'databaseData' );
			$writer->writeAttribute( 'driver', $db->getType() );
			$writer->writeAttribute( 'database', $db->getDBname() );
			$writer->writeAttribute( 'tablePrefix', $tablePrefix );
			$writer->writeAttribute( 'exportedAt', gmdate( 'c' ) );
			$writer->writeAttribute( 'skippedTables', implode( ',', $skipTables ) );

			foreach ( $tableNames as $tableName ) {
				if (
					!$this->shouldExportTable( $tableName, $tablePrefix ) ||
					!$this->tableMatchesInstanceSchema( $db, $tableName, $instance->getDbSchemaName() ) ||
					$this->isSkippedTable( $tableName, $tablePrefix, $skipTables )
				) {
					continue;
				}

				$table = $schemaManager->introspectTable( $tableName );
				$primaryKeyColumns = $table->getPrimaryKey()?->getColumns() ?? [];
				$tableForSelect = $this->extractUnqualifiedTableName( $tableName );
				$quotedTableName = $connection->quoteIdentifier( $tableForSelect );
				$orderBySql = '';
				if ( $primaryKeyColumns !== [] ) {
					$quotedPrimaryKeyColumns = array_map(
						static fn ( string $columnName ): string => $connection->quoteIdentifier( $columnName ),
						$primaryKeyColumns
					);
					$orderBySql = ' ORDER BY ' . implode( ', ', $quotedPrimaryKeyColumns );
				}
				$sql = "SELECT * FROM {$quotedTableName}{$orderBySql}";

				$writer->startElement( 'table' );
				$writer->writeAttribute( 'name', $tableName );

				$result = $connection->executeQuery( $sql );
				while ( true ) {
					$row = $result->fetchAssociative();
					if ( $row === false ) {
						break;
					}
					$row = $this->filterExportedRowColumns(
						$tableForSelect,
						(string)$db->getType(),
						$row
					);
					$writer->startElement( 'row' );
					foreach ( $row as $columnName => $value ) {
						$writer->startElement( 'column' );
						$writer->writeAttribute( 'name', (string)$columnName );
						$this->writeColumnValue( $writer, $value );
						$writer->endElement();
					}

					$writer->endElement();
				}

				$writer->endElement();
			}

			$writer->endElement();
			$writer->endDocument();
		} catch ( Throwable $e ) {
			$this->logger->error( 'ExportDatabaseData failed: unable to export data', [
				'instanceId' => $this->getInstanceId(),
				'error' => $e->getMessage(),
				'backtrace' => $e->getTraceAsString(),
			] );
			throw new RuntimeException( $e->getMessage(), 0, $e );
		} finally {
			$writer->flush();
			$connection->close();
		}
		if ( !$this->storage->getTempFile( 'database-data.xml', $this->getExportDirectory() ) ) {
			$this->logger->error( 'ExportDatabaseData failed: written temp file is not accessible', [
				'instanceId' => $this->getInstanceId(),
				'file' => $tmpFilePath,
			] );
			throw new RuntimeException( Message::newFromKey( 'wikifarm-export-error-cannot-open-xml' )->text() );
		}
		$this->addFileToManifest( 'database-data.xml' );
		$this->addManifestInfo( 'databaseDataFile', 'database-data.xml' );
	}

	/**
	 * @param string $tableName
	 * @param string $prefix
	 * @param array $skipTables
	 * @return bool
	 */
	protected function isSkippedTable( string $tableName, string $prefix, array $skipTables ): bool {
		$shortName = $prefix !== '' && str_starts_with( $tableName, $prefix )
			? substr( $tableName, strlen( $prefix ) )
			: $tableName;

		return in_array( $tableName, $skipTables, true ) ||
			in_array( $shortName, $skipTables, true );
	}

	/**
	 * @param string $tableName
	 * @return string
	 */
	private function extractUnqualifiedTableName( string $tableName ): string {
		$tableName = trim( $tableName );
		$parts = explode( '.', $tableName );
		$unqualified = trim( end( $parts ) ?: $tableName );
		$len = strlen( $unqualified );
		if ( $len >= 2 && $unqualified[0] === '"' && $unqualified[$len - 1] === '"' ) {
			$unqualified = substr( $unqualified, 1, -1 );
			$unqualified = str_replace( '""', '"', $unqualified );
		}
		return $unqualified;
	}

	/**
	 * @param string $tableName
	 * @param string $dbType
	 * @param array $row
	 * @return array
	 */
	private function filterExportedRowColumns( string $tableName, string $dbType, array $row ): array {
		if ( strtolower( $dbType ) !== 'postgres' ) {
			return $row;
		}

		if ( $tableName === 'text' ) {
			unset( $row['textvector'] );
		}

		return $row;
	}

	/**
	 * @param XMLWriter $writer
	 * @param mixed $value
	 * @return void
	 */
	private function writeColumnValue( XMLWriter $writer, mixed $value ): void {
		if ( $value === null ) {
			$writer->writeAttribute( 'null', 'true' );
			return;
		}

		if ( gettype( $value ) === 'resource' ) {
			$streamContent = stream_get_contents( $value );
			$writer->writeAttribute( 'encoding', 'base64' );
			$writer->text( base64_encode( $streamContent !== false ? $streamContent : '' ) );
			return;
		}

		if ( is_bool( $value ) ) {
			$writer->writeAttribute( 'type', 'bool' );
			$writer->text( $value ? '1' : '0' );
			return;
		}

		if ( is_int( $value ) ) {
			$writer->writeAttribute( 'type', 'int' );
			$writer->text( (string)$value );
			return;
		}

		if ( is_float( $value ) ) {
			$writer->writeAttribute( 'type', 'float' );
			$writer->text( (string)$value );
			return;
		}

		$stringValue = (string)$value;
		if ( !preg_match( '//u', $stringValue ) ) {
			$writer->writeAttribute( 'encoding', 'base64' );
			$writer->text( base64_encode( $stringValue ) );
			return;
		}

		$writer->text( $stringValue );
	}

}
