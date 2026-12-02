<?php

namespace BlueSpice\WikiFarm\Export\Step;

use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHelper;
use MWStake\MediaWiki\Component\ProcessManager\InterruptingProcessStep;

class Cleanup extends ExportStep implements InterruptingProcessStep {
	/**
	 * @return void
	 */
	protected function runStep(): void {
		$tempBackend = $this->storage->getTempBackend();
		$storageHelper = new StorageHelper( $tempBackend );
		$files = $tempBackend->getFileList( [
			'dir' => $storageHelper->compileZonePath( $this->getExportDirectory() ),
			'topOnly' => false,
		] );
		$this->runTempTransactionInBatches(
			$files,
			function ( $transaction, string $file ): bool {
				$transaction->delete( $file, $this->getExportDirectory() );
				return true;
			}
		);
	}
}
