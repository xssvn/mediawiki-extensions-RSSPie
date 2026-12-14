<?php

class RSSPieParser
{
	private const ATOM_10 = "http://www.w3.org/2005/Atom";
	private const ATOM_03 = "http://purl.org/atom/ns#";
	private const RDF = "http://www.w3.org/1999/02/22-rdf-syntax-ns#";
	private const RSS_10 = "http://purl.org/rss/1.0/";
	private const RSS_090 = "http://my.netscape.com/rdf/simple/0.9/";
	private const DC_11 = "http://purl.org/dc/elements/1.1/";
	private const DC_10 = "http://purl.org/dc/elements/1.0/";
	private const ITUNES = "http://www.itunes.com/dtds/podcast-1.0.dtd";
	private const CONTENT = "http://purl.org/rss/1.0/modules/content/";
	private const XML = "http://www.w3.org/XML/1998/namespace";
	private const IANA = "http://www.iana.org/assignments/relation/";
	private const ISEGMENT = '/^([A-Za-z0-9\-._~\x{A0}-\x{D7FF}\x{F900}-\x{FDCF}\x{FDF0}-\x{FFEF}\x{10000}-\x{1FFFD}\x{20000}-\x{2FFFD}\x{30000}-\x{3FFFD}\x{40000}-\x{4FFFD}\x{50000}-\x{5FFFD}\x{60000}-\x{6FFFD}\x{70000}-\x{7FFFD}\x{80000}-\x{8FFFD}\x{90000}-\x{9FFFD}\x{A0000}-\x{AFFFD}\x{B0000}-\x{BFFFD}\x{C0000}-\x{CFFFD}\x{D0000}-\x{DFFFD}\x{E1000}-\x{EFFFD}!$&\'()*+,;=@]|(%[0-9ABCDEF]{2}))+$/u';

	private const F_ATOM_10 = 1;
	private const F_ATOM_03 = 2;
	private const F_RDF = 4;
	private const F_RSS = 8;

	/**
	 * Rows come back in SimplePie's order, that being:
	 * newest first, items without a usable date on top.
	 */
	public static function parse(string $xml, string $url): ?array
	{
		$previous = libxml_use_internal_errors(true);
		$doc = simplexml_load_string(
			$xml,
			"SimpleXMLElement",
			LIBXML_NONET | LIBXML_NOCDATA,
		);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		if ($doc === false) {
			return null;
		}

		$root = dom_import_simplexml($doc);
		if (str_contains($xml, "<!ENTITY")) {
			self::expandEntities($root->ownerDocument, $xml);
		}

		$kind = self::feedKind($root);
		if ($kind === 0) {
			return null;
		}

		$links = self::feedLinks($doc, $kind, $url);
		$base =
			self::relLinks($links, "alternate")[0] ??
			(self::relLinks($links, "self")[0] ?? $url);

		$items = array_merge(
			self::all($doc, self::ATOM_10, "entry"),
			self::all($doc, self::ATOM_03, "entry"),
			self::all($doc, self::RSS_10, "item"),
			self::all($doc, self::RSS_090, "item"),
			self::channelTags($doc, $kind, "", "item"),
		);

		$rows = [];
		foreach ($items as $item) {
			$rows[] = [
				"title" => strip_tags(self::title($item)),
				"description" => trim(strip_tags(self::description($item))),
				"author" => strip_tags(self::author($item, $doc, $kind)),
				"link" => self::link($item, $base),
				"ts" => self::date($item),
			];
		}

		usort($rows, static function (array $a, array $b): int {
			if ($a["ts"] && $b["ts"]) {
				return $a["ts"] > $b["ts"] ? -1 : 1;
			}
			if ($a["ts"]) {
				return 1;
			}
			if ($b["ts"]) {
				return -1;
			}
			return 0;
		});

		return $rows;
	}

	/**
	 * Replaces entity reference nodes with the literal replacement text from
	 * the internal DTD subset. Expat, which SimplePie used, substitutes that
	 * text as character data without parsing its markup or expanding the
	 * entity references inside it.
	 */
	private static function expandEntities(DOMDocument $doc, string $xml): void
	{
		$entities = [];
		$pattern = '/<!ENTITY\s+([^\s%]+)\s+(?:"([^"]*)"|\'([^\']*)\')/';
		if (
			preg_match_all(
				$pattern,
				$xml,
				$matches,
				PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
			)
		) {
			foreach ($matches as $match) {
				$entities[$match[1]] = $match[2] ?? $match[3];
			}
		}
		if (!$entities) {
			return;
		}

		$stack = [$doc->documentElement];
		while ($stack) {
			$children = [];
			foreach (array_pop($stack)->childNodes as $child) {
				$children[] = $child;
			}
			foreach ($children as $child) {
				if ($child->nodeType === XML_ELEMENT_NODE) {
					$stack[] = $child;
				} elseif (
					$child->nodeType === XML_ENTITY_REF_NODE &&
					isset($entities[$child->nodeName])
				) {
					$child->parentNode->replaceChild(
						$doc->createTextNode($entities[$child->nodeName]),
						$child,
					);
				}
			}
		}
	}

