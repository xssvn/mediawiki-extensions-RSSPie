<?php

use MediaWiki\Api\ApiBase;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use Wikimedia\ParamValidator\ParamValidator;
use Wikimedia\ParamValidator\TypeDef\IntegerDef;

class ApiRSSPie extends ApiBase
{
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
				// item template parse is the same for every viewer of a page
				$cache = MediaWikiServices::getInstance()->getWANObjectCache();
				$htmlKey = $cache->makeKey(
					"rsspie",
					"html",
					RSSPieFeed::getCacheKey($args),
					sha1(
						$params["itemtemplate"] .
							"\n" .
							$params["dateformat"] .
							"\n" .
							$params["page"] .
							"\n" .
							$this->getContext()->getLanguage()->getCode(),
					),
				);
				$result["html"] = $cache->getWithSetCallback(
					$htmlKey,
					max(60, RSSPieFeed::getCacheTime() - 300),
					function () use ($rows, $params) {
						$parser = MediaWikiServices::getInstance()
							->getParserFactory()
							->create();
						return $parser
							->parse(
								RSSPieFeed::renderTags(
									$rows,
									$params["itemtemplate"],
									$params["dateformat"],
								),
								Title::newFromText($params["page"]) ??
									Title::newMainPage(),
								ParserOptions::newFromContext(
									$this->getContext(),
								),
							)
							->getContentHolderText();
					},
					["lockTSE" => 30],
				);
			}
		}

		$this->getResult()->addValue(null, $this->getModuleName(), $result);
	}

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
