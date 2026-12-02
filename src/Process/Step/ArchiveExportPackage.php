<?php

namespace BlueSpice\WikiFarm\Process\Step;

use BlueSpice\WikiFarm\InstanceManager;
use BlueSpice\WikiFarm\Storage\InstanceTransaction;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHelper;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageTransaction;
use RuntimeException;

class ArchiveExportPackage extends InstanceAwareStep {

	/**
	 * @param InstanceManager $instanceManager
	 * @param StorageHandler $storageHandler
	 * @param string $instanceId
	 * @throws \Exception
	 */
	public function __construct(
		InstanceManager $instanceManager,
		private readonly StorageHandler $storageHandler,
		string $instanceId
	) {
		parent::__construct( $instanceManager, $instanceId );
	}

	/**
	 * @param array $data
	 * @return array
	 */
	public function execute( $data = [] ): array {
		$packageFile = $data['packageFile'] ?? null;
		$packageContainer = $data['packageContainer'] ?? 'export-import';
		if ( !is_string( $packageFile ) || $packageFile === '' ) {
			throw new RuntimeException( 'Export package file is missing' );
		}
		if ( !is_string( $packageContainer ) || $packageContainer === '' ) {
			$packageContainer = 'export-import';
		}

		$backend = $this->storageHandler->getBackend(
			$this->getInstanceManager()->getFarmConfig()->get( 'instanceStorageBackend' )
		);
		$storageHelper = new StorageHelper( $backend );
		$sourcePackage = $backend->getLocalCopy( [
			'src' => $storageHelper->compileZonePath( '', $packageFile, $packageContainer )
		] );
		if ( !$sourcePackage ) {
			throw new RuntimeException( "Failed to fetch export package: {$packageFile}" );
		}

		$status = ( new InstanceTransaction( $backend ) )
			->storeToArchive( $sourcePackage->getPath(), $packageFile )
			->commit();
		if ( !$status->isOK() ) {
			throw new RuntimeException( 'Failed to store package in archive directory' );
		}

		$cleanupStatus = ( new StorageTransaction( $backend ) )
			->setContainer( $packageContainer )
			->delete( $packageFile, '' )
			->commit();
		if ( !$cleanupStatus->isOK() ) {
			$this->getInstanceManager()->getLogger()->warning(
				'Failed to remove export package after archiving', [ 'packageFile' => $packageFile ]
			);
		}

		$data['archivePackageFile'] = $packageFile;
		return $data;
	}
}
