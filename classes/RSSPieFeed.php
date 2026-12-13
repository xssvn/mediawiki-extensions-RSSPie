<?php
/**
 * Curse Inc.
 * RSS Pie
 * RSS Pie Feed
 * Shared feed fetching and item assembly for the <rss> tag renderer and the
 * API module. Item rows are cached per feed/arguments so a slow feed never
 * blocks page rendering more than once per cache window.
 *
 * @author		Alex Smith
 * @copyright	(c) 2013 Curse Inc.
 * @license		GNU General Public License v2.0 or later
 * @package		RSS Pie
 * @link		https://gitlab.com/hydrawiki
 *
 **/

use MediaWiki\Content\TextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

class RSSPieFeed
{
	/**
	 * How long the whitelist template and failed feed lookups stay cached.
	 * Whitelist edits can take this long to become effective.
	 *
	 * @access	public
	 * @var		integer
	 */
	const WHITELIST_CACHE_TIME = 300;

	/**
	 * How long failed feed lookups stay cached before being retried.
	 *
	 * @access	public
	 * @var		integer
	 */
	const ERROR_CACHE_TIME = 300;

	/**
	 * Get the item rows for the given tag arguments.
	 * Rows are cached per feed/arguments and shared by every rendering of the
	 * same tag configuration.
	 *
	 * @access	public
	 * @param	array		Tag arguments: url, max, descriptionlength, filterin, filterout, sort.
	 * @param	boolean		Whether a cache miss may fetch the feed over the network.
	 * @return	array|null	Rows ready for rendering; null when the feed is unavailable or was not fetched.
	 */
	public static function getRows(array $args, $fetch = true)
	{
		$cache = self::getCache();
		$cacheKey = self::getCacheKey($args);

		$cached = $cache->get($cacheKey);
		if ($cached === "error") {
			// Feed lookups fail often when a feed is down; do not hammer it on every page view.
			return null;
		}
		if ($cached !== false) {
			return $cached;
		}
		if (!$fetch) {
			return null;
		}

		$rows = $cache->getWithSetCallback(
			$cacheKey,
			self::getCacheTime(),
			static function ($oldValue, &$ttl) use ($args) {
				$fetched = self::fetchRows($args);
				if ($fetched === null) {
					$ttl = self::ERROR_CACHE_TIME;
					return "error";
				}
				return $fetched;
			},
			["lockTSE" => 30]
		);
		return $rows === "error" ? null : $rows;
	}

	/**
	 * Fetches the feed and assembles render-ready item rows.
	 * Row values are raw feed text; markup wrapping and date rendering happen
	 * later per request so rows can be shared between renderings.
	 *
	 * @access	private
	 * @param	array	Tag arguments: url, max, descriptionlength, filterin, filterout, sort.
	 * @return	array|null	Rows, or null when the feed could not be fetched.
	 */
	private static function fetchRows(array $args)
	{
		$feed = self::fetchFeed($args["url"]);
		if ($feed === null) {
			return null;
		}

		$filterIn = self::parseFilter($args["filterin"]);
		$filterOut = self::parseFilter($args["filterout"]);

		$rows = [];
		$loopCount = 0;
		while ($loopCount < 100) {
			if (count($rows) >= intval($args["max"])) {
				break;
			}

			$item = $feed->get_item($loopCount);
			if (empty($item)) {
				//No more items in the feed.
				break;
			}

			$description = trim(strip_tags((string) $item->get_description()));
			$match = count($filterIn) === 0;
			foreach ($filterIn as $filter) {
				if (stripos($description, $filter) !== false) {
					$match = true;
					break;
				}
			}
			foreach ($filterOut as $filter) {
				if (stripos($description, $filter) !== false) {
					$match = false;
					break;
				}
			}
			if (!$match) {
				$loopCount++;
				continue;
			}

			$author = $item->get_author();
			$rows[] = [
				"title" => strip_tags((string) $item->get_title()),
				"description" =>
					trim(
						mb_substr(
							$description,
							0,
							intval($args["descriptionlength"]),
						),
					) . "...",
				"author" => $author ? strip_tags((string) $author->name) : "",
				"link" => $item->get_link(),
				"ts" => $item->get_date("U"),
			];
			$loopCount++;
		}

		if ($args["sort"] === "oldest") {
			$rows = array_reverse($rows);
		}

		return $rows;
	}

	/**
	 * Sets up and fetches the feed.
	 *
	 * @access	private
	 * @param	string	RSS Feed URL
	 * @return	mixed	SimplePie object, or null when the feed could not be fetched.
	 */
	private static function fetchFeed($url)
	{
		wfDebug(__METHOD__ . ": Fetching RSS feed - " . $url);

		$feed = new SimplePie();
		$feed->set_feed_url($url);
		$feed->enable_cache(false);
		$feed->enable_order_by_date(true);
		$feed->strip_htmltags();
		$feed->init();
		$feed->handle_content_type();

		return $feed->error() ? null : $feed;
	}

