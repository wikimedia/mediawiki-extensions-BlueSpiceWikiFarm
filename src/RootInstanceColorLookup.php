<?php

namespace BlueSpice\WikiFarm;

use UnexpectedValueException;

class RootInstanceColorLookup {

	public const SETTING_NAME = 'WikiFarmMainInstanceColor';

	private ?array $color = null;

	public function __construct( private readonly ManagementDatabaseFactory $databaseFactory ) {
	}

	public function getColor(): array {
		if ( $this->color !== null ) {
			return $this->color;
		}

		$db = $this->databaseFactory->getManagementConnection();
		// During installation, the settings table may not have been created yet. Runs on every
		// page view, so only check in CLI, see `Setup::isCliRequest()`
		if ( $this->isCli() && !$db->tableExists( 'bs_settings3', __METHOD__ ) ) {
			return RootInstanceEntity::MAIN_INSTANCE_COLOR;
		}
		$value = $db->newSelectQueryBuilder()
			->select( 's_value' )
			->from( 'bs_settings3' )
			->where( [ 's_name' => self::SETTING_NAME ] )
			->caller( __METHOD__ )
			->fetchField();
		if ( $value === false ) {
			$this->color = RootInstanceEntity::MAIN_INSTANCE_COLOR;
			return $this->color;
		}

		$background = json_decode( $value, true, 512, JSON_THROW_ON_ERROR );
		foreach ( Setup::getMainInstanceColors() as $color ) {
			if ( $color['background'] === $background ) {
				$this->color = $color;
				return $this->color;
			}
		}
		throw new UnexpectedValueException( 'Invalid main wiki instance color in bs_settings3' );
	}

	/**
	 * @return bool
	 */
	protected function isCli(): bool {
		return Setup::isCliRequest();
	}
}
