<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\Config;
use BlueSpice\WikiFarm\ConfigDefinition\WikiFarmMainInstanceColor;
use BlueSpice\WikiFarm\RootInstanceColorLookup;
use MediaWiki\Config\HashConfig;
use MediaWiki\Context\IContextSource;
use MediaWiki\Message\Message;
use OOUI\HtmlSnippet;
use PHPUnit\Framework\TestCase;

/**
 * @covers \BlueSpice\WikiFarm\ConfigDefinition\WikiFarmMainInstanceColor
 */
class WikiFarmMainInstanceColorTest extends TestCase {

	/**
	 * @dataProvider provideValidation
	 */
	public function testValidation( bool $hidden, $value, ?string $error ) {
		$config = $this->createMock( Config::class );
		$config->method( 'get' )->willReturn( '#3e5389' );
		$config->method( 'getOverrides' )->willReturn( new HashConfig( [] ) );
		$context = $this->createMock( IContextSource::class );
		$context->method( 'msg' )->willReturnCallback( function ( $key ) {
			$message = $this->createMock( Message::class );
			$message->method( 'text' )->willReturn( $key );
			$message->method( 'getKey' )->willReturn( $key );
			return $message;
		} );

		$definition = $this->getMockBuilder( WikiFarmMainInstanceColor::class )
			->setConstructorArgs( [ $context, $config, RootInstanceColorLookup::SETTING_NAME ] )
			->onlyMethods( [ 'isHidden', 'getLabelMessageKey' ] )->getMock();
		$definition->method( 'isHidden' )->willReturn( $hidden );
		$definition->method( 'getLabelMessageKey' )->willReturn( null );
		$field = $definition->getHtmlFormField();
		$options = $field->getOptionsOOUI();
		$this->assertCount( 16, $options );
		foreach ( $options as $option ) {
			$this->assertInstanceOf( HtmlSnippet::class, $option['label'] );
			$this->assertStringContainsString(
				'wikifarm-config-main-instance-color-', (string)$option['label']
			);
			$this->assertStringContainsString( '(' . $option['data'] . ')', (string)$option['label'] );
		}
		$result = $field->validate( $value, [] );
		if ( $error === null ) {
			$this->assertTrue( $result );
		} else {
			$this->assertInstanceOf( Message::class, $result );
			$this->assertSame( $error, $result->getKey() );
		}
	}

	public static function provideValidation(): array {
		return [
			'main-default' => [ false, '#3e5389', null ],
			'main-dark' => [ false, '#366F3C', null ],
			'main-light' => [ false, '#D6BD1A', null ],
			'child-api-save' => [ true, '#366F3C', 'wikifarm-config-main-instance-color-root-only' ],
			'unknown-color' => [ false, '#123456', 'wikifarm-config-main-instance-color-invalid' ],
			'injection' => [ false, 'red; display:none', 'wikifarm-config-main-instance-color-invalid' ],
			'wrong-type' => [ false, [], 'wikifarm-config-main-instance-color-invalid' ],
			'empty' => [ false, '', 'wikifarm-config-main-instance-color-invalid' ],
		];
	}

	public function testHiddenWithoutFarmDispatcher() {
		$definition = new WikiFarmMainInstanceColor( null, null, RootInstanceColorLookup::SETTING_NAME );
		$this->assertSame(
			!defined( 'FARMER_IS_ROOT_WIKI_CALL' ) || !FARMER_IS_ROOT_WIKI_CALL,
			$definition->isHidden()
		);
	}
}
