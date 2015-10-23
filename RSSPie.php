<?php
/**
 * Curse Inc.
 * RSS Pie
 * RSS Pie Mediawiki Settings
 *
 * @author		Alexia E. Smith
 * @copyright	(c) 2013 Curse Inc.
 * @license		All Rights Reserved
 * @package		RSS Pie
 * @link		http://www.curse.com/
 *
 **/

/******************************************/
/* Credits								  */
/******************************************/
$credits = [
	'path'				=> __FILE__,
	'name'				=> 'RSS Pie',
	'author'			=> 'Alexia E. Smith, Curse Inc&copy;',
	'descriptionmsg'	=> 'rsspie_description',
	'version'			=> '1.1'
];
$wgExtensionCredits['parserhook'][] = $credits;

/******************************************/
/* Language Strings, Page Aliases, Hooks  */
/******************************************/
$extDir = __DIR__;
define('RP_EXT_DIR', __DIR__);

$wgMessagesDirs['RSSPie']				= "{$extDir}/i18n";
$wgExtensionMessagesFiles['RSSPie']		= "{$extDir}/RSSPie.i18n.php";

$wgAutoloadClasses['RSSPieHooks']		= "{$extDir}/RSSPie.hooks.php";

$wgHooks['ParserFirstCallInit'][]		= 'RSSPieHooks::onParserFirstCallInit';

$wgResourceModules['ext.rsspie'] = [
	'localBasePath' => __DIR__,
	'remoteExtPath' => 'RSSPie'
];

/**************/
/*  Settings  */
/**************/

// The maximum amount of time that RSS feed output can be cached before becoming stale
if (!isset($wgRSSPieCacheTime)) {
	$wgRSSPieCacheTime = 3600; // one hour
}
