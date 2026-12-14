<?php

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
		array $args,
	) {
		$args = $extApi->extArgsToArray($args);

		$parser = MediaWikiServices::getInstance()
			->getParserFactory()
			->create();
		$title = Title::newFromLinkTarget(
			$extApi->getPageConfig()->getLinkTarget(),
		);
		// startExternalParse() inits le parser's output
		// a bare ParserFactory parser has none and getOutput() fatals
		$parser->startExternalParse(
			$title,
			ParserOptions::newFromContext(RequestContext::getMain()),
			Parser::OT_HTML,
		);

		$frame = $parser->getPreprocessor()->newFrame();
		$html = RSSPieHooks::displayRSSFeed(
			$content,
			$args,
			$parser,
			$frame,
			true,
		);

		$metadata = $extApi->getMetadata();
		$metadata->appendOutputStrings(
			ContentMetadataCollectorStringSets::MODULE,
			$parser->getOutput()->getModules(),
		);
		$metadata->appendOutputStrings(
			ContentMetadataCollectorStringSets::MODULE_STYLE,
			$parser->getOutput()->getModuleStyles(),
		);

		if ($metadata instanceof ParserOutput) {
			$metadata->updateCacheExpiry(
				$parser->getOutput()->getCacheExpiry(),
				"RSSPie",
			);
		}

		return $extApi->htmlToDom($html);
	}
}
