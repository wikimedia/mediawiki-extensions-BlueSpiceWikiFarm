<?php

namespace BlueSpice\WikiFarm\Process;

use BlueSpice\WikiFarm\Export\Step\Cleanup;
use BlueSpice\WikiFarm\Export\Step\CreateManifest;
use BlueSpice\WikiFarm\Export\Step\CreatePackage;
use BlueSpice\WikiFarm\Export\Step\ExportDatabaseData;
use BlueSpice\WikiFarm\Export\Step\ExportDatabaseSchema;
use BlueSpice\WikiFarm\Export\Step\ExportImages;
use BlueSpice\WikiFarm\Export\Step\PrepareTarget;
use BlueSpice\WikiFarm\Process\Step\ArchiveExportPackage;
use BlueSpice\WikiFarm\Process\Step\RunPostInstanceDeletionCommands;
use BlueSpice\WikiFarm\Process\Step\RunPreInstanceDeletionCommands;
use MWStake\MediaWiki\Component\ProcessManager\ManagedProcess;

class ArchiveInstance extends ManagedProcess {

	/** @var array */
	protected $data;

	/**
	 * @param array $data
	 */
	public function __construct( array $data ) {
		$this->data = $data;

		parent::__construct( [], 3600 );
	}

	/**
	 * @return array[]
	 */
	public function getSteps(): array {
		return [
			'run-pre-instance-deletion-commands' => [
				'class' => RunPreInstanceDeletionCommands::class,
				'args' => [ $this->data['instanceId'] ],
				'services' => [ 'BlueSpiceWikiFarm.InstanceManager', 'MainConfig' ]
			],
			'prepare-archive' => [
				'class' => PrepareTarget::class,
				'services' => [ 'MWStake.StorageUtilities', 'FormatterFactory', 'ContentLanguage' ],
				'args' => [ 'BlueSpiceWikiFarm.Export', $this->data['instanceId'] ]
			],
			'archive-db-schema' => [
				'class' => ExportDatabaseSchema::class,
				'services' => [
					'BlueSpiceWikiFarm.InstanceManager',
					'BlueSpiceWikiFarm.Util.DoctrineDatabaseConnection',
					'MWStake.StorageUtilities',
					'FormatterFactory',
					'ContentLanguage'
				],
				'args' => [ 'BlueSpiceWikiFarm.Export', $this->data['instanceId'] ]
			],
			'archive-db-data' => [
				'class' => ExportDatabaseData::class,
				'services' => [
					'HookContainer',
					'BlueSpiceWikiFarm.InstanceManager',
					'BlueSpiceWikiFarm.Util.DoctrineDatabaseConnection',
					'MWStake.StorageUtilities',
					'FormatterFactory',
					'ContentLanguage'
				],
				'args' => [ 'BlueSpiceWikiFarm.Export', $this->data['instanceId'] ]
			],
			'archive-images' => [
				'class' => ExportImages::class,
				'services' => [
					'HookContainer',
					'BlueSpiceWikiFarm.InstanceManager',
					'MWStake.StorageUtilities',
					'FormatterFactory',
					'ContentLanguage'
				],
				'args' => [ 'BlueSpiceWikiFarm.Export', $this->data['instanceId'] ]
			],
			'create-archive-manifest' => [
				'class' => CreateManifest::class,
				'services' => [
					'BlueSpiceWikiFarm.InstanceManager',
					'MWStake.StorageUtilities',
					'FormatterFactory',
					'ContentLanguage',
					'HookContainer',
					'BlueSpiceWikiFarm.ManagementDatabaseFactory'
				],
				'args' => [ 'BlueSpiceWikiFarm.Export', $this->data['instanceId'] ],
			],
			'create-archive' => [
				'class' => CreatePackage::class,
				'services' => [
					'BlueSpiceWikiFarm.InstanceManager',
					'MWStake.StorageUtilities',
					'FormatterFactory',
					'ContentLanguage',
					'UserFactory',
					'MWStake.Notifier'
				],
				'args' => [ 'BlueSpiceWikiFarm.Export', $this->data['instanceId'], null ],
			],
			'archive-store-package' => [
				'class' => ArchiveExportPackage::class,
				'args' => [ $this->data['instanceId'] ],
				'services' => [ 'BlueSpiceWikiFarm.InstanceManager', 'MWStake.StorageUtilities' ]
			],
			'cleanup-archive' => [
				'class' => Cleanup::class,
				'services' => [ 'MWStake.StorageUtilities', 'FormatterFactory', 'ContentLanguage' ],
				'args' => [ 'BlueSpiceWikiFarm.Export' ]
			],
			'purge-instance' => [
				'class' => Step\PurgeInstance::class,
				'args' => [ $this->data['instanceId'] ],
				'services' => [
					'BlueSpiceWikiFarm.InstanceManager', 'MainConfig', 'MWStake.StorageUtilities',
					'BlueSpiceWikiFarm.WikiAccessLookup', 'BlueSpiceWikiFarm.AccessControlStore',
					'BlueSpiceWikiFarm.GroupRoleManager'
				]
			],
			'run-post-instance-deletion-commands' => [
				'class' => RunPostInstanceDeletionCommands::class,
				'args' => [ $this->data['instanceId'] ],
				'services' => [ 'BlueSpiceWikiFarm.InstanceManager', 'MainConfig' ]
			],
		];
	}
}
