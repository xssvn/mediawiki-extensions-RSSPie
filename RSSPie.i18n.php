<?php
/**
 * Curse Inc.
 * RSS Pie
 * RSS Pie Language Strings
 *
 * @author		Alexia E. Smith
 * @copyright	(c) 2013 Curse Inc.
 * @license		All Rights Reserved
 * @package		RSS Pie
 * @link		http://www.curse.com/
 *
 **/

$messages = [];

$messages['en'] = [
	'rsspie'					=> 'RSS Pie',
	'rsspie_description'		=> 'RSS extension based on the SimplePie library.',
	'bad_url_whitelist'			=> 'That RSS feed does not exist in the whitelist or the whitelist is not configured.  Please visit [[MediaWiki:Rss_Whitelist]] to edit the whitelist.',
	'rss_item_template_tag'		=> '{{$1 | title = {{{title}}} | link = {{{link}}} | date = {{{date}}} | author = {{{author}}} | description = {{{description}}} }}',
	'rss_item_template'			=> "<div class='rss_item'>
'''<span class='plainlinks'>[{{{link}}} {{{title}}}]</span> - {{{author}}} - <span class='date_epoch'>{{{date}}}</span>'''
: {{{description}}}
</div>"
];
?>