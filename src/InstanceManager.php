<?php

namespace BlueSpice\WikiFarm;

use BlueSpice\WikiFarm\AccessControl\WikiAccessLookup;
use BlueSpice\WikiFarm\Export\ExporterFactory;
use BlueSpice\WikiFarm\Import\ImporterFactory;
use BlueSpice\WikiFarm\Process\ArchiveInstance;
use BlueSpice\WikiFarm\Process\CloneInstance;
use BlueSpice\WikiFarm\Process\CreateInstance;
use BlueSpice\WikiFarm\Process\PurgeInstance;
use Exception;
use InvalidArgumentException;
use MediaWiki\Config\Config;
use MediaWiki\Message\Message;
use MediaWiki\User\UserIdentity;
use MWStake\MediaWiki\Component\ProcessManager\ManagedProcess;
use MWStake\MediaWiki\Component\ProcessManager\ProcessManager;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Wikimedia\Rdbms\Database;
use Wikimedia\Rdbms\DatabaseFactory;
use Wikimedia\Rdbms\IDatabase;

class InstanceManager {
	/** @var InstanceStore */
	private $instanceStore;

	/** @var ProcessManager */
	private $processManager;

	/** @var LoggerInterface */
	private $logger;

	/** @var Config */
	private $farmConfig;

	/** @var Config */
	private $mainConfig;

	/** @var DatabaseFactory */
	private $databaseFactory;

	/** @var InstanceCountLimiter */
	private $countLimiter;

	/** @var InstancePathGenerator */
	private $pathGenerator;

	/** @var WikiAccessLookup */
	private $wikiAccessLookup;

	/**
	 * @param InstanceStore $instanceStore
	 * @param ProcessManager $processManager
	 * @param LoggerInterface $logger
	 * @param Config $farmConfig
	 * @param Config $mainConfig
	 * @param DatabaseFactory $databaseFactory
	 * @param InstanceCountLimiter $countLimiter
	 * @param InstancePathGenerator $pathGenerator
	 * @param WikiAccessLookup $wikiAccessLookup
	 */
	public function __construct(
		InstanceStore $instanceStore, ProcessManager $processManager, LoggerInterface $logger,
		Config $farmConfig, Config $mainConfig, DatabaseFactory $databaseFactory,
		InstanceCountLimiter $countLimiter, InstancePathGenerator $pathGenerator,
		WikiAccessLookup $wikiAccessLookup
	) {
		$this->instanceStore = $instanceStore;
		$this->processManager = $processManager;
		$this->logger = $logger;
		$this->farmConfig = $farmConfig;
		$this->mainConfig = $mainConfig;
		$this->databaseFactory = $databaseFactory;
		$this->countLimiter = $countLimiter;
		$this->pathGenerator = $pathGenerator;
		$this->wikiAccessLookup = $wikiAccessLookup;
	}

	/**
	 * @param string $path
	 * @param string $displayName
	 * @param array $options
	 * @return string PID for the process started
	 * @throws Exception
	 */
	public function createInstance( string $path, string $displayName, array $options = [] ): string {
		$instance = $this->createEmptyInstance( $path, $displayName, $options );
		$options['instanceId'] = $instance->getId();
		return $this->startProcess( new CreateInstance( $options ), $instance->getId() );
	}

	/**
	 * @param string $path
	 * @param InstanceEntity $sourceInstance
	 * @param string $displayName
	 * @param array $options
	 * @return string PID for the process started
	 * @throws Exception
	 */
	public function cloneInstance(
		string $path, InstanceEntity $sourceInstance, string $displayName, array $options = []
	): string {
		if ( $sourceInstance->getStatus() !== InstanceEntity::STATUS_READY ) {
			$this->throwException( InvalidArgumentException::class, 'wikifarm-error-source-instance-not-ready' );
		}
		$instance = $this->createEmptyInstance( $path, $displayName, $options );
		$options['instanceId'] = $instance->getId();
		$options['sourceInstanceId'] = $sourceInstance->getId();
		return $this->startProcess( new CloneInstance( $options, $this->farmConfig->get( 'dbType' ) ), $instance->getId() );
	}

