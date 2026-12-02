<?php

use BlueSpice\WikiFarm\InstanceCliInstaller;
use MediaWiki\Installer\Installer;
use MediaWiki\Installer\InstallException;
use MediaWiki\Maintenance\Maintenance;
use MediaWiki\Maintenance\MaintenanceFatalError;

$mwInstallPath = getenv( 'MW_INSTALL_PATH' ) !== false
	? getenv( 'MW_INSTALL_PATH' )
	: dirname( __DIR__, 5 );

require_once $mwInstallPath . '/maintenance/Maintenance.php';
unset( $mwInstallPath );

define( 'MW_CONFIG_CALLBACK', [ Installer::class, 'overrideConfig' ] );
define( 'MEDIAWIKI_INSTALL', true );

class InstallInstance extends Maintenance {

	public function __construct() {
		parent::__construct();
		$this->addOption( 'instanceDisplayName', 'Display name for the new instance', true, true );
		$this->addOption( 'scriptpath', 'Script path for the new instance', true, true );
		$this->addOption( 'dbname', 'DB name the new instance', true, true );
		$this->addOption( 'dbtype', 'DB type the new instance', true, true );
		$this->addOption( 'dbprefix', 'DB prefix the new instance', true, true );
		$this->addOption( 'dbschema', 'DB schema the new instance', false, true );
		$this->addOption( 'dbserver', 'The name or IP address of the database server', true, true );
		$this->addOption( 'dbuser', 'The username of accessing the database server', true, true );
		$this->addOption( 'dbpass', 'The password of accessing the database server', true, true );
		$this->addOption( 'lang', 'The language to be used', false, true );
		$this->addOption( 'server', 'Server domain to be used', false, true );
		$this->addOption( 'adminuser', 'The username of the administrator', false, true );
	}

	/**
	 * @return void
	 * @throws InstallException
	 * @throws MaintenanceFatalError
	 */
	public function execute() {
		try {
			$params = [
				'scriptpath' => $this->getOption( 'scriptpath' ),
				'dbname' => $this->getOption( 'dbname' ),
				'dbtype' => $this->getOption( 'dbtype' ),
				'dbserver' => $this->getOption( 'dbserver' ),
				'dbuser' => $this->getOption( 'dbuser' ),
				'dbpass' => $this->getOption( 'dbpass' ),
				'dbprefix' => $this->getOption( 'dbprefix' ),
				'server' => $this->getOption( 'server' ),
				'pass' => MWCryptRand::generateHex( 16 ),
				'lang' => $this->getOption( 'lang' )
			];
			if ( $this->hasOption( 'dbschema' ) && !empty( $this->getOption( 'dbschema' ) ) ) {
				$params['dbschema'] = $this->getOption( 'dbschema' );
			}
			$installer = new InstanceCliInstaller(
				$this->getOption( 'instanceDisplayName' ),
				admin: $this->getOption( 'adminuser' ) ?? 'WikiSysop',
				options: $params
			);
		} catch ( InstallException $e ) {
			$this->error( $e->getStatus() );
			return false;
		}

		$status = $installer->execute();
		if ( !$status->isGood() ) {
			$this->fatalError( $status->getMessage()->inLanguage( 'en' )->text() );
			return false;
		}

		return true;
	}
}

$maintClass = InstallInstance::class;
require_once RUN_MAINTENANCE_IF_MAIN;
