<?php

namespace RSSPie\Tests;

use PHPUnit\Framework\TestCase;
use RSSPieParser;

/**
 * Compares RSSPieParser against the rows SimplePie 1.9.0 produced for every
 * feed body in feeds/, as recorded in feeds/expected.json.
 */
class RSSPieParserTest extends TestCase {

	private const FEEDS = __DIR__ . '/feeds';
	private const URL = 'https://example.com/feed.xml';

	/** @return array<string, array> */
	private static function expectations(): array {
		return json_decode( file_get_contents( self::FEEDS . '/expected.json' ), true );
	}

	/** @return iterable<string, array{string, array}> */
	public static function provideFeeds(): iterable {
		foreach ( self::expectations() as $file => $expected ) {
			yield $file => [ $file, $expected ];
		}
	}

	/** @dataProvider provideFeeds */
	public function testParse( string $file, array $expected ): void {
		$this->assertSame(
			isset( $expected['error'] ) ? null : $expected,
			RSSPieParser::parse( file_get_contents( self::FEEDS . '/' . $file ), self::URL ),
			$file
		);
	}

	public function testCorpusIsConsistent(): void {
		$expected = self::expectations();

		$this->assertSame(
			[],
			array_values( array_diff(
				array_map( 'basename', glob( self::FEEDS . '/*.xml' ) ),
				array_keys( $expected )
			) ),
			'Fixtures without an expectation'
		);
		$this->assertSame(
			[],
			array_values( array_diff(
				array_keys( $expected ),
				array_map( 'basename', glob( self::FEEDS . '/*' ) )
			) ),
			'Expectations without a fixture'
		);
	}
}
