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

	/**
	 * @dataProvider provideWhitelist
	 * @covers \RSSPieFeed::checkURLWhitelist
	 */
	public function testWhitelist( string $entry, string $url, bool $expected ): void {
		$this->setService( 'WANObjectCache', new WANObjectCache( [ 'cache' => new HashBagOStuff() ] ) );
		$this->editPage( 'MediaWiki:Rss_Whitelist', "https://other.example/\n$entry" );
		$this->assertSame( $expected, RSSPieFeed::checkURLWhitelist( $url ) );
	}

	public static function provideWhitelist(): array {
		return [
			[ 'https://example.com/*', 'https://example.com/feed.xml', true ],
			[ 'https://example.com/feed', 'https://example.com/feed.xml', true ],
			[ 'https://example.com/*.xml', 'https://example.com/a/b.xml', true ],
			[ 'https://example.com', 'https://example.com', true ],
			[ 'https://example.com', 'https://example.com/feed.xml', true ],
			[ 'example.com', 'http://example.com/feed.xml', true ],
			[ 'https://*.example.com/', 'https://news.example.com/feed.xml', true ],
			[ '*', 'https://anything.example/feed.xml?a=b', true ],
			[ 'https://example.com/*', 'http://127.0.0.1/?https://example.com/', false ],
			[ 'https://example.com/*', 'http://example.com/feed.xml', false ],
			[ 'https://example.com', 'https://example.com.evil.test/', false ],
			[ 'https://example.com', 'https://example.com@127.0.0.1/', false ],
			[ 'https://example.com', 'https://example.com:80@127.0.0.1/', false ],
			[ 'https://*.example.com/', 'https://127.0.0.1/.example.com/', false ],
			[ 'https://*.example.com/', 'https://127.0.0.1?.example.com/', false ],
			[ '*', 'file:///etc/passwd', false ],
		];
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