	private static function feedKind(DOMElement $root): int
	{
		$ns = $root->namespaceURI ?? "";
		return match (true) {
			$root->localName === "feed" && $ns === self::ATOM_10
				=> self::F_ATOM_10,
			$root->localName === "feed" && $ns === self::ATOM_03
				=> self::F_ATOM_03,
			$root->localName === "RDF" && $ns === self::RDF => self::F_RDF,
			$root->localName === "rss" && $ns === "" => self::F_RSS,
			default => 0,
		};
	}

	private static function all(
		SimpleXMLElement $el,
		string $ns,
		string $tag,
	): array {
		// compat
		$out = [];
		foreach (dom_import_simplexml($el)->childNodes as $node) {
			if (
				$node->nodeType === XML_ELEMENT_NODE &&
				$node->localName === $tag &&
				($node->namespaceURI ?? "") === $ns
			) {
				$out[] = simplexml_import_dom($node);
			}
		}
		return $out;
	}

	private static function one(
		SimpleXMLElement $el,
		string $ns,
		string $tag,
	): ?SimpleXMLElement {
		return self::all($el, $ns, $tag)[0] ?? null;
	}

	private static function attr(
		SimpleXMLElement $el,
		string $name,
		string $ns = "",
	): ?string {
		$node = dom_import_simplexml($el);
		$ns = $ns === "" ? null : $ns;
		return $node->hasAttributeNS($ns, $name)
			? $node->getAttributeNS($ns, $name)
			: null;
	}

	private static function channelTags(
		SimpleXMLElement $root,
		int $kind,
		string $ns,
		string $tag,
	): array {
		if ($kind === self::F_ATOM_10 || $kind === self::F_ATOM_03) {
			return self::all($root, $ns, $tag);
		}

		$channels = [];
		if ($kind === self::F_RDF) {
			foreach ([self::RSS_10, self::RSS_090] as $cns) {
				if (self::rdfHasRss($root, $cns)) {
					$channels[] = $cns;
				}
			}
			if (!$channels) {
				return self::all($root, $ns, $tag);
			}
		} elseif (
			!in_array(
				trim((string) self::attr($root, "version")),
				["0.91", "0.92", "0.93", "0.94", "2.0"],
				true,
			)
		) {
			// compat
			$channels = [self::RSS_10, self::RSS_090];
		}

		foreach ($channels as $cns) {
			$channel = self::one($root, $cns, "channel");
			if (
				$channel !== null &&
				($found = self::all($channel, $ns, $tag))
			) {
				return $found;
			}
		}
		if ($kind === self::F_RDF) {
			return [];
		}

		$channel = self::one($root, "", "channel");
		return $channel === null ? [] : self::all($channel, $ns, $tag);
	}

	private static function rdfHasRss(SimpleXMLElement $root, string $ns): bool
	{
		foreach (["channel", "image", "item", "textinput"] as $tag) {
			if (self::all($root, $ns, $tag)) {
				return true;
			}
		}
		return false;
	}

	private static function feedLinks(
		SimpleXMLElement $root,
		int $kind,
		string $url,
	): array {
		$links = [];
		foreach ([self::ATOM_10, self::ATOM_03] as $ns) {
			foreach (self::channelTags($root, $kind, $ns, "link") as $link) {
				$href = self::attr($link, "href");
				if ($href === null) {
					continue;
				}
				$rel = self::attr($link, "rel") ?? "alternate";
				$links[$rel][] = self::iri(
					$href,
					self::explicitBase($link) ?? $url,
				);
			}
		}
		foreach ([self::RSS_10, self::RSS_090, ""] as $ns) {
			$link = self::channelTags($root, $kind, $ns, "link")[0] ?? null;
			if ($link !== null) {
				$links["alternate"][] = self::iri(
					RSSPieSanitize::data($link, false),
					self::explicitBase($link) ?? $url,
				);
			}
		}
		$guid = self::channelTags($root, $kind, "", "guid")[0] ?? null;
		if ($guid !== null && self::isPermaLink($guid)) {
			$links["alternate"][] = self::iri(
				RSSPieSanitize::data($guid, false),
				self::explicitBase($guid) ?? $url,
			);
		}
		return $links;
	}

