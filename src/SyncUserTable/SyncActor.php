<?php

namespace BlueSpice\WikiFarm\SyncUserTable;

use BlueSpice\WikiFarm\ISyncUserTable;
use Wikimedia\Rdbms\IDatabase;

class SyncActor implements ISyncUserTable {

	/**
	 * @inheritDoc
	 */
	public function getRelatedTables(): array {
		return [
			'archive' => 'ar_actor',
			'block' => 'bl_by_actor',
			'image' => 'img_actor',
			'oldimage' => 'oi_actor',
			'filearchive' => 'fa_actor',
			'recentchanges' => 'rc_actor',
			'logging' => 'log_actor',
			'echo_event' => 'event_agent_id',
			'revision' => 'rev_actor',
			'revision_actor_temp' => 'revactor_actor',

			// Extension tables
			'bs_extendedsearch_history' => 'esh_actor',
			'bs_extendedsearch_trace' => 'est_actor',
			'bs_privacy_request' => 'pr_actor',
			'bs_rating' => 'rat_actor',
			'bs_readconfirmation' => 'rc_actor',
			'bs_readers' => 'readers_actor',
			'bs_reminder' => 'rem_actor',
			'bs_whoisonline' => 'wo_actor',
			'checklist_items' => 'ci_author_actor',
			'collabpad_acl_token' => 'cat_actor',
			'cs_votes' => 'cst_v_actor',
			'cs_watchlist' => 'cst_wl_actor',
			'edit_comments_comments' => 'ecc_actor',
			'form_data' => 'fd_actor',
			'issuetrackerlinks_auth_tokens' => 'itlat_actor',
			'ldap_domains' => 'domain_actor',
			'notifications_event' => 'ne_agent_actor',
			'notifications_instance' => 'ni_target_actor',
			'notifications_web_query_store' => 'nwqs_target_actor',
			'page_checkout_event' => 'pce_actor',
			'page_checkout_locks' => 'pcl_actor_id',
			'page_read_confirmations' => 'prc_actor',
			'push_history' => 'ph_actor',
			'simple_tasks' => 'st_actor',
			'stable_points' => 'sp_actor',
			'user_mentions' => [ 'um_actor', 'um_author_actor' ],
			'uto_tasks' => 'uto_actor_id',
			'wopi_lock' => 'wl_last_writer_actor',
			'workflows_state' => 'wfs_initiator_actor'
		];
	}

	/**
	 * @inheritDoc
	 */
	public function getPrimaryKey(): string {
		return 'actor_id';
	}

	/**
	 * @inheritDoc
	 */
	public function getStringIdentifier( array $row ): string {
		return "Actor < {$row['actor_name']} (user_id = {$row['actor_user']}) >";
	}

	/**
	 * @inheritDoc
	 */
	public function syncRow( IDatabase $db, array $row ): int {
		unset( $row['actor_id'] );

		$db->insert(
			'actor',
			$row,
			__METHOD__
		);

		return $db->insertId();
	}

	/**
	 * @inheritDoc
	 */
	public function existsInDb( IDatabase $db, array $row ): bool {
		$actorId = $db->selectField(
			'actor',
			'actor_id',
			[
				'actor_name' => $row['actor_name']
			],
			__METHOD__
		);

		return (bool)$actorId;
	}

	/**
	 * @inheritDoc
	 */
	public function getExistingRowId( IDatabase $db, array $row ): int {
		return $db->selectField(
			'actor',
			'actor_id',
			[
				'actor_name' => $row['actor_name']
			],
			__METHOD__
		);
	}
}
