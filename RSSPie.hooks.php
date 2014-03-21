<?php
/**
 * Curse Inc.
 * RSS Pie
 * RSS Pie Hooks
 *
 * @author		Alex Smith
 * @copyright	(c) 2013 Curse Inc.
 * @license		All Rights Reserved
 * @package		RSS Pie
 * @link		http://www.curse.com/
 *
 **/

class RSSPieHooks {
	/**
	 * Hooks Initialized
	 *
	 * @var		boolean
	 */
	private static $initialized = false;

	/**
	 * Cache Folder for RSS Feeds
	 *
	 * @var		string
	 */
	static private $cacheFolder = '';

	/**
	 * SimplePie Object
	 *
	 * @var		object
	 */
	static private $rss;

	/**
	 * Mediawiki Parser Object
	 *
	 * @var		object
	 */
	static private $parser;

	/**
	 * Initiates some needed classes.
	 *
	 * @access	public
	 * @return	void
	 */
	static public function init() {
		global $wgCacheDirectory;

		if (!self::$initialized) {
			define('RP_EXT_DIR', __DIR__);

			require_once(RP_EXT_DIR.'/classes/SimplePie.php');

			self::$cacheFolder = $wgCacheDirectory.'/feedCache';
			if (!is_dir(self::$cacheFolder)) {
				@mkdir(self::$cacheFolder, 0775, true);
			}

			self::$initialized = true;
		}
	}

	/**
	 * Sets up this extensions parser functions.
	 *
	 * @access	public
	 * @param	object	Parser object passed as a reference.
	 * @return	boolean	true
	 */
	static public function onParserFirstCallInit(Parser &$parser) {
		global $wgOut;
		self::init();

		$wgOut->addModules('ext.rsspie');

		$parser->setHook('rss', 'RSSPieHooks::displayRSSFeed');

		return true;
	}

	/**
	 * Renders and display a RSS feed for a <rss></rss> tag.
	 *
	 * @access	public
	 * @param	string	RSS Feed URL
	 * @param	array	Array of arguments passed to tag.
	 * @param	object	Parser Object
	 * @param	object	PPFrame Object
	 * @return	void
	 */
	static public function displayRSSFeed($url, array $args, Parser $parser, PPFrame $frame) {
		self::$parser = $parser;
		self::$parser->disableCache();

		//Check URL Whitelist
		if (!self::checkURLWhitelist($url)) {
			return self::error('bad_url_whitelist');
		}

		//Fetch the Feed from the URL.
		self::fetchFeed($url);

		$items = self::getItems((intval($args['max']) ? intval($args['max']) : 5), (intval($args['descriptionlength']) ? intval($args['descriptionlength']) : 200), (!empty($args['dateformat']) ? $args['dateformat'] : 'Y/m/d H:i'));
		if ($args['filterin']){
			$items = self::filterItems($items, 'filterin', $args['filterin']);
		}
		if ($args['filterout']){
			$items = self::filterItems($items, 'filterout', $args['filterout']);
		}
		if ($args['sort'] == 'oldest') {
			$items = array_reverse($items, true);
		}
		$parsedItems = self::parseItems($items, $args['itemtemplate']);

		return $parsedItems;
	}

	/**
	 * Checks the provided feed URL against the whitelist and validates the URL structure.
	 *
	 * @access	private
	 * @param	string	RSS Feed URL
	 * @return	boolean	Valid URL
	 */
	static private function checkURLWhitelist($url) {
		$whitelistTemplate = self::fetchTemplate('Rss_Whitelist', NS_MEDIAWIKI);
		$whitelistTemplate = str_replace(["\r\n", "\n", "\r"], "\n", $whitelistTemplate);
		$whitelistEntries = explode("\n", $whitelistTemplate);

		$validUrl = false;
		if (is_array($whitelistEntries)) {
			foreach ($whitelistEntries as $filter) {
				if (!empty($filter)) {
					$filter = str_replace('\*', '.*?', preg_quote($filter, '#'));
					if (preg_match("#".$filter."#is", $url)) {
						$validUrl = true;
						break;
					}
				}
			}
		}
		return $validUrl;
	}

	/**
	 * Sets up and fetches the feed.
	 *
	 * @access	private
	 * @param	string	RSS Feed URL
	 * @return	void
	 */
	static private function fetchFeed($url) {
		global $rpCacheDuration;

		self::$rss = new SimplePie();
		self::$rss->set_feed_url($url);
		self::$rss->enable_cache(true);
		self::$rss->set_cache_duration(($rpCacheDuration > 0 ? $rpCacheDuration : 3600));
		self::$rss->set_cache_location(self::$cacheFolder);
		self::$rss->enable_order_by_date(true);
		self::$rss->strip_htmltags();
		self::$rss->init();
		self::$rss->handle_content_type();
	}

