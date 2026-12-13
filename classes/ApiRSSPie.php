<?php
/**
 * Curse Inc.
 * RSS Pie
 * RSS Pie API
 * Renders <rss> tag content on demand so pages containing the tag never
 * block on a slow feed. This is the only code path that fetches feeds
 * over the network.
 *
 * @author		Alex Smith
 * @copyright	(c) 2013 Curse Inc.
 * @license		GNU General Public License v2.0 or later
 * @package		RSS Pie
 * @link		https://gitlab.com/hydrawiki
 *
 **/

use MediaWiki\Api\ApiBase;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\ParamValidator\TypeDef\IntegerDef;

class ApiRSSPie extends ApiBase
{
	/**
	 * @access	public
	 */
	public function execute()
	{
		$params = $this->extractRequestParams();

		$result = ["html" => null];
		if (!RSSPieFeed::checkURLWhitelist($params["url"])) {
			$result["error"] = "whitelist";
		} else {
			$args = [
				"url" => $params["url"],
				"max" => $params["max"],
				"descriptionlength" => $params["descriptionlength"],
				"filterin" => $params["filterin"],
				"filterout" => $params["filterout"],
				"sort" => $params["sort"],
			];
			$rows = RSSPieFeed::getRows($args);
			if ($rows === null) {
				$result["error"] = "fetch";
			} else {
				// The item template parse is the same for every viewer of a
				// page, so cache the rendered HTML slightly shorter than the
				// rows it was built from.
				$cache = MediaWikiServices::getInstance()->getWANObjectCache();
				$htmlKey = $cache->makeKey(
					"rsspie",
					"html",
					RSSPieFeed::getCacheKey($args),
					sha1(
						$params["itemtemplate"] . "\n" .
						$params["dateformat"] . "\n" .
						$params["page"] . "\n" .
						$this->getContext()->getLanguage()->getCode()
					),
				);
				$result["html"] = $cache->getWithSetCallback(
					$htmlKey,
					max(60, RSSPieFeed::getCacheTime() - 300),
					function () use ($rows, $params) {
						return $this->parse(
							RSSPieFeed::renderTags(
								$rows,
								$params["itemtemplate"],
								$params["dateformat"],
							),
							$params["page"],
						);
					},
					["lockTSE" => 30],
				);
			}
		}

		$this->getResult()->addValue(null, $this->getModuleName(), $result);
	}

	/**
	 * Parses item template wikitext into HTML outside of a page parse.
	 * The item template page is expanded with the same machinery a normal
	 * page render uses.
	 *
	 * @access	private
	 * @param	string	Wikitext
	 * @param	string	[Optional] Page the wikitext belongs to, used as template expansion context.
	 * @return	string	HTML
	 */
	private function parse($wikitext, $pageName)
	{
		$title = $pageName ? Title::newFromText($pageName) : null;
		if (!$title) {
			$title = Title::newMainPage();
		}

		$services = MediaWikiServices::getInstance();
		$parser = $services->getParserFactory()->create();
		$options = ParserOptions::newFromContext($this->getContext());

		return $parser->parse($wikitext, $title, $options)->getContentHolderText();
	}

	/**
	 * @access	public
	 * @return	array	Parameters
	 */
	public function getAllowedParams()
	{
		return [
			"url" => [
				ParamValidator::PARAM_TYPE => "string",
				ParamValidator::PARAM_REQUIRED => true,
			],
			"max" => [
				ParamValidator::PARAM_TYPE => "integer",
				ParamValidator::PARAM_DEFAULT => 5,
				IntegerDef::PARAM_MIN => 1,
				IntegerDef::PARAM_MAX => 100,
			],
			"descriptionlength" => [
				ParamValidator::PARAM_TYPE => "integer",
				ParamValidator::PARAM_DEFAULT => 200,
				IntegerDef::PARAM_MIN => 0,
				IntegerDef::PARAM_MAX => 10000,
			],
			"dateformat" => [
				ParamValidator::PARAM_TYPE => "string",
				ParamValidator::PARAM_DEFAULT => "Y/m/d H:i",
			],
			"filterin" => [
				ParamValidator::PARAM_TYPE => "string",
			],
			"filterout" => [
				ParamValidator::PARAM_TYPE => "string",
			],
			"sort" => [
				ParamValidator::PARAM_TYPE => "string",
				ParamValidator::PARAM_DEFAULT => "newest",
			],
			"itemtemplate" => [
				ParamValidator::PARAM_TYPE => "string",
				ParamValidator::PARAM_DEFAULT => "Mediawiki:Rss_item_template",
			],
			"page" => [
				ParamValidator::PARAM_TYPE => "string",
			],
		];
	}
}