	/**
	 * @param InstanceEntity $instanceEntity
	 * @param string|null $message
	 * @return void
	 */
	public function putInstanceInMaintenanceMode( InstanceEntity $instanceEntity, ?string $message = null ) {
		$instanceEntity->setStatus( InstanceEntity::STATUS_MAINTENANCE );
		if ( $message ) {
			$instanceEntity->setConfigItem( 'wgWikiFarmConfig_maintenanceMessage', $message );
		}
		$this->instanceStore->store( $instanceEntity );
	}

	/**
	 * @param InstanceEntity $instanceEntity
	 * @return void
	 */
	public function clearMaintenanceMode( InstanceEntity $instanceEntity ) {
		$instanceEntity->setStatus( InstanceEntity::STATUS_READY );
		$instanceEntity->removeConfigItem( 'wgWikiFarmConfig_maintenanceMessage' );
		$this->instanceStore->store( $instanceEntity );
	}

	/**
	 * @param string $path
	 * @return string
	 * @throws Exception
	 */
	public function getUrlForNewInstance( string $path ): string {
		$base = trim( $this->farmConfig->get( 'basePath' ), '/' );
		$scriptPath = $base . '/' . $path;
		$server = rtrim( $this->farmConfig->get( 'globalServer' ), '/' );

		if ( $this->farmConfig->get( 'useGlobalAccessControl' ) ) {
			// When using global access control, redirect to Access management page
			// `/wiki` article path is hardcoded in Dispatcher
			return $server . $scriptPath . '/wiki/Special:AccessManagement';
		}
		// Script path here would already have a leading / so we don't need to prefix
		// it with a slash below. Since we're already right trimming the trailing slash
		// from the server URL above, the slash in the script path would suffice here.
		// This avoids having a URLs after creating sub-wikis such as: `scheme://url//subwiki`
		// It should be: `scheme://url/subwiki`.
		return $server . $scriptPath;
	}

	/**
	 * @param string $path
	 * @param string $displayName
	 * @param array $options
	 * @return InstanceEntity
	 * @throws Exception
	 */
	public function createEmptyInstance( string $path, string $displayName, array $options = [] ): InstanceEntity {
		$this->assertCreatable( $path, $options['isSystemInstance'] ?? false );
		// Create empty instance shell
		$instance = $this->instanceStore->newEmptyInstance( $path, $this->getFarmConfig() );
		$instance->setDisplayName( $displayName );
		if ( isset( $options['lang'] ) ) {
			// Not the nicest that this is hardcoded here
			$instance->setConfigItem( 'wgLanguageCode', $options['lang'] );
		}

		$metadata = array_merge( $instance->getMetadata(), $options['metadata'] ?? [] );
		if ( isset( $options['userName'] ) ) {
			$metadata['creator'] = $options['userName'];
		}
		if ( array_key_exists( 'pinned', $metadata ) ) {
			$instance->setPinned( (bool)$metadata['pinned'] );
			unset( $metadata['pinned'] );
		}
		$instance->setMetadata( $metadata );

		if ( isset( $options['config'] ) ) {
			foreach ( $options['config'] as $key => $value ) {
				$instance->setConfigItem( $key, $value );
			}
		}
		$this->instanceStore->store( $instance );
		$this->wikiAccessLookup->setAccessLevelForInstance(
			$instance,
			$this->wikiAccessLookup->getAccessLevelForInstance( $instance )
		);
		return $instance;
	}

	/**
	 * @param InstanceEntity $instance
	 * @return string
	 * @throws Exception
	 */
	public function archiveInstance( InstanceEntity $instance ): string {
		return $this->startProcess( new ArchiveInstance( [ 'instanceId' => $instance->getId() ] ), $instance->getId() );
	}

	/**
	 * @param InstanceEntity $instance
	 * @return string
	 * @throws Exception
	 */
	public function purgeInstance( InstanceEntity $instance ): string {
		return $this->startProcess( new PurgeInstance( [ 'instanceId' => $instance->getId() ] ), $instance->getId() );
	}

	/**
	 * @param InstanceEntity $instance
	 * @param UserIdentity $actor
	 * @param ExporterFactory $exporterFactory
	 * @return string
	 * @throws Exception
	 */
	public function exportInstance(
		InstanceEntity $instance, UserIdentity $actor, ExporterFactory $exporterFactory
	): string {
		return $this->startProcess( $exporterFactory->getProcess( $instance, $actor ), $instance->getId() );
	}