	/**
	 * SimplePie aliases every relation that is a valid isegment to the full
	 * IANA relation IRI and back in key insertion order which is not
	 * commutative.
	 */
	private static function relLinks(array $links, string $rel): array
	{
		foreach (array_keys($links) as $key) {
			if (preg_match(self::ISEGMENT, $key)) {
				$long = self::IANA . $key;
				if (isset($links[$long])) {
					$links[$long] = array_merge($links[$key], $links[$long]);
					$links[$key] = &$links[$long];
				} else {
					$links[$long] = &$links[$key];
				}
			} elseif (str_starts_with($key, self::IANA)) {
				$links[substr($key, 41)] = &$links[$key];
			}
			$links[$key] = array_unique($links[$key]);
		}
		return $links[$rel] ?? [];
	}

	/**
	 * SimplePie starts the xml:base chain from an empty base
	 * thus a relative xml:base on the root is dropped.
	 */
	private static function explicitBase(SimpleXMLElement $el): ?string
	{
		$chain = [];
		for (
			$node = dom_import_simplexml($el);
			$node instanceof DOMElement;
			$node = $node->parentNode
		) {
			if ($node->hasAttributeNS(self::XML, "base")) {
				$chain[] = $node->getAttributeNS(self::XML, "base");
			}
		}
		if (!$chain) {
			return null;
		}

		$base = "";
		$explicit = false;
		foreach (array_reverse($chain) as $attribute) {
			$absolute = RSSPieIri::absolutize($attribute, $base);
			if ($absolute !== false) {
				$base = $absolute;
				$explicit = true;
			}
		}
		return $explicit ? $base : null;
	}

	private static function isPermaLink(SimpleXMLElement $guid): bool
	{
		$isPermaLink = self::attr($guid, "isPermaLink");
		return $isPermaLink === null ||
			strtolower(trim($isPermaLink)) === "true";
	}

	private static function iri(string $url, string $base): string
	{
		return RSSPieSanitize::sanitize($url, RSSPieSanitize::IRI, $base);
	}

	private static function construct(
		SimpleXMLElement $el,
		int $type,
		bool $xhtml,
	): string {
		return RSSPieSanitize::sanitize(
			RSSPieSanitize::data($el, $xhtml),
			$type,
			"",
		);
	}

	private static function title(SimpleXMLElement $item): string
	{
		$el = self::one($item, self::ATOM_10, "title");
		if ($el !== null) {
			return self::construct(
				$el,
				RSSPieSanitize::atom10Type($el),
				self::attr($el, "type") === "xhtml",
			);
		}
		$el = self::one($item, self::ATOM_03, "title");
		if ($el !== null) {
			return self::construct(
				$el,
				RSSPieSanitize::atom03Type($el),
				self::attr($el, "mode") === "xml",
			);
		}
		foreach ([self::RSS_10, self::RSS_090, ""] as $ns) {
			$el = self::one($item, $ns, "title");
			if ($el !== null) {
				return self::construct($el, RSSPieSanitize::MAYBE_HTML, true);
			}
		}
		foreach ([self::DC_11, self::DC_10] as $ns) {
			$el = self::one($item, $ns, "title");
			if ($el !== null) {
				return self::construct($el, RSSPieSanitize::TEXT, false);
			}
		}
		return "";
	}

	private static function description(SimpleXMLElement $item): string
	{
		foreach (
			[
				[self::ATOM_10, "summary", "atom10"],
				[self::ATOM_03, "summary", "atom03"],
				[self::RSS_10, "description", "maybe"],
				["", "description", "html"],
				[self::DC_11, "description", "text"],
				[self::DC_10, "description", "text"],
				[self::ITUNES, "summary", "html"],
				[self::ITUNES, "subtitle", "text"],
				[self::RSS_090, "description", "html"],
				[self::ATOM_10, "content", "content10"],
				[self::ATOM_03, "content", "atom03"],
				[self::CONTENT, "encoded", "html"],
			]
			as [$ns, $tag, $kind]
		) {
			$el = self::one($item, $ns, $tag);
			if ($el === null) {
				continue;
			}
			// compat
			$value = match ($kind) {
				"atom10" => self::construct(
					$el,
					RSSPieSanitize::atom10Type($el),
					self::attr($el, "type") === "xhtml",
				),
				"content10" => self::construct(
					$el,
					RSSPieSanitize::atom10ContentType($el),
					self::attr($el, "type") === "xhtml",
				),
				"atom03" => self::construct(
					$el,
					RSSPieSanitize::atom03Type($el),
					self::attr($el, "mode") === "xml",
				),
				"maybe" => self::construct(
					$el,
					RSSPieSanitize::MAYBE_HTML,
					false,
				),
				"html" => self::construct($el, RSSPieSanitize::HTML, false),
				default => self::construct($el, RSSPieSanitize::TEXT, false),
			};
			if ($value) {
				return $value;
			}
		}
		return "";
	}

