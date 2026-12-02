<?php

namespace BlueSpice\WikiFarm;

use DateTime;
use Throwable;

class RootInstanceEntity extends InstanceEntity {

	public const MAIN_INSTANCE_COLOR = [
		'background' => '#3e5389',
		'lightText' => true
	];

	/**
	 * @param string $dbName
	 * @param string $dbPrefix
	 * @param string $wikiId
	 * @param string|null $dbSchemaName
	 * @param RootInstanceColorLookup|null $colorLookup
	 */
	public function __construct(
		string $dbName = '<root>', string $dbPrefix = '', string $wikiId = '', ?string $dbSchemaName = null,
		private readonly ?RootInstanceColorLookup $colorLookup = null
	) {
		parent::__construct(
			'w', 'w', 'w',
			new DateTime(), new DateTime(), static::STATUS_READY, $dbName, $dbPrefix, $dbSchemaName,
			[ 'instanceColor' => self::MAIN_INSTANCE_COLOR ], [], $wikiId
		);
	}

	/**
	 * @inheritDoc
	 */
	public function getMetadata(): array {
		$metadata = parent::getMetadata();
		if ( $this->colorLookup ) {
			try {
				$metadata['instanceColor'] = $this->colorLookup->getColor();
			} catch ( Throwable ) {
				$metadata['instanceColor'] = self::MAIN_INSTANCE_COLOR;
			}
		}
		return $metadata;
	}

	/**
	 * @return string
	 */
	public function getDisplayName(): string {
		return $GLOBALS['wgWikiFarmConfigInternal']->get( 'rootInstanceName' );
	}
}
