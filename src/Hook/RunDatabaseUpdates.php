<?php

namespace BlueSpice\WikiFarm\Hook;

use BlueSpice\WikiFarm\Maintenance\CreateAccessToken;
use BlueSpice\WikiFarm\Maintenance\CreateCentralAccessToken;
use BlueSpice\WikiFarm\Maintenance\CreateSystemInstances;
use BlueSpice\WikiFarm\Maintenance\ImportDefaultContentFiles;
use BlueSpice\WikiFarm\Maintenance\PopulateGroupList;
use BlueSpice\WikiFarm\Maintenance\PopulateRoleInstancePath;
use BlueSpice\WikiFarm\Maintenance\PopulateWikiId;
use BlueSpice\WikiFarm\Maintenance\PromoteRootCreator;
use MediaWiki\Installer\Hook\LoadExtensionSchemaUpdatesHook;

class RunDatabaseUpdates implements LoadExtensionSchemaUpdatesHook {

	/**
	 * @inheritDoc
	 */
	public function onLoadExtensionSchemaUpdates( $updater ) {
		$dbType = $updater->getDB()->getType();
		$dir = $GLOBALS['IP'] . '/extensions/BlueSpiceWikiFarm';

		if ( defined( 'FARMER_IS_ROOT_WIKI_CALL' ) && FARMER_IS_ROOT_WIKI_CALL ) {
			// TODO: Dont create for instances
			$updater->addExtensionTable(
				'simple_farmer_instances',
				"$dir/db/$dbType/simple_farmer_instances.sql"
			);
			$updater->addExtensionField(
				'simple_farmer_instances',
				'sfi_wiki_id',
				"$dir/db/$dbType/simple_farmer_instances_wiki_id_patch.sql"
			);
			$updater->addExtensionField(
				'simple_farmer_instances',
				'sfi_pinned',
				"$dir/db/$dbType/simple_farmer_instances_pinned_patch.sql"
			);
			$updater->addExtensionField(
				'simple_farmer_instances',
				'sfi_database_schema',
				"$dir/db/$dbType/simple_farmer_instances_database_schema_patch.sql"
			);
			$updater->addPostDatabaseUpdateMaintenance( PopulateWikiId::class );

			$updater->addExtensionTable(
				'simple_farmer_processes',
				"$dir/db/$dbType/simple_farmer_processes.sql"
			);
		}

		// Table should exist on "shared user db", which might not be farm root
		$updater->addExtensionTable(
			'wikifarm_session_cache',
			"$dir/db/$dbType/wikifarm_session_cache.sql"
		);

		$updater->addExtensionTable(
			'wiki_team_roles',
			"$dir/db/$dbType/wiki_team_roles.sql"
		);
		$updater->addExtensionField(
			'wiki_team_roles',
			'wtr_wiki_id',
			"$dir/db/$dbType/wiki_team_roles_group_support.sql"
		);
		$updater->addExtensionField(
			'wiki_team_roles',
			'wtr_instance_path',
			"$dir/db/$dbType/wiki_team_roles_instance_path.sql"
		);

		$updater->addExtensionTable(
			'wikifarm_groups',
			"$dir/db/$dbType/wikifarm_groups.sql"
		);
		$updater->addExtensionTable(
			'wiki_access_levels',
			"$dir/db/$dbType/wiki_access_levels.sql"
		);
		$updater->addExtensionTable(
			'wiki_farm_global_image_usage',
			"$dir/db/$dbType/wiki_farm_global_image_usage.sql"
		);

		$updater->addPostDatabaseUpdateMaintenance( PromoteRootCreator::class );
		$updater->addPostDatabaseUpdateMaintenance( CreateSystemInstances::class );
		$updater->addPostDatabaseUpdateMaintenance( CreateAccessToken::class );
		$updater->addPostDatabaseUpdateMaintenance( CreateCentralAccessToken::class );
		$updater->addPostDatabaseUpdateMaintenance( PopulateGroupList::class );
		$updater->addPostDatabaseUpdateMaintenance( PopulateRoleInstancePath::class );
		$updater->addPostDatabaseUpdateMaintenance( ImportDefaultContentFiles::class );
	}
}
