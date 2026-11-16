<?php

namespace BlueSpice\WikiFarm;

use Exception;
use MediaWiki\Config\Config;
use MediaWiki\Hook\LinksUpdateCompleteHook;
use MediaWiki\Hook\PageMoveCompleteHook;
use MediaWiki\Html\Html;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\Logging\ManualLogEntry;
use MediaWiki\Page\Hook\ImagePageAfterImageLinksHook;
use MediaWiki\Page\Hook\PageDeleteCompleteHook;
use MediaWiki\Page\Hook\PageUndeleteCompleteHook;
use MediaWiki\Page\ProperPageIdentity;
use MediaWiki\Permissions\Authority;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\TitleFactory;
use MediaWiki\WikiMap\WikiMap;
use Psr\Log\LoggerInterface;
use Wikimedia\Rdbms\ILoadBalancer;

class GlobalImageUsage implements
	LinksUpdateCompleteHook,
	PageMoveCompleteHook,
	PageDeleteCompleteHook,
	PageUndeleteCompleteHook,
	ImagePageAfterImageLinksHook
{

	private const TABLE = 'wiki_farm_global_image_usage';

	/** @var LoggerInterface */
	private LoggerInterface $logger;

	/**
	 * @param ManagementDatabaseFactory $managementDatabaseFactory
	 * @param ILoadBalancer $dbLoadBalancer
	 * @param InstanceStore $instanceStore
	 * @param Config $farmConfig
	 * @param TitleFactory $titleFactory
	 */
	public function __construct(
		private readonly ManagementDatabaseFactory $managementDatabaseFactory,
		private readonly ILoadBalancer $dbLoadBalancer,
		private readonly InstanceStore $instanceStore,
		private readonly Config $farmConfig,
		private readonly TitleFactory $titleFactory
	) {
		$this->logger = LoggerFactory::getInstance( 'WikiFarm.GlobalImageUsage' );
	}

	/**
	 * @inheritDoc
	 */
	public function onLinksUpdateComplete( $linksUpdate, $ticket ) {
		if ( !is_object( $linksUpdate ) || !method_exists( $linksUpdate, 'getTitle' ) ) {
			return;
		}

		$title = $linksUpdate->getTitle();
		if ( !$title || !method_exists( $title, 'getDBkey' ) || !method_exists( $title, 'getNamespace' ) ) {
			return;
		}

		$pageId = method_exists( $linksUpdate, 'getPageId' ) ?
			$linksUpdate->getPageId() :
			$title->getArticleID();
		if ( $pageId <= 0 ) {
			return;
		}

		$this->refreshPageUsage( $pageId, $title->getNamespace(), $title->getDBkey() );
	}

	/**
	 * @inheritDoc
	 */
	public function onPageDeleteComplete(
		ProperPageIdentity $page, Authority $deleter, string $reason, int $pageID, RevisionRecord $deletedRev,
		ManualLogEntry $logEntry, int $archivedRevisionCount
	) {
		if ( $pageID <= 0 ) {
			return;
		}
		$this->deletePageUsage( $pageID );
	}

	/**
	 * @inheritDoc
	 */
	public function onPageMoveComplete( $old, $new, $user, $pageid, $redirid, $reason, $revision ) {
		if (
			$pageid <= 0 ||
			!is_object( $new ) ||
			!method_exists( $new, 'getNamespace' ) ||
			!method_exists( $new, 'getDBkey' )
		) {
			return;
		}

		$this->refreshPageUsage( $pageid, $new->getNamespace(), $new->getDBkey() );
	}

	/**
	 * @inheritDoc
	 */
	public function onPageUndeleteComplete(
		ProperPageIdentity $page, Authority $restorer, string $reason, RevisionRecord $restoredRev,
		ManualLogEntry $logEntry, int $restoredRevisionCount, bool $created, array $restoredPageIds
	): void {
		$pageId = $page->getId();
		if ( !$pageId ) {
			return;
		}
		$this->refreshPageUsage( $pageId, $page->getNamespace(), $page->getDBkey() );
	}

	/**
	 * @param mixed $imagePage
	 * @param string &$html
	 * @return void
	 */
	public function onImagePageAfterImageLinks( $imagePage, &$html ): void {
		if (
			!$this->isSharingResources() ||
			FARMER_CALLED_INSTANCE !== $this->farmConfig->get( 'sharedResourcesWikiPath' )
		) {
			return;
		}
		if ( !is_object( $imagePage ) || !method_exists( $imagePage, 'getTitle' ) ) {
			return;
		}

		$title = $imagePage->getTitle();
		if ( !$title ) {
			return;
		}
		$fileName = (string)$title->getDBkey();
		if ( $fileName === '' ) {
			return;
		}

		$globalDb = $this->managementDatabaseFactory->getManagementConnection();
		$rows = $globalDb->newSelectQueryBuilder()
			->from( self::TABLE )
			->select( [
				'wfgiu_instance_path',
				'wfgiu_page_namespace',
				'wfgiu_page_title'
			] )
			->where( [
				'wfgiu_file_name' => $fileName
			] )
			->caller( __METHOD__ )
			->orderBy( 'wfgiu_instance_path', 'ASC' )
			->orderBy( 'wfgiu_page_namespace', 'ASC' )
			->orderBy( 'wfgiu_page_title', 'ASC' )
			->fetchResultSet();

		$items = [];
		$instances = [];
		foreach ( $rows as $row ) {
			$instancePath = (string)$row->wfgiu_instance_path;
			if ( $instancePath === FARMER_CALLED_INSTANCE ) {
				continue;
			}
			if ( !isset( $instance[$instancePath] ) ) {
				$instance = $instancePath === 'w' ? new RootInstanceEntity() :
					$this->instanceStore->getInstanceByPath( $instancePath );
				if ( !$instance ) {
					continue;
				}
				$instances[$instancePath] = $instance;
			} else {
				$instance = $instances[$instancePath];
			}

			$interwiki = $instance->getInterwiki();
			if ( !$interwiki ) {
				continue;
			}

			$pageTitle = $this->titleFactory->makeTitle(
				(int)$row->wfgiu_page_namespace,
				(string)$row->wfgiu_page_title
			);
			$targetTitle = $this->titleFactory->newFromText(
				$interwiki . ':' . $pageTitle->getPrefixedDBkey()
			);
			if ( !$targetTitle ) {
				continue;
			}

			$color = $instance->getMetadata()['instanceColor'];
			$bg = $color['background'] ?? '#3e5389';
			$fg = $color['lightText'] ? '#fff' : '#000';

			$badge = Html::element( 'span', [
				'class' => 'badge wikifarm-back-link-badge',
				'style' => "background-color:$bg;color:$fg;"
			], $instance->getDisplayName() );

			$backTo =
				FARMER_CALLED_INSTANCE_OBJECT->getInterwiki() . ':' .
				$title->getPrefixedDBkey();

			$items[] = Html::rawElement(
				'li',
				[],
				Html::rawElement(
					'a',
					[ 'href' => $targetTitle->getLocalURL( [ 'backTo' => $backTo ] ) ],
					$badge . $pageTitle->getPrefixedText()
				)
			);
		}
		$globalDb->close( __METHOD__ );

		if ( $items === [] ) {
			return;
		}

		$html .= Html::rawElement(
			'div',
			[ 'class' => 'wikifarm-global-image-usage' ],
			Html::element( 'h2', [], wfMessage( 'wikifarm-global-image-usage-heading' )->text() ) .
			Html::rawElement( 'ul', [], implode( '', $items ) )
		);
	}

	/**
	 * @param int $pageId
	 * @param int $namespace
	 * @param string $title
	 * @return void
	 * @throws Exception
	 */
	private function refreshPageUsage( int $pageId, int $namespace, string $title ): void {
		if ( !$this->isSharingResources() ) {
			return;
		}
		$wikiId = WikiMap::getCurrentWikiId();
		if ( !$wikiId ) {
			return;
		}
		$instancePath = defined( 'FARMER_CALLED_INSTANCE' ) ? FARMER_CALLED_INSTANCE : 'w';

		$localDb = $this->dbLoadBalancer->getConnection( DB_PRIMARY );
		$images = $this->getImageNamesForPage( $localDb, $pageId );

		$globalDb = $this->managementDatabaseFactory->getManagementConnection();
		$globalDb->startAtomic( __METHOD__ );

		$this->deletePageUsage( $pageId, $wikiId, $globalDb );
		if ( $images === [] ) {
			$globalDb->endAtomic( __METHOD__ );
			return;
		}

		$insertRows = [];
		$touched = $globalDb->timestamp();
		foreach ( array_keys( $images ) as $imageName ) {
			$insertRows[] = [
				'wfgiu_wiki_id' => $wikiId,
				'wfgiu_instance_path' => $instancePath,
				'wfgiu_page_id' => $pageId,
				'wfgiu_page_namespace' => $namespace,
				'wfgiu_page_title' => $title,
				'wfgiu_file_name' => $imageName,
				'wfgiu_touched' => $touched,
			];
		}

		try {
			$globalDb->newInsertQueryBuilder()
				->insert( self::TABLE )
				->rows( $insertRows )
				->caller( __METHOD__ )
				->execute();

		} catch ( Exception $e ) {
			$this->logger->error( 'Failed to insert global image usage for {image}: {e}', [
				'image' => $imageName,
				'e' => $e->getMessage(),
			] );
			throw $e;
		}

		$globalDb->endAtomic( __METHOD__ );
		$globalDb->close( __METHOD__ );
	}

	/**
	 * @param \Wikimedia\Rdbms\IDatabase $localDb
	 * @param int $pageId
	 * @return array<string,bool>
	 */
	private function getImageNamesForPage( $localDb, int $pageId ): array {
		if ( !$this->isSharingResources() ) {
			return [];
		}
		$images = [];
		$rows = $localDb->newSelectQueryBuilder()
			->from( 'imagelinks' )
			->join( 'linktarget', 'lt', [ 'lt.lt_id = il_target_id' ] )
			->select( [ 'lt.lt_title' ] )
			->where( [
				'il_from' => $pageId,
				'lt.lt_namespace' => NS_FILE,
			] )
			->caller( __METHOD__ )
			->fetchResultSet();
		foreach ( $rows as $row ) {
			$images[(string)$row->lt_title] = true;
		}
		return $images;
	}

	/**
	 * @param int $pageId
	 * @param string|null $wikiId
	 * @param mixed $globalDb
	 * @return void
	 * @throws Exception
	 */
	private function deletePageUsage( int $pageId, ?string $wikiId = null, $globalDb = null ): void {
		if ( !$this->isSharingResources() ) {
			return;
		}
		$wikiId ??= WikiMap::getCurrentWikiId();
		if ( !$wikiId ) {
			return;
		}
		$shouldClose = $globalDb === null;

		try {
			$db = $globalDb ?: $this->managementDatabaseFactory->getManagementConnection();
			$db->newDeleteQueryBuilder()
				->delete( self::TABLE )
				->where( [
					'wfgiu_wiki_id' => $wikiId,
					'wfgiu_page_id' => $pageId
				] )
				->caller( __METHOD__ )
				->execute();

			if ( $shouldClose ) {
				$db->close( __METHOD__ );
			}
		} catch ( Exception $e ) {
			$this->logger->error( 'Failed to delete global image usage for page {page}: {e}', [
				'page' => $pageId,
				'e' => $e->getMessage(),
			] );
			throw $e;
		}
	}

	/**
	 * @return bool
	 */
	private function isSharingResources(): bool {
		return $this->farmConfig->get( 'useSharedResources' );
	}
}
