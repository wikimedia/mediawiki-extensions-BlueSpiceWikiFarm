<?php

namespace BlueSpice\WikiFarm\ConfigDefinition;

use MediaWiki\Html\Html;
use MediaWiki\HTMLForm\Field\HTMLSelectField;
use OOUI\HtmlSnippet;

class InstanceColorField extends HTMLSelectField {

	/** @inheritDoc */
	public function getOptionsOOUI() {
		$options = parent::getOptionsOOUI();
		foreach ( $options as &$option ) {
			$color = $option['data'] ?? '';
			if ( !is_string( $color ) || !preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
				continue;
			}
			$swatch = Html::element( 'span', [
				'aria-hidden' => 'true',
				'style' => "display:inline-block;width:1em;height:1em;margin-inline-end:0.5em;" .
					"vertical-align:middle;border:1px solid #72777d;border-radius:2px;background-color:$color;"
			] );
			$option['label'] = new HtmlSnippet(
				$swatch . Html::element( 'span', [], $option['label'] )
			);
		}
		return $options;
	}
}