	/**
	 * @param string $packageName
	 * @param ImporterFactory $importerFactory
	 * @return string
	 * @throws Exception
	 */
	public function importInstance( string $packageName, ImporterFactory $importerFactory ): string {
		return $this->startProcess( $importerFactory->getProcess( $packageName ), id: '' );
	}

	/**
	 * @param ManagedProcess $process
	 * @param string $id Instance id
	 * @return string
	 * @throws Exception
	 */
	private function startProcess( ManagedProcess $process, string $id ): string {
		$pid = $this->processManager->startProcess( $process );
		if ( !$pid ) {
			$this->logger->error( 'Failed to start process of type ' . get_class( $process ) );
			$this->throwException( RuntimeException::class, 'wikifarm-error-failed-to-start-process' );
		}
		if ( $id ) {
			$this->instanceStore->storeRunningProcess( $id, $pid, get_class( $process ) );
		}
		$this->logger->info( 'Started process of type ' . get_class( $process ) . ' with pid ' . $pid );
		return $pid;
	}

	/**
	 * @param InstanceEntity $instance
	 * @return IDatabase|null
	 */
	public function getDatabaseConnectionForInstance( InstanceEntity $instance ): ?IDatabase {
		return $this->getDatabaseConnectionForRawParams( $instance->getDbName(), $instance->getDBPrefix(), $instance->getDbSchemaName() );
	}

	/**
	 * TODO: This is duplicated in ManagementDatabaseFactory.
	 * @param string $dbName
	 * @param string $dbPrefix
	 * @param string|null $dbSchemaName
	 * @return Database|null
	 */
	public function getDatabaseConnectionForRawParams( string $dbName, string $dbPrefix, ?string $dbSchemaName = null ) {
		try {
			$db = $this->databaseFactory->create( $this->mainConfig->get( 'DBtype' ), [
				'host' => $this->mainConfig->get( 'DBserver' ),
				'user' => $this->mainConfig->get( 'DBuser' ),
				'password' => $this->mainConfig->get( 'DBpassword' ),
				'tablePrefix' => $dbPrefix,
				'dbname' => $dbName,
				'schema' => $dbSchemaName,
			] );
			if ( $this->mainConfig->get( 'DBtype' ) === 'postgres' && $db->getCurrentSchema() !== $dbSchemaName ) {
				// Pośtgres always returns a DB. If specified schema doesn't exist,
				// it just falls back to main, which is dangerous
				return null;
			}
			return $db;
		} catch ( \Throwable $ex ) {
			return null;
		}
	}

	/**
	 * @param string $path
	 * @param bool $isSystemInstance
	 * @return void
	 * @throws Exception
	 */
	public function assertCreatable( string $path, bool $isSystemInstance = false ) {
		if ( !$this->countLimiter->canCreate() ) {
			$this->throwException( InvalidArgumentException::class, 'wikifarm-error-instance-limit-reached' );
		}
		$this->assertValidPath( $path, $isSystemInstance );
	}

	/**
	 * @param string $path
	 * @param bool $isSystemInstance
	 * @return void
	 * @throws Exception
	 */
	private function assertValidPath( string $path, bool $isSystemInstance = false ) {
		if ( !$this->pathGenerator->checkIfValid( $path, userInput: !$isSystemInstance ) ) {
			$this->throwException( InvalidArgumentException::class, 'wikifarm-error-invalid-path' );
		}
	}

	/**
	 * @param string $class
	 * @param string $msgKey
	 * @throws Exception
	 */
	private function throwException( string $class, string $msgKey ) {
		throw new $class( Message::newFromKey( $msgKey )->plain() );
	}

	/**
	 * @return InstanceStore
	 */
	public function getStore(): InstanceStore {
		return $this->instanceStore;
	}

	/**
	 * @return LoggerInterface
	 */
	public function getLogger(): LoggerInterface {
		return $this->logger;
	}

	/**
	 * @return Config
	 */
	public function getFarmConfig(): Config {
		return $this->farmConfig;
	}

	/**
	 * @param InstanceEntity $instanceEntity
	 * @return void
	 */
	public function removeInstance( InstanceEntity $instanceEntity ) {
		$this->instanceStore->removeEntry( $instanceEntity );
	}

}
