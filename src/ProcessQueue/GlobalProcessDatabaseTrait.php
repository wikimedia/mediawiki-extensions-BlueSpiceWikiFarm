<?php

namespace BlueSpice\WikiFarm\ProcessQueue;

use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use Wikimedia\Rdbms\IDatabase;

trait GlobalProcessDatabaseTrait {

	/**
	 * Shared connection to the management database
	 *
	 * @param int $type
	 * @return IDatabase
	 */
	protected function getDB( int $type = DB_REPLICA ): IDatabase {
		return ( new ManagementDatabaseFactory( $this->farmConfig ) )->getManagementConnection();
	}

	/**
	 * The connection from `getDB` is shared, it must not be closed.
	 * Overrides `LocalDatabaseStore::tryCloseDb` (WikiCron)
	 *
	 * @param IDatabase|null $db
	 * @return void
	 */
	protected function tryCloseDb( ?IDatabase $db ) {
	}

	/**
	 * The connection from `getDB` is shared, it must not be closed.
	 * Overrides `SimpleDatabaseQueue::tryClose` (ProcessManager)
	 *
	 * @param IDatabase $db
	 * @param string $method
	 * @return void
	 */
	protected function tryClose( IDatabase $db, string $method ) {
	}
}
