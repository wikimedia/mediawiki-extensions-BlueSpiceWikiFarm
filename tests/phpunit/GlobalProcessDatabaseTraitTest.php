<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\WikiFarm\ProcessQueue\FarmProcessQueue;
use BlueSpice\WikiFarm\ProcessQueue\WikiCronDatabaseStore;
use MediaWiki\Config\HashConfig;
use PHPUnit\Framework\TestCase;
use Wikimedia\Rdbms\IDatabase;
use Wikimedia\Rdbms\ILoadBalancer;
use Wikimedia\TestingAccessWrapper;

/**
 * The management DB connection is shared within the process, the
 * WikiCron store and the process queue must not close it (ERM52072)
 *
 * @covers \BlueSpice\WikiFarm\ProcessQueue\GlobalProcessDatabaseTrait
 */
class GlobalProcessDatabaseTraitTest extends TestCase {

	/**
	 * @covers \BlueSpice\WikiFarm\ProcessQueue\WikiCronDatabaseStore::tryCloseDb
	 * @return void
	 */
	public function testWikiCronStoreDoesNotCloseConnection() {
		$store = TestingAccessWrapper::newFromObject( new WikiCronDatabaseStore(
			$this->createMock( ILoadBalancer::class ), new HashConfig( [] ), 'w', true
		) );
		$store->tryCloseDb( $this->getDbMock() );
	}

	/**
	 * @covers \BlueSpice\WikiFarm\ProcessQueue\FarmProcessQueue::tryClose
	 * @return void
	 */
	public function testProcessQueueDoesNotCloseConnection() {
		$queue = TestingAccessWrapper::newFromObject( new FarmProcessQueue(
			$this->createMock( ILoadBalancer::class ), new HashConfig( [] ), 'w', true
		) );
		$queue->tryClose( $this->getDbMock(), __METHOD__ );
	}

	/**
	 * @return IDatabase
	 */
	private function getDbMock(): IDatabase {
		$db = $this->createMock( IDatabase::class );
		$db->expects( $this->never() )->method( 'close' );
		return $db;
	}
}
