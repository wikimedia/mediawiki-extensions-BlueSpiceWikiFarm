<?php

namespace BlueSpice\WikiFarm;

use MediaWiki\Config\HashConfig;
use MediaWiki\WikiMap\WikiMap;
use Wikimedia\Rdbms\DatabaseDomain;

class DefaultConfig extends HashConfig {

	/**
	 * @param array $globals
	 */
	public function __construct( $globals ) {
		$IP = $globals['IP'];

		parent::__construct( [

			/**
			 * Where should WikiFarm save the configuration files and
			 * file repositories for each wiki instance?
			 * The directory must be readable AND writable by the server process.
			 */
			'instanceDirectory' => "$IP/_sf_instances/",

			/**
			 * Where should WikiFarm save backups in case an instance is being deleted?
			 * The directory must be readable AND writable by the server process.
			 */
			'archiveDirectory' => "$IP/_sf_archive/",

			/**
			 * Where should WikiFarm save the export/import files?
			 */
			'exportImportDirectory' => "$IP/_sf_export_import/",

			/**
			 * The web accessible path to the file repository directory.
			 */
			'instancePath' => '/w/_sf_instances/',

			/**
			 * User credentials for the database user, which have the permissions needed,
			 * to create or delete wiki instances.
			 */
			'dbAdminUser' => $globals['wgDBuser'],
			'dbAdminPassword' => $globals['wgDBpassword'],

			/**
			 * The server name of the wiki farm
			 */
			'globalServer' => $globals['wgServer'],

			/**
			 * The article path of the wiki farm
			 */
			'globalArticlePath' => $globals['wgArticlePath'],

			/**
			 * The upload path of the wiki farm
			 */
			'globalUploadPath' => $globals['wgUploadPath'],

			/**
			 * Common prefix for all automatically created databases.
			 */
			'dbPrefix' => 'wiki_',

			/**
			 * The database type for the wiki farm. This is usually "mysql" or "postgres".
			 */
			'dbType' => $globals['wgDBtype'],

			/**
			 * Should WikiFarm use a shared database for all wiki instances or create
			 * a dedicated database for each instance.
			 * For reasons of performance, each instance should have a dedicated database.
			 */
			'useSharedDB' => false,
			'sharedDBname' => $globals['wgDBname'],
			'LocalSettingsAppendPath' => "$IP/LocalSettings.BlueSpice.php",

			'basePath' => '',

			/**
			 * Location of directory with "pm-settings.php", "gm-settings.php",
			 * "nm-settings.php", ...
			 */
			'templateConfigDirectory' => dirname( __DIR__ ) . '/doc/config.template',

			/**
			 * If wiki instance name is not specified in the URL, this is what is send to the
			 * client in a 'Location' header
			 */
			'defaultRedirect' => '/w',

			/**
			 * Max number of instances that can be created. If null, there is no limit.
			 */
			'instanceLimit' => null,

			/**
			 * Connect to management database for access to instance data
			 */
			'managementDBserver' => $globals['wgDBserver'],
			'managementDBtype' => $globals['wgDBtype'],
			'managementDBname' => $globals['wgDBname'],
			'managementDBmwschema' => $globals['wgDBtype'] === 'postgres' ? $globals['wgDBmwschema'] : null,
			'managementDBuser' => $globals['wgDBuser'],
			'managementDBpassword' => $globals['wgDBpassword'],
			'managementDBprefix' => $globals['wgDBprefix'],

			/**
			 * Share users and user sessions between instances
			 */
			'shareUsers' => false,
			'shareUserSessions' => false,
			/**
			 * Only if users are stored in a dedicated database, otherwise management DB is used
			 */
			'sharedUserDBname' => null,
			'sharedUserDBprefix' => '',
			'sharedUserDBmwschema' => null,

			/**
			 * Url used for inter-instance communication
			 */
			'internalServer' => $globals['wgServer'],

			/**
			 * Name for root instance
			 */
			'rootInstanceName' => $globals['wgSitename'],

			/**
			 * Set dynamically to all available active instances
			 */
			'interwikiLinks' => [],

			/**
			 * Should shared search look into main instance
			 */
			'searchInMainInstance' => true,

			/**
			 * Set dinamically to all available active instances
			 */
			'searchTargets' => [],

			/**
			 * If true, user permission assignments will be done globally and automatically
			 * Not compatible with BlueSpicePermissionManager!
			 */
			'useGlobalAccessControl' => false,

			/**
			 * If true, search will return results from all accessible instances
			 * Not compatible with BlueSpiceInterwikiSearch!
			 */
			'useUnifiedSearch' => false,

			/**
			 * If true, the wiki farm will use a shared instance for files and templates
			 */
			'useSharedResources' => false,

			/**
			 * If true, an instances menu will be added to header
			 */
			'showInstancesMenu' => false,

			/**
			 * Path to the shared resources wiki
			 */
			'sharedResourcesWikiPath' => '-shared',

			/**
			 * List of groups to be given all-access, overriding normal AccessControl group assignments (NEO)
			 */
			'superAccessGroups' => [],

			/**
			 * Access levels that can be set for a wiki. "public" (anonymous users can edit) is not available
			 * in every edition, e.g. not in BlueSpice Galaxy CE ("Glacier")
			 */
			'accessLevels' => [ 'protected', 'private' ],

			/**
			 * Name of the admin user created by the installer.
			 * Gets admin access to the root wiki and system instances on installation
			 */
			'initialAdminUser' => null,

			/**
			 * List of groups that cannot read current instance
			 */
			'instanceRestrictedGroups' => [],

			/**
			 * List of users that cannot read current instance
			 */
			'instanceRestrictedUsers' => [],
			/**
			 * MediaWiki WikiID for the root instance
			 */
			'rootInstanceWikiId' => WikiMap::getWikiIdFromDbDomain(
				new DatabaseDomain(
					$globals['wgDBname'],
					schema: $globals['wgDBmwschema'] ?? null,
					prefix: $globals['wgDBprefix']
				)
			),

			/**
			 * Callback function to be called when the maintenance screen is loaded
			 * Use it to load dependencies for the maintenance screen
			 */
			'maintenanceScreenLoadCallback' => null,
		] );
	}
}