	private static function author(
		SimpleXMLElement $item,
		SimpleXMLElement $root,
		int $kind,
	): string {
		$name = self::authorName(
			static fn(string $ns, string $tag): array => self::all(
				$item,
				$ns,
				$tag,
			),
			true,
		);
		if ($name === null) {
			$source = self::one($item, self::ATOM_10, "source");
			if ($source !== null) {
				$name = self::authorName(
					static fn(string $ns, string $tag): array => self::all(
						$source,
						$ns,
						$tag,
					),
					false,
				);
			}
		}
		if ($name === null) {
			$name = self::authorName(
				static fn(string $ns, string $tag): array => self::channelTags(
					$root,
					$kind,
					$ns,
					$tag,
				),
				false,
			);
		}
		return $name ?? "";
	}

	/**
	 * @param	callable	Element lookup: (string $ns, string $tag): SimpleXMLElement[].
	 * @param	boolean	Whether an RSS <author> counts; it holds an e-mail, so it never has a name.
	 */
	private static function authorName(callable $tags, bool $rssAuthor): ?string
	{
		foreach ($tags(self::ATOM_10, "author") as $author) {
			$name = self::one($author, self::ATOM_10, "name");
			if (
				$name !== null ||
				self::one($author, self::ATOM_10, "uri") !== null ||
				self::one($author, self::ATOM_10, "email") !== null
			) {
				return $name === null
					? ""
					: self::construct($name, RSSPieSanitize::TEXT, false);
			}
		}
		$author = $tags(self::ATOM_03, "author")[0] ?? null;
		if ($author !== null) {
			$name = self::one($author, self::ATOM_03, "name");
			if (
				$name !== null ||
				self::one($author, self::ATOM_03, "url") !== null ||
				self::one($author, self::ATOM_03, "email") !== null
			) {
				return $name === null
					? ""
					: self::construct($name, RSSPieSanitize::TEXT, false);
			}
		}
		if ($rssAuthor && $tags("", "author")) {
			return "";
		}
		foreach (
			[
				[self::DC_11, "creator"],
				[self::DC_10, "creator"],
				[self::ITUNES, "author"],
			]
			as [$ns, $tag]
		) {
			$el = $tags($ns, $tag)[0] ?? null;
			if ($el !== null) {
				return self::construct($el, RSSPieSanitize::TEXT, false);
			}
		}
		return null;
	}

	private static function link(SimpleXMLElement $item, string $base): ?string
	{
		$links = [];
		foreach ([self::ATOM_10, self::ATOM_03] as $ns) {
			foreach (self::all($item, $ns, "link") as $link) {
				$href = self::attr($link, "href");
				if ($href === null) {
					continue;
				}
				$rel = self::attr($link, "rel") ?? "alternate";
				$links[$rel][] = self::iri(
					$href,
					self::explicitBase($link) ?? $base,
				);
			}
		}
		foreach ([self::RSS_10, self::RSS_090, ""] as $ns) {
			$link = self::one($item, $ns, "link");
			if ($link !== null) {
				$links["alternate"][] = self::iri(
					RSSPieSanitize::data($link, false),
					self::explicitBase($link) ?? $base,
				);
			}
		}
		$guid = self::one($item, "", "guid");
		if ($guid !== null && self::isPermaLink($guid)) {
			$links["alternate"][] = self::iri(
				RSSPieSanitize::data($guid, false),
				self::explicitBase($guid) ?? $base,
			);
		}
		return self::relLinks($links, "alternate")[0] ?? null;
	}

	private static function date(SimpleXMLElement $item): ?int
	{
		foreach (
			[
				[self::ATOM_10, "published"],
				["", "pubDate"],
				[self::DC_11, "date"],
				[self::DC_10, "date"],
				[self::ATOM_10, "updated"],
				[self::ATOM_03, "issued"],
				[self::ATOM_03, "created"],
				[self::ATOM_03, "modified"],
			]
			as [$ns, $tag]
		) {
			$el = self::one($item, $ns, $tag);
			if ($el === null) {
				continue;
			}
			$raw = RSSPieSanitize::data($el, false);
			return empty($raw) ? null : (RSSPieDate::parse($raw) ?: null);
		}
		return null;
	}
}
