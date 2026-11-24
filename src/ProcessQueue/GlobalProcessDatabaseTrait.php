<?php

namespace BlueSpice\WikiFarm\ProcessQueue;

use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use Wikimedia\Rdbms\DatabaseFactory;
use Wikimedia\Rdbms\IDatabase;

trait GlobalProcessDatabaseTrait {

	/**
	 * @param int $type
	 * @return IDatabase
	 */
	protected function getDB( int $type = DB_REPLICA ): IDatabase {
		$dbType = $this->farmConfig->get( 'managementDBtype' );
		return ( new DatabaseFactory() )->create(
			$dbType, [
				'host' => $this->farmConfig->get( 'managementDBserver' ),
				'user' => $this->farmConfig->get( 'managementDBuser' ),
				'password' => $this->farmConfig->get( 'managementDBpassword' ),
				'tablePrefix' => $this->farmConfig->get( 'managementDBprefix' ),
				'dbname' => $this->farmConfig->get( 'managementDBname' ),
			] + ManagementDatabaseFactory::getTypeSpecificParams( $dbType )
		);
	}
}
