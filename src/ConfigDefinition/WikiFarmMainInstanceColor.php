<?php

namespace BlueSpice\WikiFarm\ConfigDefinition;

use BlueSpice\ConfigDefinition\StringSetting;
use BlueSpice\WikiFarm\Setup;

class WikiFarmMainInstanceColor extends StringSetting {

	private const COLOR_NAMES = [
		'#3e5389' => 'default',
		'#3C72A0' => 'steel-blue',
		'#3364AD' => 'royal-blue',
		'#4963B0' => 'indigo',
		'#7E53A0' => 'purple',
		'#AD3B67' => 'raspberry',
		'#B82F63' => 'pink',
		'#B7373F' => 'red',
		'#D96B1F' => 'orange',
		'#E59A2F' => 'amber',
		'#D6BD1A' => 'yellow',
		'#366F3C' => 'forest-green',
		'#1F705A' => 'emerald',
		'#266D6A' => 'teal',
		'#246B82' => 'petrol',
		'#5D666E' => 'slate-gray',
	];

	/** @inheritDoc */
	public function getLabelMessageKey() {
		return 'wikifarm-config-main-instance-color';
	}

	/** @inheritDoc */
	public function getHelpMessageKey() {
		return 'wikifarm-config-main-instance-color-help';
	}

	/** @inheritDoc */
	public function getPaths() {
		return [
			static::MAIN_PATH_FEATURE . '/' . static::FEATURE_SKINNING . '/BlueSpiceWikiFarm',
			static::MAIN_PATH_EXTENSION . '/BlueSpiceWikiFarm/' . static::FEATURE_SKINNING,
			static::MAIN_PATH_PACKAGE . '/' . static::PACKAGE_PRO . '/BlueSpiceWikiFarm',
		];
	}

	/** @inheritDoc */
	public function isHidden() {
		return !defined( 'FARMER_IS_ROOT_WIKI_CALL' ) || !FARMER_IS_ROOT_WIKI_CALL;
	}

	/** @inheritDoc */
	public function getHtmlFormField() {
		return new InstanceColorField( $this->makeFormFieldParams() );
	}

	/** @inheritDoc */
	protected function makeFormFieldParams() {
		$options = [];
		foreach ( Setup::getMainInstanceColors() as $color ) {
			$hex = $color['background'];
			$name = self::COLOR_NAMES[$hex];
			$label = $this->msg( 'wikifarm-config-main-instance-color-' . $name )->text() . " ($hex)";
			$options[$label] = $hex;
		}
		return array_merge( parent::makeFormFieldParams(), [
			'options' => $options,
			'validation-callback' => function ( $value ) {
				if ( $this->isHidden() ) {
					return $this->msg( 'wikifarm-config-main-instance-color-root-only' );
				}
				foreach ( Setup::getMainInstanceColors() as $color ) {
					if ( $value === $color['background'] ) {
						return true;
					}
				}
				return $this->msg( 'wikifarm-config-main-instance-color-invalid' );
			}
		] );
	}
}