	/**
	 * Builds the item template wikitext for the given rows.
	 * Each row becomes one invocation of the item template, e.g.
	 * {{Mediawiki:Rss_item_template | title = ... | link = ... }}.
	 *
	 * @access	public
	 * @param	array		Rows as returned by getRows().
	 * @param	string		[Optional] Item(Format) Template
	 * @param	string		PHP date function compatible format string.
	 * @return	string		Wikitext to be parsed.
	 */
	public static function renderTags(array $rows, $itemTemplate, $dateFormat)
	{
		$itemTemplate = empty($itemTemplate)
			? "Mediawiki:Rss_item_template"
			: $itemTemplate;
		$itemTemplateTag = wfMessage(
			"rss_item_template_tag",
			$itemTemplate,
		)->plain();

		$tags = [];
		foreach ($rows as $row) {
			$tag = $itemTemplateTag;
			$values = [
				"title" => "<nowiki>" . $row["title"] . "</nowiki>",
				"description" => "<nowiki>" . $row["description"] . "</nowiki>",
				"author" => "<nowiki>" . $row["author"] . "</nowiki>",
				"link" => $row["link"],
				"date" => $row["ts"]
					? date($dateFormat, intval($row["ts"]))
					: "",
			];
			foreach ($values as $key => $value) {
				$tag = str_replace("{{{" . $key . "}}}", $value, $tag);
			}
			$tags[] = trim($tag);
		}

		return implode("\n", $tags);
	}

	/**
	 * Maximum age in seconds for generated content, from the RSSPieCacheTime
	 * configuration value.
	 *
	 * @access	public
	 * @return	integer	Cache time in seconds
	 */
	public static function getCacheTime()
	{
		return MediaWikiServices::getInstance()
			->getMainConfig()
			->get("RSSPieCacheTime");
	}

	/**
	 * Checks the provided feed URL against the whitelist and validates the URL structure.
	 *
	 * @access	public
	 * @param	string	RSS Feed URL
	 * @return	boolean	Valid URL
	 */
	public static function checkURLWhitelist($url)
	{
		$cache = self::getCache();
		$cacheKey = $cache->makeKey("rsspie", "whitelist", "v2");

		$templateText = $cache->get($cacheKey);
		if ($templateText === false) {
			$templateText = (string) self::fetchTemplate(
				"MediaWiki:Rss_Whitelist",
			);
			$cache->set($cacheKey, $templateText, self::WHITELIST_CACHE_TIME);
		}

		$templateText = str_replace(["\r\n", "\n", "\r"], "\n", $templateText);
		$whitelistEntries = explode("\n", $templateText);

		$validUrl = false;
		foreach ($whitelistEntries as $filter) {
			if (!empty($filter)) {
				$filter = str_replace("\*", ".*?", preg_quote($filter, "#"));
				if (preg_match("#" . $filter . "#is", $url)) {
					$validUrl = true;
					break;
				}
			}
		}
		return $validUrl;
	}

	/**
	 * Fetches the current wikitext of a wiki page.
	 *
	 * @access	private
	 * @param	string	Page name, e.g. "MediaWiki:Rss_Whitelist".
	 * @return	string|null	Wikitext, or null when the page does not exist.
	 */
	private static function fetchTemplate($pageName)
	{
		$title = Title::newFromText($pageName);
		if (!$title) {
			return null;
		}

		$services = MediaWikiServices::getInstance();
		$revision = $services->getRevisionLookup()->getRevisionByTitle($title);
		if (!$revision) {
			return null;
		}

		$content = $revision->getMainContentRaw();
		if ($content instanceof TextContent) {
			return $content->getText();
		}
		return null;
	}

	/**
	 * The shared cache used for feed rows and whitelist lookups.
	 *
	 * @access	private
	 * @return	\Wikimedia\ObjectCache\WANObjectCache
	 */
	private static function getCache()
	{
		return MediaWikiServices::getInstance()->getWANObjectCache();
	}

	/**
	 * Cache key for the given tag arguments.
	 *
	 * @access	public
	 * @param	array	Tag arguments
	 * @return	string	Cache key
	 */
	public static function getCacheKey(array $args)
	{
		return self::getCache()->makeKey(
			"rsspie",
			"feed",
			"v2",
			hash(
				"sha256",
				serialize([
					$args["url"],
					intval($args["max"]),
					intval($args["descriptionlength"]),
					self::parseFilter($args["filterin"]),
					self::parseFilter($args["filterout"]),
					$args["sort"],
				]),
			),
		);
	}

	/**
	 * Splits a comma delimited filter argument into words.
	 *
	 * @access	private
	 * @param	string	[Optional] Comma delimited list of words.
	 * @return	array	Array of words.
	 */
	private static function parseFilter($filter)
	{
		if ($filter === null || empty($filter)) {
			return [];
		}
		return explode(",", trim($filter, ","));
	}
}
