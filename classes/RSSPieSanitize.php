<?php
// SPDX-License-Identifier: BSD-3-Clause

class RSSPieSanitize
{
	public const NONE = 0;
	public const TEXT = 1;
	public const HTML = 2;
	public const XHTML = 4;
	public const BASE64 = 8;
	public const IRI = 16;
	public const MAYBE_HTML = 32;

	private const NAMESPACE_XHTML = "http://www.w3.org/1999/xhtml";

	private const PCRE_HTML_ATTRIBUTE = '((?:[\x09\x0A\x0B\x0C\x0D\x20]+[^\x09\x0A\x0B\x0C\x0D\x20\x2F\x3E][^\x09\x0A\x0B\x0C\x0D\x20\x2F\x3D\x3E]*(?:[\x09\x0A\x0B\x0C\x0D\x20]*=[\x09\x0A\x0B\x0C\x0D\x20]*(?:"(?:[^"]*)"|\'(?:[^\']*)\'|(?:[^\x09\x0A\x0B\x0C\x0D\x20\x22\x27\x3E][^\x09\x0A\x0B\x0C\x0D\x20\x3E]*)?))?)*)[\x09\x0A\x0B\x0C\x0D\x20]*';

	private const PCRE_XML_ATTRIBUTE = '((?:\s+(?:(?:[^\s:]+:)?[^\s:]+)\s*=\s*(?:"(?:[^"]*)"|\'(?:[^\']*)\'))*)\s*';

	private const STRIP_HTMLTAGS = [
		"base",
		"blink",
		"body",
		"doctype",
		"embed",
		"font",
		"form",
		"frame",
		"frameset",
		"html",
		"iframe",
		"input",
		"marquee",
		"meta",
		"noscript",
		"object",
		"param",
		"script",
		"style",
	];

	private const STRIP_ATTRIBUTES = [
		"bgsound",
		"expr",
		"id",
		"style",
		"onclick",
		"onerror",
		"onfinish",
		"onmouseover",
		"onmouseout",
		"onfocus",
		"onblur",
		"lowsrc",
		"dynsrc",
	];

	private const ADD_ATTRIBUTES = [
		"audio" => ["preload" => "none"],
		"iframe" => ["sandbox" => "allow-scripts allow-same-origin"],
		"video" => ["preload" => "none"],
	];

	private const REPLACE_URL_ATTRIBUTES = [
		"a" => "href",
		"area" => "href",
		"audio" => "src",
		"blockquote" => "cite",
		"del" => "cite",
		"form" => "action",
		"img" => ["longdesc", "src"],
		"input" => "src",
		"ins" => "cite",
		"q" => "cite",
		"source" => "src",
		"video" => ["poster", "src"],
	];

	private const VOID_ELEMENTS = [
		"area",
		"base",
		"basefont",
		"br",
		"col",
		"frame",
		"hr",
		"img",
		"input",
		"isindex",
		"link",
		"meta",
		"param",
	];

	public static function atom10Type(SimpleXMLElement $el): int
	{
		$attributes = self::attributes($el);
		if (isset($attributes["type"])) {
			switch (strtolower(trim($attributes["type"]))) {
				case "text":
					return self::TEXT;
				case "html":
					return self::HTML;
				case "xhtml":
					return self::XHTML;
				default:
					return self::NONE;
			}
		}
		return self::TEXT;
	}

	public static function atom10ContentType(SimpleXMLElement $el): int
	{
		$attributes = self::attributes($el);
		if (isset($attributes["type"])) {
			$type = strtolower(trim($attributes["type"]));
			switch ($type) {
				case "text":
					return self::TEXT;
				case "html":
					return self::HTML;
				case "xhtml":
					return self::XHTML;
			}
			return in_array(substr($type, -4), ["+xml", "/xml"], true) ||
				substr($type, 0, 5) === "text/"
				? self::NONE
				: self::BASE64;
		}
		return self::TEXT;
	}

	public static function atom03Type(SimpleXMLElement $el): int
	{
		$attributes = self::attributes($el);
		$mode =
			isset($attributes["mode"]) &&
			strtolower(trim($attributes["mode"])) === "base64"
				? self::BASE64
				: self::NONE;
		if (isset($attributes["type"])) {
			switch (strtolower(trim($attributes["type"]))) {
				case "text":
				case "text/plain":
					return self::TEXT | $mode;
				case "html":
				case "text/html":
					return self::HTML | $mode;
				case "xhtml":
				case "application/xhtml+xml":
					return self::XHTML | $mode;
				default:
					return self::NONE | $mode;
			}
		}
		return self::TEXT | $mode;
	}

	/**
	 * The element content exactly as SimplePie's XML parser collects it.
	 */
	public static function data(SimpleXMLElement $el, bool $xhtml): string
	{
		$node = dom_import_simplexml($el);
		return $xhtml ? self::xhtmlData($node) : self::ownText($node);
	}

