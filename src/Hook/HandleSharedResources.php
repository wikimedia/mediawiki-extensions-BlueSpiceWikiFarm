<?php

namespace BlueSpice\WikiFarm\Hook;

use BlueSpice\Discovery\Hook\BlueSpiceDiscoveryTemplateDataProviderAfterInit;
use BlueSpice\WikiFarm\AccessControl\IAccessStore;
use BlueSpice\WikiFarm\ForeignRequestExecution;
use BlueSpice\WikiFarm\GlobalDatabaseQueryExecution;
use BlueSpice\WikiFarm\InstanceEntity;
use BlueSpice\WikiFarm\InstanceStore;
use MediaWiki\Api\ApiQuery;
use MediaWiki\Api\Hook\APIAfterExecuteHook;
use MediaWiki\Api\Hook\ApiMakeParserOptionsHook;
use MediaWiki\Config\Config;
use MediaWiki\Content\ContentHandler;
use MediaWiki\Content\TextContent;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\TemplateData\Api\ApiTemplateData;
use MediaWiki\Extension\TemplateStyles\Hooks as TemplateStylesHooks;
use MediaWiki\Hook\BeforeParserFetchTemplateRevisionRecordHook;
use MediaWiki\Hook\EditFormPreloadTextHook;
use MediaWiki\Hook\GetLocalURLHook;
use MediaWiki\Hook\ParserBeforeInternalParseHook;
use MediaWiki\Hook\SkinTemplateNavigation__UniversalHook;
use MediaWiki\Linker\LinkTarget;
use MediaWiki\Output\Hook\BeforePageDisplayHook;
use MediaWiki\Page\Article;
use MediaWiki\Page\Hook\ArticleParserOptionsHook;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Registration\ExtensionRegistry;
use MediaWiki\Request\WebRequest;
use MediaWiki\Revision\MutableRevisionRecord;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\NamespaceInfo;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use MediaWiki\User\User;
use MediaWiki\User\UserIdentity;
use OOUI\HtmlSnippet;
use OOUI\MessageWidget;

