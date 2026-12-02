<?php

namespace BlueSpice\WikiFarm\Import\Step;

use BlueSpice\WikiFarm\AccessControl\IAccessStore;
use BlueSpice\WikiFarm\AccessControl\InstanceGroupCreator;
use BlueSpice\WikiFarm\InstanceManager;
use BlueSpice\WikiFarm\Process\Step\CopyUser;
use Exception;
use MediaWiki\Language\FormatterFactory;
use MediaWiki\Language\Language;
use MediaWiki\User\UserFactory;
use MediaWiki\User\UserGroupManager;
use MWStake\MediaWiki\Component\FileStorageUtilities\StorageHandler;
use MWStake\MediaWiki\Component\ProcessManager\InterruptingProcessStep;
use Wikimedia\Rdbms\ILoadBalancer;

class CopyImportUser extends ImportStep implements InterruptingProcessStep {

	/**
	 * @param InstanceManager $instanceManager
	 * @param ILoadBalancer $lb
	 * @param IAccessStore $accessStore
	 * @param UserFactory $userFactory
	 * @param InstanceGroupCreator $instanceGroupCreator
	 * @param UserGroupManager $groupManager
	 * @param StorageHandler $storage
	 * @param FormatterFactory $formatterFactory
	 * @param Language $language
	 * @param string $loggerName
	 * @param string $userName
	 */
	public function __construct(
		private readonly InstanceManager $instanceManager,
		private readonly ILoadBalancer $lb,
		private readonly IAccessStore $accessStore,
		private readonly UserFactory $userFactory,
		private readonly InstanceGroupCreator $instanceGroupCreator,
		private readonly UserGroupManager $groupManager,
		StorageHandler $storage,
		FormatterFactory $formatterFactory,
		Language $language,
		string $loggerName,
		private readonly string $userName
	) {
		parent::__construct( $storage, $formatterFactory, $language, $loggerName );
	}

	/**
	 * @return void
	 * @throws Exception
	 */
	protected function runStep(): void {
		$instanceId = $this->getInstanceId();
		if ( !$instanceId ) {
			throw new Exception( 'Cannot copy user: created instance id missing' );
		}

		$copyUser = new CopyUser(
			$this->instanceManager,
			$this->lb,
			$this->accessStore,
			$this->userFactory,
			$this->instanceGroupCreator,
			$this->groupManager,
			$instanceId,
			$this->userName
		);
		$copyUser->execute( $this->data );
	}
}
