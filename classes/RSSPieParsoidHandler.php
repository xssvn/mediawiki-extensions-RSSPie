<?php
/**
 * Parsoid bridge for the <rss> tag.
 *
 * Delegates to the legacy RSSPieHooks::displayRSSFeed() with a fresh
 * legacy parser and converts its HTML output back to DOM. Metadata
 * recorded on that throwaway parser's output is copied over, since
 * the output itself is discarded.
 */

use MediaWiki\Context\RequestContext;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use Wikimedia\Parsoid\Core\ContentMetadataCollectorStringSets;
use Wikimedia\Parsoid\Ext\ExtensionTagHandler;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;

class RSSPieParsoidHandler extends ExtensionTagHandler
{
	public function sourceToDom(
		ParsoidExtensionAPI $extApi,
		string $content,
		array $args
	) {
		$args = $extApi->extArgsToArray($args);

		$services = MediaWikiServices::getInstance();
		$parser = $services->getParserFactory()->create();

		$linkTarget = $extApi->getPageConfig()->getLinkTarget();
		$title = Title::makeTitle(
			$linkTarget->getNamespace(),
			$linkTarget->getDBkey(),
			$linkTarget->getFragment(),
			$linkTarget->getInterwiki(),
		);
		// startExternalParse() initializes the parser's output; a bare
		// ParserFactory parser has none and getOutput() fatals.
		$parser->startExternalParse(
			$title,
			ParserOptions::newFromContext(RequestContext::getMain()),
			Parser::OT_HTML,
		);

		$frame = $parser->getPreprocessor()->newFrame();
		// Fully parse: this parser is discarded, so half-parsed strip
		// markers (e.g. from the <nowiki> around feed fields) would leak
		// into the DOM as literal UNIQ text.
		$html = RSSPieHooks::displayRSSFeed($content, $args, $parser, $frame, true);

		$metadata = $extApi->getMetadata();
		// The placeholder path registers ext.rsspie on the fresh parser's
		// output, which would otherwise be lost.
		$modules = $parser->getOutput()->getModules();
		if ($modules !== []) {
			$metadata->appendOutputStrings(
				ContentMetadataCollectorStringSets::MODULE,
				$modules,
			);
		}
		$moduleStyles = $parser->getOutput()->getModuleStyles();
		if ($moduleStyles !== []) {
			$metadata->appendOutputStrings(
				ContentMetadataCollectorStringSets::MODULE_STYLE,
				$moduleStyles,
			);
		}
		// ContentMetadataCollector has no cache-expiry setter; the concrete
		// ParserOutput used in integrated mode does. Guarded the same way
		// as core's own metadata merge in ParserOutput::collectMetadata().
		if ($metadata instanceof ParserOutput) {
			$metadata->updateCacheExpiry(
				$parser->getOutput()->getCacheExpiry(),
				"RSSPie",
			);
		}

		return $extApi->htmlToDom($html);
	}
}
