<?php

namespace BlueSpice\WikiFarm\Tests;

use BlueSpice\WikiFarm\GlobalImageUsage;
use BlueSpice\WikiFarm\InstanceStore;
use BlueSpice\WikiFarm\ManagementDatabaseFactory;
use MediaWiki\Config\Config;
use MediaWiki\Title\TitleFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Wikimedia\Rdbms\FakeResultWrapper;
use Wikimedia\Rdbms\IDatabase;
use Wikimedia\Rdbms\ILoadBalancer;
use Wikimedia\Rdbms\SelectQueryBuilder;

if ( !defined( 'FARMER_CALLED_INSTANCE' ) ) {
	define( 'FARMER_CALLED_INSTANCE', 'w' );
}

/**
 * @covers \BlueSpice\WikiFarm\GlobalImageUsage
 */
class GlobalImageUsageTest extends TestCase {

	public function testOnImagePageAfterImageLinksReturnsWhenSharedResourcesDisabled(): void {
		$managementFactory = $this->createMock( ManagementDatabaseFactory::class );
		$managementFactory->expects( $this->never() )->method( 'getManagementConnection' );

		$usage = $this->newSubject( $managementFactory, $this->newConfigMock( [
			'useSharedResources' => false,
			'sharedResourcesWikiPath' => 'w',
		] ) );

		$html = 'base';
		$usage->onImagePageAfterImageLinks( $this->createImagePageMock( 'Example.png' ), $html );

		$this->assertSame( 'base', $html );
	}

	public function testOnImagePageAfterImageLinksReturnsWhenNotOnSharedWiki(): void {
		$managementFactory = $this->createMock( ManagementDatabaseFactory::class );
		$managementFactory->expects( $this->never() )->method( 'getManagementConnection' );

		$usage = $this->newSubject( $managementFactory, $this->newConfigMock( [
			'useSharedResources' => true,
			'sharedResourcesWikiPath' => '-shared',
		] ) );

		$html = 'base';
		$usage->onImagePageAfterImageLinks( $this->createImagePageMock( 'Example.png' ), $html );

		$this->assertSame( 'base', $html );
	}

	public function testOnImagePageAfterImageLinksKeepsHtmlWhenNoGlobalUsageRows(): void {
		$select = $this->getMockBuilder( SelectQueryBuilder::class )
			->disableOriginalConstructor()
			->getMock();
		$select->method( 'from' )->willReturnSelf();
		$select->method( 'select' )->willReturnSelf();
		$select->method( 'where' )->willReturnSelf();
		$select->method( 'caller' )->willReturnSelf();
		$select->method( 'orderBy' )->willReturnSelf();
		$select->method( 'fetchResultSet' )->willReturn( new FakeResultWrapper( [] ) );

		$db = $this->createMock( IDatabase::class );
		$db->expects( $this->once() )->method( 'newSelectQueryBuilder' )->willReturn( $select );
		$db->expects( $this->once() )->method( 'close' );

		$managementFactory = $this->createMock( ManagementDatabaseFactory::class );
		$managementFactory->expects( $this->once() )->method( 'getManagementConnection' )->willReturn( $db );

		$usage = $this->newSubject( $managementFactory, $this->newConfigMock( [
			'useSharedResources' => true,
			'sharedResourcesWikiPath' => FARMER_CALLED_INSTANCE,
		] ) );

		$html = 'base';
		$usage->onImagePageAfterImageLinks( $this->createImagePageMock( 'Example.png' ), $html );

		$this->assertSame( 'base', $html );
	}

	private function newSubject(
		ManagementDatabaseFactory $managementFactory,
		Config $farmConfig
	): GlobalImageUsage {
		return new GlobalImageUsage(
			$managementFactory,
			$this->createMock( ILoadBalancer::class ),
			$this->createMock( InstanceStore::class ),
			$farmConfig,
			$this->createMock( TitleFactory::class )
		);
	}

	private function newConfigMock( array $values ): Config {
		$config = $this->createMock( Config::class );
		$config->method( 'get' )->willReturnCallback( static function ( string $name ) use ( $values ) {
			return $values[$name] ?? null;
		} );
		return $config;
	}

	/**
	 * @param string $dbKey
	 * @return MockObject
	 */
	private function createImagePageMock( string $dbKey ): MockObject {
		$title = $this->getMockBuilder( \stdClass::class )
			->addMethods( [ 'getDBkey' ] )
			->getMock();
		$title->method( 'getDBkey' )->willReturn( $dbKey );

		$imagePage = $this->getMockBuilder( \stdClass::class )
			->addMethods( [ 'getTitle' ] )
			->getMock();
		$imagePage->method( 'getTitle' )->willReturn( $title );

		return $imagePage;
	}
}
