<?php

namespace BlueSpice\WikiFarm\Hook;

use BlueSpice\WikiFarm\ColorUtils;
use BlueSpice\WikiFarm\InstanceStore;
use BlueSpice\WikiFarm\RootInstanceEntity;
use MediaWiki\Config\Config;
use MediaWiki\Output\Hook\BeforePageDisplayHook;

class AddBootstrap implements BeforePageDisplayHook {

	/**
	 * @param InstanceStore $instanceStore
	 * @param Config $farmConfig
	 */
	public function __construct(
		private readonly InstanceStore $instanceStore,
		private readonly Config $farmConfig
	) {
	}

	/**
	 * @inheritDoc
	 */
	public function onBeforePageDisplay( $out, $skin ): void {
		$out->addModules( [ 'ext.bluespice.wikiFarm.bootstrap' ] );
		$out->addModuleStyles( [ 'ext.bluespice.wikiFarm.instanceColors' ] );
		$instance = $this->instanceStore->getCurrentInstance();
		$instanceColor = $instance ? ( $instance->getMetadata()['instanceColor'] ?? null ) : null;
		if ( $instanceColor ) {
			$out->addJsConfigVars( 'bsWikiFarmInstanceColor', $instanceColor );
			$color = $instanceColor['background'] ?? null;
			if ( $color !== null ) {
				$out->addInlineStyle( ":root { --bs-wiki-color: $color; }" );
			}
		}
		if ( $instance ) {
			$root = $this->instanceStore->getInstanceByPath( 'w' );
			$rootColor = $root->getMetadata()['instanceColor'];
			$colorUtils = new ColorUtils();
			$background = $rootColor === RootInstanceEntity::MAIN_INSTANCE_COLOR ?
				'#f1f3f9' : $colorUtils->getLightBackground( $rootColor['background'], $rootColor['lightText'] );
			$foreground = $colorUtils->getInstanceForeground( $root );
			$textColor = $rootColor['lightText'] ? '#fff' : '#000';
			$out->addInlineStyle(
				":root { --bs-main-wiki-color: {$rootColor['background']}; " .
				"--bs-main-wiki-text-color: $textColor; " .
				"--bs-main-wiki-background: $background; --bs-main-wiki-foreground: $foreground; }"
			);
		}
		if ( $this->farmConfig->get( 'useGlobalAccessControl' ) ) {
			$out->addModuleStyles( [ 'ext.bluespice.wikiFarm.breadcrumbs' ] );
		}
	}
}
