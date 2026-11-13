<?php

namespace BlueSpice\WikiFarm;

use MediaWiki\Config\Config;

class FarmWikiMap {

	/** @var array|null */
	private ?array $map = null;

	/** @var array */
	private array $wikiInfo = [];

	/**
	 * @param InstanceStore $instanceStore
	 * @param Config $config
	 */
	public function __construct(
		private readonly InstanceStore $instanceStore,
		private readonly Config $config
	) {
	}

	/**
	 * @param string $wikiId
	 * @return InstanceEntity|null
	 */
	public function getInstanceByWikiId( string $wikiId ): ?InstanceEntity {
		$this->assertLoaded();
		return $this->map[$wikiId] ?? null;
	}

	/**
	 * @param string $path
	 * @return string|null
	 */
	public function getWikiIdByPath( string $path ): ?string {
		$this->assertLoaded();
		foreach ( $this->map as $wikiId => $instance ) {
			if ( $instance->getPath() === $path ) {
				return $wikiId;
			}
		}
		return null;
	}

	/**
	 * @return array
	 */
	public function getMap(): array {
		$this->assertLoaded();
		return $this->map;
	}

	/**
	 * @param string $wikiId
	 * @param array &$data
	 * @return void
	 */
	public function onGetWikiInfoFromWikiId( string $wikiId, array &$data ) {
		$instance = $this->getInstanceByWikiId( $wikiId );
		if ( !$instance ) {
			return;
		}
		$data = array_merge( $data, $this->getWikiInfoFromInstance( $instance ) );
	}

	/**
	 * @return array
	 */
	public function getAllWikiIds(): array {
		$wikiIds = $this->instanceStore->getAvailableWikiIds();
		$wikiIds[] = $this->config->get( 'rootInstanceWikiId' );
		return $wikiIds;
	}

	/**
	 * @param InstanceEntity $instanceEntity
	 * @return array
	 */
	public function getWikiInfoFromInstance( InstanceEntity $instanceEntity ): array {
		if ( isset( $this->wikiInfo[$instanceEntity->getId()] ) ) {
			return $this->wikiInfo[$instanceEntity->getId()];
		}
		$this->wikiInfo[$instanceEntity->getId()] = [
			'wiki_id' => $instanceEntity instanceof RootInstanceEntity ?
				$this->config->get( 'rootInstanceWikiId' ) :
				$instanceEntity->getWikiId(),
			'path' => $instanceEntity->getPath(),
			'interwiki' => $instanceEntity->getInterwiki(),
			'is_root' => $instanceEntity instanceof RootInstanceEntity,
			'display_text' => $instanceEntity->getDisplayName(),
			'url' => $instanceEntity->getUrl( $this->config ),
			'color' => $instanceEntity->getMetadata()['instanceColor'] ?? null
		];
		return $this->wikiInfo[$instanceEntity->getId()];
	}

	/**
	 * @return void
	 */
	private function load() {
		$this->map = $this->instanceStore->getWikiMap();
		$this->map[$this->config->get( 'rootInstanceWikiId' )] = $this->instanceStore->getInstanceByPath( 'w' );
	}

	/**
	 * @return void
	 */
	private function assertLoaded(): void {
		if ( $this->map === null ) {
			$this->load();
		}
	}
}