	public static function sanitize(
		string $data,
		int $type,
		string $base,
	): string {
		$data = trim($data);
		if ($data === "" && !($type & self::IRI)) {
			return "";
		}

		if ($type & self::MAYBE_HTML) {
			$type |= preg_match(
				'/(&(#(x[0-9a-fA-F]+|[0-9]+)|[a-zA-Z0-9]+)|<\/[A-Za-z][^\x09\x0A\x0B\x0C\x0D\x20\x2F\x3E]*' .
					self::PCRE_HTML_ATTRIBUTE .
					">)/",
				$data,
			)
				? self::HTML
				: self::TEXT;
		}

		if ($type & self::BASE64) {
			$data = base64_decode($data);
		}

		if ($type & (self::HTML | self::XHTML)) {
			$data = self::sanitizeHtml($data, $type, $base);
		}

		if ($type & self::IRI) {
			$absolute = RSSPieIri::absolutize($data, $base);
			if ($absolute !== false) {
				$data = $absolute;
			}
		}

		if ($type & (self::TEXT | self::IRI)) {
			$data = htmlspecialchars($data, ENT_COMPAT, "UTF-8");
		}

		return $data;
	}

	private static function attributes(SimpleXMLElement $el): array
	{
		$attributes = [];
		foreach ($el->attributes() as $name => $value) {
			$attributes[$name] = (string) $value;
		}
		return $attributes;
	}

	private static function ownText(DOMNode $node): string
	{
		$data = "";
		foreach ($node->childNodes as $child) {
			if (
				$child->nodeType === XML_TEXT_NODE ||
				$child->nodeType === XML_CDATA_SECTION_NODE
			) {
				$data .= $child->nodeValue;
			}
		}
		return $data;
	}

	private static function xhtmlData(DOMNode $node): string
	{
		$data = "";
		foreach ($node->childNodes as $child) {
			if (
				$child->nodeType === XML_TEXT_NODE ||
				$child->nodeType === XML_CDATA_SECTION_NODE
			) {
				$data .= htmlspecialchars(
					$child->nodeValue,
					ENT_QUOTES,
					"UTF-8",
				);
			} elseif ($child instanceof DOMElement) {
				if ($child->namespaceURI !== self::NAMESPACE_XHTML) {
					// foreign markup is dropped but its XHTML descendants are not
					$data .= self::xhtmlData($child);
					continue;
				}
				$data .= "<" . $child->localName;
				foreach ($child->attributes as $attribute) {
					if ($attribute->namespaceURI === null) {
						$data .=
							" " .
							$attribute->nodeName .
							'="' .
							htmlspecialchars(
								$attribute->nodeValue,
								ENT_COMPAT,
								"UTF-8",
							) .
							'"';
					}
				}
				$data .= ">" . self::xhtmlData($child);
				if (!in_array($child->localName, self::VOID_ELEMENTS, true)) {
					$data .= "</" . $child->localName . ">";
				}
			}
		}
		return $data;
	}

	private static function sanitizeHtml(
		string $data,
		int $type,
		string $base,
	): string {
		$document = new DOMDocument();
		$document->encoding = "UTF-8";
		$data = self::preprocess($data, $type);

		set_error_handler(static fn() => true);
		$document->loadHTML($data);
		restore_error_handler();

		$xpath = new DOMXPath($document);

		foreach (self::STRIP_HTMLTAGS as $tag) {
			self::stripTag($tag, $document, $xpath);
		}

		foreach (self::STRIP_ATTRIBUTES as $attrib) {
			foreach ($xpath->query("//*[@" . $attrib . "]") as $element) {
				$element->removeAttribute($attrib);
			}
		}

		foreach (self::ADD_ATTRIBUTES as $tag => $valuePairs) {
			foreach ($document->getElementsByTagName($tag) as $element) {
				foreach ($valuePairs as $attrib => $value) {
					$element->setAttribute($attrib, $value);
				}
			}
		}

		// Sanitize::https_url() is a no-op with the default https_domains
		foreach (self::REPLACE_URL_ATTRIBUTES as $tag => $attributes) {
			foreach ($document->getElementsByTagName($tag) as $element) {
				foreach ((array) $attributes as $attribute) {
					if ($element->hasAttribute($attribute)) {
						$value = RSSPieIri::absolutize(
							$element->getAttribute($attribute),
							$base,
						);
						if ($value !== false) {
							$element->setAttribute($attribute, $value);
						}
					}
				}
			}
		}

		$body = $document->getElementsByTagName("body")->item(0);
		$data = trim($document->saveHTML($body->firstChild));
		$data = preg_replace(
			"/^<div" . self::PCRE_XML_ATTRIBUTE . ">/",
			"",
			$data,
		);
		$data = preg_replace('/<\/div>$/', "", $data);
		return str_replace("</source>", "", $data);
	}

	private static function preprocess(string $data, int $type): string
	{
		$data = preg_replace("%</?(?:html|body)[^>]*?>%is", "", $data);
		if ($type & ~self::XHTML) {
			// wrapper makes body->firstChild the whole construct
			$data = "<div>" . $data . "</div>";
			$head = "<!DOCTYPE html>";
			$contentType = "text/html";
		} else {
			$head =
				'<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">';
			$contentType = "application/xhtml+xml";
		}
		return $head .
			'<html><head><meta http-equiv="Content-Type" content="' .
			$contentType .
			'; charset=utf-8" /></head><body>' .
			$data .
			"</body></html>";
	}

	private static function stripTag(
		string $tag,
		DOMDocument $document,
		DOMXPath $xpath,
	): void {
		$elements = $xpath->query("body//" . $tag);
		if (in_array($tag, ["script", "style"], true)) {
			foreach ($elements as $element) {
				$element->parentNode->removeChild($element);
			}
			return;
		}
		foreach ($elements as $element) {
			$fragment = $document->createDocumentFragment();
			while ($element->firstChild !== null) {
				$fragment->appendChild($element->firstChild);
			}
			$element->parentNode->replaceChild($fragment, $element);
		}
	}
}
