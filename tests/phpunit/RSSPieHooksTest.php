<?php

namespace RSSPie\Tests;

use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use RSSPieFeed;
use Wikimedia\ObjectCache\HashBagOStuff;
use Wikimedia\ObjectCache\WANObjectCache;

/**
 * @group Database
 * @covers \RSSPieHooks
 */
class RSSPieHooksTest extends MediaWikiIntegrationTestCase {

	private const URL = 'https://example.com/feed.xml';

	private function parse(): ParserOutput {
		return $this->getServiceContainer()->getParserFactory()->create()->parse(
			'<rss>' . self::URL . '</rss>',
			Title::makeTitle( NS_MAIN, 'News' ),
			ParserOptions::newFromAnon()
		);
	}

	public function testPlaceholderIsCachedOnlyBriefly(): void {
		$this->overrideConfigValue( 'RSSPieCacheTime', 3600 );
		$cache = new WANObjectCache( [ 'cache' => new HashBagOStuff() ] );
		$this->setService( 'WANObjectCache', $cache );
		$this->editPage( 'MediaWiki:Rss_Whitelist', 'https://example.com/*' );

		$output = $this->parse();
		$this->assertStringContainsString( 'data-rsspie-url="' . self::URL, $output->getContentHolderText() );
		$this->assertSame( [ 'ext.rsspie' ], $output->getModules() );
		$this->assertSame( 300, $output->getCacheExpiry() );

		$cache->set( RSSPieFeed::getCacheKey( [
			'url' => self::URL,
			'max' => 5,
			'descriptionlength' => 200,
			'filterin' => null,
			'filterout' => null,
			'sort' => 'newest',
		] ), [ [ 'title' => 'Hello', 'description' => '', 'author' => '', 'link' => '', 'ts' => null ] ] );

		$output = $this->parse();
		$this->assertStringNotContainsString( 'data-rsspie-url', $output->getContentHolderText() );
		$this->assertSame( [], $output->getModules() );
		$this->assertSame( 3600, $output->getCacheExpiry() );
	}
}
