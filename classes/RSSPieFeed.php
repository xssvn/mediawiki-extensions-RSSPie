<?php

use MediaWiki\Content\TextContent;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

class RSSPieFeed
{
	const WHITELIST_CACHE_TIME = 300;

	const ERROR_CACHE_TIME = 300;

	public static function getRows(array $args, $fetch = true)
	{
		$cache = self::getCache();
		$cacheKey = self::getCacheKey($args);

		$cached = $cache->get($cacheKey);
		if ($cached === "error") {
			// feed lookups fail often when a feed is down
			// so we ought not to hammer the crap outta it lol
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
			["lockTSE" => 30],
		);
		return $rows === "error" ? null : $rows;
	}

	private static function fetchRows(array $args)
	{
		$items = self::fetchItems($args["url"]);
		if ($items === null) {
			return null;
		}

		$filterIn = self::parseFilter($args["filterin"]);
		$filterOut = self::parseFilter($args["filterout"]);

		$rows = [];
		foreach (array_slice($items, 0, 100) as $item) {
			if (count($rows) >= $args["max"]) {
				break;
			}

			$description = $item["description"];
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
				continue;
			}

			$rows[] = [
				"title" => $item["title"],
				"description" =>
					trim(
						mb_substr($description, 0, $args["descriptionlength"]),
					) . "...",
				"author" => $item["author"],
				"link" => $item["link"],
				"ts" => $item["ts"],
			];
		}

		if ($args["sort"] === "oldest") {
			$rows = array_reverse($rows);
		}

		return $rows;
	}

	private static function fetchItems($url)
	{
		wfDebug(__METHOD__ . ": Fetching RSS feed - " . $url);

		$request = MediaWikiServices::getInstance()
			->getHttpRequestFactory()
			->create($url, ["timeout" => 10, "followRedirects" => true]);
		$status = $request->execute();
		if (!$status->isOK()) {
			return null;
		}

		return RSSPieParser::parse(
			$request->getContent(),
			$request->getFinalUrl(),
		);
	}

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
				"date" => $row["ts"] ? date($dateFormat, $row["ts"]) : "",
			];
			foreach ($values as $key => $value) {
				$tag = str_replace("{{{" . $key . "}}}", $value, $tag);
			}
			$tags[] = trim($tag);
		}

		return implode("\n", $tags);
	}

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
			$revision = MediaWikiServices::getInstance()
				->getRevisionLookup()
				->getRevisionByTitle(
					Title::newFromText("MediaWiki:Rss_Whitelist"),
				);
			$content = $revision?->getMainContentRaw();
			$templateText =
				$content instanceof TextContent ? $content->getText() : "";
			$cache->set($cacheKey, $templateText, self::WHITELIST_CACHE_TIME);
		}

		$templateText = str_replace(["\r\n", "\n", "\r"], "\n", $templateText);
		$whitelistEntries = explode("\n", $templateText);

		$validUrl = false;
		foreach ($whitelistEntries as $filter) {
			if (!empty($filter)) {
				preg_match("#^(https?://)?([^/]*)(.*)$#is", $filter, $parts);
				[, $scheme, $host, $path] = $parts;
				$scheme = $scheme ? preg_quote($scheme, "#") : "https?://";
				// can't let it reach into the path or the credentials now can ya?
				$host = str_replace(
					"\*",
					"[^/?\#@\\\\]*",
					preg_quote($host, "#"),
				);
				$path = str_replace("\*", ".*?", preg_quote($path, "#"));
				if (
					preg_match(
						"#^{$scheme}{$host}(?=[/?\#]|$){$path}#Dis",
						$url,
					)
				) {
					$validUrl = true;
					break;
				}
			}
		}
		return $validUrl;
	}

	private static function getCache()
	{
		return MediaWikiServices::getInstance()->getWANObjectCache();
	}

	public static function getCacheKey(array $args)
	{
		return self::getCache()->makeKey(
			"rsspie",
			"feed",
			"v3",
			hash(
				"sha256",
				serialize([
					$args["url"],
					$args["max"],
					$args["descriptionlength"],
					self::parseFilter($args["filterin"]),
					self::parseFilter($args["filterout"]),
					$args["sort"],
				]),
			),
		);
	}

	private static function parseFilter($filter)
	{
		if (empty($filter)) {
			return [];
		}
		return explode(",", trim($filter, ","));
	}
}