class HandleSharedResources implements
	BeforeParserFetchTemplateRevisionRecordHook,
	ArticleParserOptionsHook,
	ApiMakeParserOptionsHook,
	ParserBeforeInternalParseHook,
	SkinTemplateNavigation__UniversalHook,
	BlueSpiceDiscoveryTemplateDataProviderAfterInit,
	BeforePageDisplayHook,
	APIAfterExecuteHook,
	EditFormPreloadTextHook,
	GetLocalURLHook
{

	/** @var array */
	private array $sharedRevisions = [];
	/** @var InstanceEntity|null */
	protected ?InstanceEntity $sharedInstance = null;
	/** @var array<int,bool> */
	private array $registeredRevisionCallbacks = [];

	/**
	 * @param Config $farmConfig
	 * @param Config $mainConfig
	 * @param TitleFactory $titleFactory
	 * @param GlobalDatabaseQueryExecution $globalDatabaseQueryExecution
	 * @param InstanceStore $instanceStore
	 * @param IAccessStore $accessStore
	 * @param ForeignRequestExecution $foreignRequestExecution
	 * @param NamespaceInfo $namespaceInfo
	 */
	public function __construct(
		protected readonly Config $farmConfig,
		private readonly Config $mainConfig,
		protected readonly TitleFactory $titleFactory,
		protected readonly GlobalDatabaseQueryExecution $globalDatabaseQueryExecution,
		private readonly InstanceStore $instanceStore,
		private readonly IAccessStore $accessStore,
		private readonly ForeignRequestExecution $foreignRequestExecution,
		protected readonly NamespaceInfo $namespaceInfo
	) {
		$this->sharedInstance = $this->getSharedInstance();
	}

	/**
	 * If template doesn't exist locally, try to get it from a shared resources wiki.
	 *
	 * @inheritDoc
	 */
	public function onBeforeParserFetchTemplateRevisionRecord(
		?LinkTarget $contextTitle, LinkTarget $title, bool &$skip, ?RevisionRecord &$revRecord
	) {
		if ( !$this->sharedInstance ) {
			// No shared instance configured, bail out
			return;
		}
		if ( $this->sharedInstance->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		if ( $title->getNamespace() !== NS_TEMPLATE ) {
			return;
		}
		$targetTitle = $this->titleFactory->castFromLinkTarget( $title );
		if ( $targetTitle->exists() ) {
			// Template exists locally, bail out
			return;
		}
		if ( !$this->accessStore->userHasRoleOnInstance(
			RequestContext::getMain()->getUser(), IAccessStore::ROLE_READER, $this->sharedInstance
		) ) {
			// User doesn't have access to shared resources wiki, bail out
			return;
		}
		// Try to get a template revision from a shared resources wiki
		$sharedRevision = $this->getSharedRevision( $targetTitle, $this->sharedInstance );
		if ( $sharedRevision ) {
			$revRecord = $sharedRevision;
		}
	}

	/**
	 * @inheritDoc
	 */
	public function onArticleParserOptions( Article $article, ParserOptions $popts ) {
		$this->registerSharedTemplateStylesRevisionCallback( $popts );
	}

	/**
	 * @inheritDoc
	 */
	public function onApiMakeParserOptions(
		$options, $title, $params, $module, &$reset, &$suppressCache
	) {
		$this->registerSharedTemplateStylesRevisionCallback( $options );
	}

	/**
	 * @inheritDoc
	 */
	public function onParserBeforeInternalParse( $parser, &$text, $stripState ) {
		$options = $parser->getOptions();
		if ( $options ) {
			$this->registerSharedTemplateStylesRevisionCallback( $options );
		}
	}

	/**
	 * Load template styles from shared resources wiki
	 *
	 * @param ParserOptions $options
	 * @return void
	 */
	private function registerSharedTemplateStylesRevisionCallback( ParserOptions $options ): void {
		if ( !$this->sharedInstance ) {
			return;
		}
		if ( $this->sharedInstance->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}

		$config = TemplateStylesHooks::getConfig();
		if ( $config->get( 'TemplateStylesDisable' ) ) {
			return;
		}
		$optionsId = spl_object_id( $options );
		if ( isset( $this->registeredRevisionCallbacks[$optionsId] ) ) {
			return;
		}
		$oldCurrentRevisionRecordCallback = $options->setCurrentRevisionRecordCallback(
			function ( LinkTarget $link, $callbackParser = null ) use ( &$oldCurrentRevisionRecordCallback ) {
				$linkTitle = $this->titleFactory->castFromLinkTarget( $link );
				if (
					!str_ends_with( strtolower( $linkTitle->getDBkey() ), '.css' ) ||
					$linkTitle->exists()
				) {
					return $oldCurrentRevisionRecordCallback( $link, $callbackParser );
				}
				$sharedRevision = $this->getSharedRevision( $linkTitle, $this->sharedInstance );
				if ( $sharedRevision ) {
					return $sharedRevision;
				}
				return $oldCurrentRevisionRecordCallback( $link, $callbackParser );
			}
		);
		$this->registeredRevisionCallbacks[$optionsId] = true;
	}

	/**
	 * @inheritDoc
	 */
	public function onBlueSpiceDiscoveryTemplateDataProviderAfterInit( $registry ): void {
		$registry->register( 'actions_secondary', 'ca-shared-promote' );
	}

	/**
	 * @inheritDoc
	 */
	public function onSkinTemplateNavigation__Universal( $sktemplate, &$links ): void {
		if ( !$this->isPromotable( $sktemplate->getTitle(), true ) ) {
			return;
		}
		if ( !$this->sharedInstance ) {
			// No shared instance configured, bail out
			return;
		}
		if ( $this->sharedInstance->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		if ( $this->existsOnShared( $sktemplate->getTitle(), $this->sharedInstance ) ) {
			return;
		}

		if ( !$this->isEligibleForPromotion( $sktemplate->getUser(), $this->sharedInstance ) ) {
			return;
		}
		$links['actions']['promote-shared'] = [
			'text' => $sktemplate->getContext()->msg( 'wikifarm-promote-to-shared-ca' )->text(),
			'href' => '#',
			'class' => false,
			'id' => 'ca-shared-promote',
			'position' => 12,
		];
	}

	/**
	 * @inheritDoc
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		$shared = $this->getSharedInstance();
		if ( !$shared ) {
			return;
		}
		if ( $shared->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		if ( $this->isSharedResource( $out->getTitle(), $skin->getUser() ) ) {
			// Add notice that this page exists on shared resources wiki
			$out->enableOOUI();
			$out->prependHTML( ( new MessageWidget( [
				'label' => $out->msg( 'wikifarm-shared-resources-exists-on-shared' ),
			] ) )->toString() );
		}

		if ( $out->getTitle() && $out->getTitle()->isSpecial( 'EnhancedFilelist' ) ) {
			// Add link to shared FileList when visiting local FileList
			$instance = FARMER_CALLED_INSTANCE_OBJECT;
			$backTo =
				$instance->getInterwiki() . ':' .
				$this->namespaceInfo->getCanonicalName( NS_SPECIAL ) . ':' .
				$out->getTitle()->getDBkey();
			$targetTitle = $this->titleFactory->newFromText(
				$shared->getInterwiki() . ':' .
				$this->namespaceInfo->getCanonicalName( NS_SPECIAL ) . ':' .
				$out->getTitle()->getDBkey()
			);

			$banner = new MessageWidget( [
				'label' => new HtmlSnippet( $out->msg( 'wikifarm-shared-resources-filelist-banner' )->params(
					$targetTitle->getFullURL( [ 'backTo' => $backTo ] )
				)->parse() ),
			] );
			$banner->setAttributes( [ 'style' => 'margin-bottom: 1em;' ] );
			$out->prependHTML( $banner->toString() );
		}
	}

	/**
	 * If ContextMenu is being opened of a shared resource, replace the title, so it links correctly
	 *
	 * @param Title|null &$title
	 */
	public function onBsContextMenuGetTitle( ?Title &$title ): void {
		$shared = $this->getSharedInstance();
		if ( !$shared ) {
			return;
		}
		if ( $shared->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		if ( $this->isSharedResource( $title, RequestContext::getMain()->getUser(), preferLocal: true ) ) {
			// If this is a shared resource, replace the title
			$title = $this->titleFactory->newFromText( $shared->getInterwiki() . ':' . $title->getPrefixedDBkey() );
		}
	}

	/**
	 * Append backTo link to each link to the shared resources wiki
	 * @param array &$items
	 * @param Title $title
	 * @param Title|null $contextTitle
	 * @return void
	 */
	public function onBsContextMenuGetItems( array &$items, Title $title, ?Title $contextTitle ): void {
		if ( !$contextTitle || !$title->getInterwiki() ) {
			return;
		}
		$shared = $this->getSharedInstance();
		if ( !$shared ) {
			return;
		}
		if ( $shared->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		foreach ( $items as &$item ) {
			if ( !isset( $item['href'] ) ) {
				continue;
			}
			if ( $title->getInterwiki() !== $shared->getInterwiki() ) {
				return;
			}
			$currentInstance = FARMER_CALLED_INSTANCE_OBJECT;
			// This is a link to `-shared`
			if ( $contextTitle && !$contextTitle->getInterwiki() ) {
				$item['href'] = wfAppendQuery(
					$item['href'],
					[ 'backTo' => $currentInstance->getInterwiki() . ':' . $contextTitle->getPrefixedDBkey() ]
				);
			}
		}
	}

	/**
	 * @inheritDoc
	 */
	public function onAPIAfterExecute( $module ) {
		if ( $module instanceof ApiTemplateData ) {
			$this->handleTemplateData( $module );
		}
		if ( $module instanceof ApiQuery ) {
			$this->handleImageInfo( $module );
		}
	}

	/**
	 * @inheritDoc
	 */
	public function onEditFormPreloadText( &$text, $title ) {
		if ( !$this->sharedInstance ) {
			// No shared instance configured, bail out
			return;
		}
		if (
			!$this->farmConfig->get( 'useSharedResources' ) ||
			FARMER_CALLED_INSTANCE === $this->farmConfig->get( 'sharedResourcesWikiPath' )
		) {
			return;
		}

		$preload = RequestContext::getMain()->getRequest()->getVal( 'preload', '' );
		if ( $preload === '' ) {
			return;
		}

		$preloadTitle = $this->titleFactory->newFromText( $preload );
		if ( !$preloadTitle || $preloadTitle->getNamespace() !== NS_TEMPLATE || $preloadTitle->exists() ) {
			return;
		}

		$sharedRevision = $this->getSharedRevision( $preloadTitle, $this->sharedInstance );
		if ( !$sharedRevision ) {
			return;
		}
		$content = $sharedRevision->getContent( SlotRecord::MAIN );
		if ( !( $content instanceof TextContent ) ) {
			return;
		}
		$text = $content->getText();
	}

	/**
	 * @inheritDoc
	 */
	public function onGetLocalURL( $title, &$url, $query ) {
		$shared = $this->getSharedInstance();
		if ( !$shared ) {
			return;
		}
		if ( $shared->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		if ( is_array( $query ) && isset( $query['backTo'] ) ) {
			return;
		}

		if ( MW_ENTRY_POINT !== 'index' ) {
			// Context title is likely not correct anyways
			return;
		}
		// If a local file title resolves from shared resources, rewrite URL to shared wiki.
		if (
			$title->getNamespace() === NS_FILE &&
			$title->getInterwiki() === '' &&
			$this->isSharedResource( $title, RequestContext::getMain()->getUser(), preferLocal: true )
		) {
			// Convert local resource links to shared, if target is appropriate
			$sharedTitle = $this->titleFactory->newFromText(
				$shared->getInterwiki() . ':' . $title->getPrefixedDBkey()
			);
			if ( $sharedTitle ) {
				$url = $sharedTitle->getLocalURL( $query );
			}
		}

		$contextTitle = RequestContext::getMain()->getTitle();
		$currentInstance = FARMER_CALLED_INSTANCE_OBJECT;

		if ( $title->getInterwiki() !== $shared->getInterwiki() ) {
			return;
		}
		// This is a link to `-shared`
		if ( $contextTitle && !$contextTitle->getInterwiki() ) {
			// Append backTo link to URL to shared resources wiki
			$url = wfAppendQuery(
				$url,
				[ 'backTo' => $currentInstance->getInterwiki() . ':' . $contextTitle->getPrefixedDBkey() ]
			);
		}
	}

	/**
	 * Get template data for a template that exists on shared resources wiki
	 * and inject it as if template existed locally
	 * @param ApiTemplateData $module
	 * @return void
	 */
	private function handleTemplateData( ApiTemplateData $module ) {
		if ( !$this->sharedInstance ) {
			// No shared instance configured, bail out
			return;
		}
		$foreignPages = $this->getForeignTemplateData( $module->getRequest(), $this->sharedInstance );

		$pages = $module->getResult()->getResultData( 'pages' );
		foreach ( $pages as $id => $page ) {
			if ( isset( $page['missing' ] ) ) {
				// Page doesn't exist locally
				if ( isset( $foreignPages[$page['title'] ] ) ) {
					$module->getResult()->removeValue( 'pages', $id );
					// Exists on shared
					$module->getResult()->addValue( 'pages', $id, $foreignPages[$page['title']] );
				}
			}
		}
	}

	/**
	 * Make sure page titles in response are prefixed with canonical NS prefix, to avoid
	 * issues if shared resources wiki is in a different language.
	 * @param ApiQuery $module
	 * @return void
	 */
	private function handleImageInfo( ApiQuery $module ) {
		if ( !$this->sharedInstance ) {
			return;
		}
		if ( $this->sharedInstance->getPath() === FARMER_CALLED_INSTANCE ) {
			return;
		}
		$fileCanonical = $this->namespaceInfo->getCanonicalName( NS_FILE );
		$result = $module->getResult();
		$pages = $result->getResultData( [ 'query', 'pages' ] ) ?? [];
		foreach ( $pages as $index => $page ) {
			if ( !isset( $page['imagerepository' ] ) || $page['ns'] !== NS_FILE ) {
				// Not image info response
				continue;
			}
			if ( str_starts_with( $page['title'], $fileCanonical . ':' ) ) {
				// Already in canonical namespace
				continue;
			}
			// Convert title to canonical namespace
			$title = $this->titleFactory->newFromText( $page['title'], NS_FILE );
			$result->removeValue( [ 'query', 'pages', $index ], 'title' );
			$result->addValue( [ 'query', 'pages', $index ], 'title', $fileCanonical . ':' . $title->getDBkey() );
		}
	}

	/**
	 * Check if this title can be used from a shared resources wiki.
	 *
	 * @param Title|null $title
	 * @param UserIdentity $user
	 * @param bool $preferLocal
	 * @return bool
	 */
	private function isSharedResource( ?Title $title, UserIdentity $user, bool $preferLocal = false ): bool {
		if ( !$title ) {
			return false;
		}
		if ( $title->getNamespace() !== NS_TEMPLATE && $title->getNamespace() !== NS_FILE ) {
			return false;
		}
		if ( $title->getInterwiki() ) {
			return false;
		}
		if ( $preferLocal && $title->exists() ) {
			return false;
		}
		return $this->accessStore->userHasRoleOnInstance( $user, IAccessStore::ROLE_READER, $this->sharedInstance ) &&
			$this->existsOnShared( $title, $this->sharedInstance );
	}

	/**
	 * Check if page can be moved to the shared resources wiki.
	 *
	 * @param Title|null $title
	 * @param bool $mustExist
	 * @return bool
	 */
	private function isPromotable( ?Title $title, bool $mustExist = false ): bool {
		if ( !$this->farmConfig->get( 'useSharedResources' ) || !$this->farmConfig->get( 'useGlobalAccessControl' ) ) {
			return false;
		}

		if ( !$title || ( $mustExist && !$title->exists() ) ) {
			return false;
		}

		$ns = $title->getNamespace();
		if ( $ns !== NS_TEMPLATE ) {
			return false;
		}

		return true;
	}

	/**
	 * @return InstanceEntity|null
	 */
	private function getSharedInstance(): ?InstanceEntity {
		if ( FARMER_CALLED_INSTANCE === $this->farmConfig->get( 'sharedResourcesWikiPath' ) ) {
			return null;
		}
		if ( $this->farmConfig->get( 'useSharedResources' ) === false ) {
			return null;
		}

		return $this->instanceStore->getInstanceByPath(
			$this->farmConfig->get( 'sharedResourcesWikiPath' )
		);
	}

	/**
	 * @param Title|null $title
	 * @param InstanceEntity $sharedInstance
	 * @return bool
	 */
	private function existsOnShared( ?Title $title, InstanceEntity $sharedInstance ): bool {
		if ( !$title ) {
			return false;
		}
		$pageInfo = $this->globalDatabaseQueryExecution->getForeignPage( $sharedInstance, $title );
		return (bool)$pageInfo;
	}

	/**
	 * @param User $user
	 * @param InstanceEntity $sharedInstance
	 * @return bool
	 */
	private function isEligibleForPromotion( User $user, InstanceEntity $sharedInstance ): bool {
		// ERM51860 - ContentTransfer is not supposed to be loaded/available in
		// BlueSpice Galaxy sky edition. So if the extension is not loaded, don't
		// bother doing a config lookup.
		if ( !ExtensionRegistry::getInstance()->isLoaded( 'ContentTransfer' ) ) {
			return false;
		}

		$targets = $this->mainConfig->get( 'ContentTransferTargets' ) ?? [];
		if ( !isset( $targets[$this->farmConfig->get( 'sharedResourcesWikiPath' )] ) ) {
			// No CT target configured
			return false;
		}

		return $this->accessStore->userHasRoleOnInstance( $user, 'editor', $sharedInstance );
	}

	/**
	 * Get a revision object containing content from the shared resources wiki.
	 *
	 * @param Title $title
	 * @param InstanceEntity $sharedInstance
	 * @param int|null $revisionId
	 * @return MutableRevisionRecord|null
	 */
	protected function getSharedRevision(
		Title $title, InstanceEntity $sharedInstance, ?int $revisionId = null
	): ?MutableRevisionRecord {
		if ( isset( $this->sharedRevisions[$title->getPrefixedDBkey()] ) ) {
			return $this->sharedRevisions[$title->getPrefixedDBkey()];
		}
		$foreign = $this->globalDatabaseQueryExecution->getForeignPage( $sharedInstance, $title, $revisionId );
		if ( $foreign === null ) {
			$this->sharedRevisions[$title->getPrefixedDBkey()] = null;
			return null;
		}
		$rev = new MutableRevisionRecord( $title );
		$rev->setId( $foreign['revision'] );
		$model = $foreign['model'] ?? CONTENT_MODEL_WIKITEXT;
		$content = ContentHandler::makeContent( $foreign['content'], $title, $model );
		$rev->setContent( SlotRecord::MAIN, $content );

		$this->sharedRevisions[$title->getPrefixedDBkey()] = $rev;
		return $rev;
	}

	/**
	 * @param WebRequest $request
	 * @param InstanceEntity $sharedInstance
	 * @return array
	 */
	private function getForeignTemplateData( WebRequest $request, InstanceEntity $sharedInstance ): array {
		$params = $request->getQueryValues();
		unset( $params['sfr'] );
		$foreign = $this->foreignRequestExecution->request(
			$sharedInstance,
			'GET',
			$params
		);
		if ( !$foreign->isOK() ) {
			return [];
		}
		$decoded = json_decode( $foreign->getValue(), true );
		$pages = $decoded['pages'] ?? [];
		$formatted = [];

		foreach ( $pages as $id => $page ) {
			$formatted[$page['title']] = $page + [
				'id' => $id,
				'_is_foreign' => true,
				'_instance' => $sharedInstance->getPath(),
			];
		}

		return $formatted;
	}
}
