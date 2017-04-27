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

if ( function_exists( 'wfLoadExtension' ) ) {
	wfLoadExtension( 'RSSPie' );
	// Keep i18n globals so mergeMessageFileList.php doesn't break
	$wgMessagesDirs['RSSPie'] = __DIR__ . '/i18n';
	wfWarn(
		'Deprecated PHP entry point used for RSSPie extension. Please use wfLoadExtension instead, ' .
		'see https://www.mediawiki.org/wiki/Extension_registration for more details.'
	);
	return;
 } else {
	die( 'This version of the RSSPie extension requires MediaWiki 1.25+' );
}