	/**
	 * Gets a limited amount of items from the feed and assembles them.
	 *
	 * @access	private
	 * @param	integer	Items to Fetch
	 * @param	integer	Number of characters allowed for description length.
	 * @param	string	PHP date function compatible format string.
	 * @return	array	Array of Items
	 */
	static private function getItems($limit, $descriptionLength, $dateFormat) {
		global $wgUser;

		$items = [];
		if (self::$rss && !self::$rss->error()) {
			foreach (self::$rss->get_items(0, $limit) as $item) {
				$description = trim(strip_tags($item->get_description()));
				$description = trim(substr($description, 0, $descriptionLength)).'...';

				$timeCorrection = $wgUser->getOption('timecorrection');
				if (strpos($timeCorrection, 'Offset|') !== false) {
					$timeCorrection = intval(str_replace('Offset|', '', $timeCorrection) * 60);
				} else {
					$timeCorrection = 0;
				}
				$timestamp = $item->get_date('U') + $timeCorrection;

				$items[] = [
					'title'			=> "<nowiki>".strip_tags($item->get_title())."</nowiki>",
					'description'	=> "<nowiki>".$description."</nowiki>",
					'date'			=> date($dateFormat, $timestamp),
					'author'		=> "<nowiki>".strip_tags($item->get_author()->name)."</nowiki>",
					'link'			=> $item->get_link()
				];
			}
		}
		return $items;
	}

	/**
	 * removes filtered items from feed.
	 *
	 * @access	private
	 * @param	integer	Items to Fetch
	 * @param	string filter_type to know how we are filtering
	 * @param	string	words we are filtering on
	 * @return	array	Array of Items
	 */
	static private function filterItems($items, $filter_type, $args) {
		$filters = explode(',' , $args );
		$array_count = count($filters);

		if ($filter_type == 'filterout'){
			foreach ($items as $k => $v) {
				foreach ($v as $key => $value) {
						foreach ($filters as $filter){
							if(stripos($value, $filter) !== false){
								unset($items[$k]);
							}
						}
				}
			}
		}

		if ($filter_type == 'filterin'){
			foreach ($items as $k => $v) {
				foreach ($v as $key => $value) {
					if ($key == 'description'){
						foreach ($filters as $filter){
							if(stripos($value, $filter) === false){
								$items[$k]['count']++;
								if($items[$k]['count'] == $array_count){
									unset($items[$k]);
								}
							}
						}
					}
				}
			}
		}
		return $items;

	}

	/**
	 * Parses provided items through templates and generates the feed.
	 *
	 * @access	private
	 * @param	array	Array of Items
	 * @param	string	[Optional] Item(Format) Template
	 * @return	string	Rendered HTML/WikiText
	 */
	static private function parseItems($items, $itemTemplate = 'Mediawiki:Rss_item_template') {
		$itemTemplateTag = wfMessage('rss_item_template_tag', (empty($itemTemplate) ? 'Mediawiki:Rss_item_template' : $itemTemplate))->plain();

		$itemParser = new Parser();

		$tags = [];
		foreach ($items as $item) {
			$_tempTag = $itemTemplateTag;
			foreach ($item as $key => $value) {
				$_tempTag = str_replace('{{{'.$key.'}}}', $value, $_tempTag)."\n";
			}
			$tags[] = trim($_tempTag);
		}

		$parsed = $itemParser->parse(@implode("\n", $tags), self::$parser->getTitle(), self::$parser->getOptions());
		$parsedItems = $parsed->getText();

		return $parsedItems;
	}

	/**
	 * Fetches the built in item template or a custom specified template.
	 *
	 * @access	private
	 * @return	string	Item Template
	 */
	static private function getItemTemplate() {
		//Custom Built In Feed Template
		$itemTemplate = trim(self::fetchTemplate('Rss-item', NS_MEDIAWIKI));

		//Fall back to language string for the template.
		if (empty($itemTemplate)) {
			$itemTemplate = wfMessage('rss_item_template')->plain();
		}
		return $itemTemplate;
	}

	/**
	 * Fetches a template for the specified title and namespace.
	 *
	 * @access	private
	 * @param	string	Template Title
	 * @param	string	Namespace
	 * @return	string	Template
	 */
	static private function fetchTemplate($templateName, $namespace) {
		$templateTitle		= Title::newFromText($templateName, $namespace);
		$templatePage		= WikiPage::factory($templateTitle);
		$templateContent	= $templatePage->getContent(Revision::RAW);
		$templateText		= ContentHandler::getContentText($templateContent);

		return $templateText;
	}

	/**
	 * Formats error message outputs.
	 *
	 * @access	private
	 * @param	string	Error key to process.
	 * @return	string	Formatted error HTML.
	 */
	static private function error($errorKey) {
		return "<span class='error'>".wfMessage($errorKey)->parse()."</span>";
	}
}
?>