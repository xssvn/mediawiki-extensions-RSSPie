<?php
/**
 * Curse Inc.
 * RSS Pie
 * RSS Pie Hooks
 *
 * @author		Alex Smith
 * @copyright	(c) 2013 Curse Inc.
 * @license		GNU General Public License v2.0 or later
 * @package		RSS Pie
 * @link		https://gitlab.com/hydrawiki
 *
 **/

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;

class RSSPieHooks
{
	/**
	 * Sets up this extensions parser functions.
	 *
	 * @access	public
	 * @param	object	Parser object passed as a reference.
	 * @return	boolean	true
	 */
	public static function onParserFirstCallInit(Parser &$parser)
	{
		$parser->setHook("rss", "RSSPieHooks::displayRSSFeed");

		return true;
	}

	/**
	 * Renders and display a RSS feed for a <rss></rss> tag.
	 *
	 * Rendering never waits on a network fetch: items are read from the feed
	 * cache, and when the cache is cold a placeholder is output that the
	 * ext.rsspie module fills in from the API asynchronously.
	 *
	 * @access	public
	 * @param	string	RSS Feed URL
	 * @param	array	Array of arguments passed to tag.
	 * @param	object	Parser Object
	 * @param	object	PPFrame Object
	 * @param	boolean	Whether to return fully parsed HTML instead of half-parsed.
	 * @return	mixed	array|error
	 */
	public static function displayRSSFeed(
		$url,
		array $args,
		Parser $parser,
		PPFrame $frame,
		bool $fullyParse = false,
	) {
		$defaultArgs = [
			"url" => $url,
			"max" => 5,
			"descriptionlength" => 200,
			"dateformat" => "Y/m/d H:i",
			"filterin" => null,
			"filterout" => null,
			"sort" => "newest",
			"itemtemplate" => "Mediawiki:Rss_item_template",
		];
		$args = array_merge($defaultArgs, $args);

		// Keep tag arguments within the API module's own validators so the
		// placeholder can always be resolved.
		$args["max"] = max(1, min(100, intval($args["max"])));
		$args["descriptionlength"] = max(0, min(10000, intval($args["descriptionlength"])));
		if (!in_array($args["sort"], ["newest", "oldest"], true)) {
			$args["sort"] = "newest";
		}

		//Check URL Whitelist
		if (!RSSPieFeed::checkURLWhitelist($args["url"])) {
			return self::error("bad_url_whitelist");
		}

		// Set max amount of time that the generated content can be cached
		$parser->getOutput()->updateCacheExpiry(RSSPieFeed::getCacheTime(), "RSSPie");

		//Never fetch the feed while rendering a page; output a placeholder instead.
		$rows = RSSPieFeed::getRows($args, false);
		if ($rows === null) {
			$parser->getOutput()->updateCacheExpiry(RSSPieFeed::ERROR_CACHE_TIME, "RSSPie");
			return self::renderPlaceholder(
				$parser,
				array_intersect_key($args, $defaultArgs),
			);
		}

		$wikitext = RSSPieFeed::renderTags(
			$rows,
			$args["itemtemplate"],
			$args["dateformat"],
		);

		// recursiveTagParse() leaves strip markers for the outer parser to
		// unstrip; callers that discard the parser must fully parse instead.
		return $fullyParse
			? $parser->recursiveTagParseFully($wikitext)
			: $parser->recursiveTagParse($wikitext);
	}

	private static function renderPlaceholder(Parser $parser, array $args)
	{
		$parser->getOutput()->addModules(["ext.rsspie"]);

		$attributes = "";
		foreach ($args as $key => $value) {
			$attributes .=
				" data-rsspie-" .
				$key .
				"='" .
				htmlspecialchars((string) $value, ENT_QUOTES) .
				"'";
		}
		$attributes .=
			" data-rsspie-page='" .
			htmlspecialchars($parser->getTitle()->getPrefixedText(), ENT_QUOTES) .
			"'";

		$errorText = wfMessage("rsspie_load_error")->escaped();

		return "<div class='rsspie'{$attributes} data-rsspie-error='{$errorText}'><span class='rsspie-loading'>" .
			wfMessage("rsspie_loading")->escaped() .
			"</span></div>";
	}

	/**
	 * Formats error message outputs.
	 *
	 * @access	private
	 * @param	string	Error key to process.
	 * @return	string	Formatted error HTML.
	 */
	private static function error($errorKey)
	{
		return "<span class='error'>" .
			wfMessage($errorKey)->parse() .
			"</span>";
	}
}
