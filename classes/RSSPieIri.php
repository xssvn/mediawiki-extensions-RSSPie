<?php
// SPDX-License-Identifier: BSD-3-Clause

class RSSPieIri
{
	private const NORMALIZATION = [
		"acap" => ["port" => 674],
		"dict" => ["port" => 2628],
		"file" => ["host" => "localhost"],
		"http" => ["port" => 80, "path" => "/"],
		"https" => ["port" => 443, "path" => "/"],
	];

	private ?string $scheme = null;
	private ?string $userinfo = null;
	private ?string $host = null;
	private ?int $port = null;
	private string $path = "";
	private ?string $query = null;
	private ?string $fragment = null;

	private function __construct(?string $iri = null)
	{
		$this->setIri($iri);
	}

	public static function absolutize(
		string $relative,
		string $base,
	): string|false {
		$relative = new self($relative);
		if (!$relative->isValid()) {
			return false;
		}
		if ($relative->scheme !== null) {
			return $relative->getUri();
		}

		$base = new self($base);
		if ($base->scheme === null || !$base->isValid()) {
			return false;
		}

		if ($relative->getIri() !== "") {
			if (
				$relative->userinfo !== null ||
				$relative->host !== null ||
				$relative->port !== null
			) {
				$target = clone $relative;
				$target->scheme = $base->scheme;
			} else {
				$target = new self();
				$target->scheme = $base->scheme;
				$target->userinfo = $base->userinfo;
				$target->host = $base->host;
				$target->port = $base->port;
				if ($relative->path !== "") {
					if ($relative->path[0] === "/") {
						$target->path = $relative->path;
					} elseif (
						($base->userinfo !== null ||
							$base->host !== null ||
							$base->port !== null) &&
						$base->path === ""
					) {
						$target->path = "/" . $relative->path;
					} elseif (
						($lastSegment = strrpos($base->path, "/")) !== false
					) {
						$target->path =
							substr($base->path, 0, $lastSegment + 1) .
							$relative->path;
					} else {
						$target->path = $relative->path;
					}
					$target->path = $target->removeDotSegments($target->path);
					$target->query = $relative->query;
				} else {
					$target->path = $base->path;
					if ($relative->query !== null) {
						$target->query = $relative->query;
					} elseif ($base->query !== null) {
						$target->query = $base->query;
					}
				}
				$target->fragment = $relative->fragment;
			}
		} else {
			$target = clone $base;
			$target->fragment = null;
		}

		$target->schemeNormalization();
		return $target->getUri();
	}

	/**
	 * @return array{scheme: ?string, authority: ?string, path: string, query: ?string, fragment: ?string}|false
	 */
	private function parseIri(string $iri)
	{
		$iri = trim($iri, "\x20\x09\x0A\x0C\x0D");
		if (
			preg_match(
				'/^(?:(?P<scheme>[^:\/?#]+):)?(:?\/\/(?P<authority>[^\/?#]*))?(?P<path>[^?#]*)(?:\?(?P<query>[^#]*))?(?:#(?P<fragment>.*))?$/',
				$iri,
				$match,
				PREG_UNMATCHED_AS_NULL,
			)
		) {
			return $match;
		}

		// only reachable when a newline follows the fragment separator
		return false;
	}

	private function removeDotSegments(string $input): string
	{
		$output = "";
		while (
			strpos($input, "./") !== false ||
			strpos($input, "/.") !== false ||
			$input === "." ||
			$input === ".."
		) {
			if (strpos($input, "../") === 0) {
				$input = substr($input, 3);
			} elseif (strpos($input, "./") === 0) {
				$input = substr($input, 2);
			} elseif (strpos($input, "/./") === 0) {
				$input = substr($input, 2);
			} elseif ($input === "/.") {
				$input = "/";
			} elseif (strpos($input, "/../") === 0) {
				$input = substr($input, 3);
				$output = substr_replace(
					$output,
					"",
					intval(strrpos($output, "/")),
				);
			} elseif ($input === "/..") {
				$input = "/";
				$output = substr_replace(
					$output,
					"",
					intval(strrpos($output, "/")),
				);
			} elseif ($input === "." || $input === "..") {
				$input = "";
			} elseif (($pos = strpos($input, "/", 1)) !== false) {
				$output .= substr($input, 0, $pos);
				$input = substr_replace($input, "", 0, $pos);
			} else {
				$output .= $input;
				$input = "";
			}
		}

		return $output . $input;
	}

	private function replaceInvalidWithPctEncoding(
		string $string,
		string $extraChars,
		bool $iprivate = false,
	): string {
		$string = preg_replace_callback(
			"/(?:%[A-Fa-f0-9]{2})+/",
			fn(array $match) => $this->removeIunreservedPercentEncoded($match),
			$string,
		);

		$string = preg_replace("/%(?![A-Fa-f0-9]{2})/", "%25", $string);

		$extraChars .=
			"ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~%";

		$position = 0;
		$strlen = strlen($string);
		while (
			($position += strspn($string, $extraChars, $position)) < $strlen
		) {
			$value = ord($string[$position]);
			$character = 0;
			$start = $position;
			$valid = true;

			if (($value & 0xe0) === 0xc0) {
				$character = ($value & 0x1f) << 6;
				$length = 2;
				$remaining = 1;
			} elseif (($value & 0xf0) === 0xe0) {
				$character = ($value & 0x0f) << 12;
				$length = 3;
				$remaining = 2;
			} elseif (($value & 0xf8) === 0xf0) {
				$character = ($value & 0x07) << 18;
				$length = 4;
				$remaining = 3;
			} else {
				$valid = false;
				$length = 1;
				$remaining = 0;
			}

			if ($remaining) {
				if ($position + $length <= $strlen) {
					for ($position++; $remaining; $position++) {
						$value = ord($string[$position]);

						if (($value & 0xc0) === 0x80) {
							$character |= ($value & 0x3f) << (--$remaining * 6);
						} else {
							$valid = false;
							$position--;
							break;
						}
					}
				} else {
					$position = $strlen - 1;
					$valid = false;
				}
			}

			if (
				!$valid ||
				($length > 1 && $character <= 0x7f) ||
				($length > 2 && $character <= 0x7ff) ||
				($length > 3 && $character <= 0xffff) ||
				($character & 0xfffe) === 0xfffe ||
				($character >= 0xfdd0 && $character <= 0xfdef) ||
				((($character > 0xd7ff && $character < 0xf900) ||
					$character < 0xa0 ||
					$character > 0xefffd) &&
					(!$iprivate ||
						$character < 0xe000 ||
						$character > 0x10fffd))
			) {
				if ($valid) {
					$position--;
				}

				for ($j = $start; $j <= $position; $j++) {
					$string = substr_replace(
						$string,
						sprintf("%%%02X", ord($string[$j])),
						$j,
						1,
					);
					$j += 2;
					$position += 2;
					$strlen += 2;
				}
			}
		}

		return $string;
	}

	private function removeIunreservedPercentEncoded(array $match): string
	{
		$bytes = explode("%", $match[0]);

		$string = "";
		$remaining = 0;
		$start = 0;
		$character = 0;
		$length = 0;
		$valid = true;

		for ($i = 1, $len = count($bytes); $i < $len; $i++) {
			$value = (int) hexdec($bytes[$i]);

			if (!$remaining) {
				$start = $i;
				$valid = true;

				if ($value <= 0x7f) {
					$character = $value;
					$length = 1;
				} elseif (($value & 0xe0) === 0xc0) {
					$character = ($value & 0x1f) << 6;
					$length = 2;
					$remaining = 1;
				} elseif (($value & 0xf0) === 0xe0) {
					$character = ($value & 0x0f) << 12;
					$length = 3;
					$remaining = 2;
				} elseif (($value & 0xf8) === 0xf0) {
					$character = ($value & 0x07) << 18;
					$length = 4;
					$remaining = 3;
				} else {
					$valid = false;
					$remaining = 0;
				}
			} else {
				if (($value & 0xc0) === 0x80) {
					$remaining--;
					$character |= ($value & 0x3f) << ($remaining * 6);
				} else {
					$valid = false;
					$remaining = 0;
					$i--;
				}
			}

			if (!$remaining) {
				if (
					!$valid ||
					($length > 1 && $character <= 0x7f) ||
					($length > 2 && $character <= 0x7ff) ||
					($length > 3 && $character <= 0xffff) ||
					$character < 0x2d ||
					$character > 0xefffd ||
					($character & 0xfffe) === 0xfffe ||
					($character >= 0xfdd0 && $character <= 0xfdef) ||
					$character === 0x2f ||
					($character > 0x39 && $character < 0x41) ||
					($character > 0x5a && $character < 0x61) ||
					($character > 0x7a && $character < 0x7e) ||
					($character > 0x7e && $character < 0xa0) ||
					($character > 0xd7ff && $character < 0xf900)
				) {
					for ($j = $start; $j <= $i; $j++) {
						$string .= "%" . strtoupper($bytes[$j]);
					}
				} else {
					for ($j = $start; $j <= $i; $j++) {
						$string .= chr((int) hexdec($bytes[$j]));
					}
				}
			}
		}

		if ($remaining) {
			for ($j = $start; $j < $len; $j++) {
				$string .= "%" . strtoupper($bytes[$j]);
			}
		}

		return $string;
	}

	private function schemeNormalization(): void
	{
		$defaults = self::NORMALIZATION[$this->scheme] ?? [];

		if (
			isset($defaults["userinfo"]) &&
			$this->userinfo === $defaults["userinfo"]
		) {
			$this->userinfo = null;
		}
		if (isset($defaults["host"]) && $this->host === $defaults["host"]) {
			$this->host = null;
		}
		if (isset($defaults["port"]) && $this->port === $defaults["port"]) {
			$this->port = null;
		}
		if (isset($defaults["path"]) && $this->path === $defaults["path"]) {
			$this->path = "";
		}
		if (isset($defaults["query"]) && $this->query === $defaults["query"]) {
			$this->query = null;
		}
		if (
			isset($defaults["fragment"]) &&
			$this->fragment === $defaults["fragment"]
		) {
			$this->fragment = null;
		}
	}

	private function isValid(): bool
	{
		if ($this->path === "") {
			return true;
		}

		$isAuthority =
			$this->userinfo !== null ||
			$this->host !== null ||
			$this->port !== null;
		if ($isAuthority && $this->path[0] === "/") {
			return true;
		}

		if (!$isAuthority && substr($this->path, 0, 2) === "//") {
			return false;
		}

		if (
			$this->scheme === null &&
			!$isAuthority &&
			strpos($this->path, ":") !== false &&
			strpos($this->path, "/", 1) !== false &&
			strpos($this->path, ":") < strpos($this->path, "/", 1)
		) {
			return false;
		}

		return true;
	}

	private function setIri(?string $iri): bool
	{
		if ($iri === null) {
			return true;
		}

		$parsed = $this->parseIri($iri);
		if ($parsed === false) {
			return false;
		}

		return $this->setScheme($parsed["scheme"]) &&
			$this->setAuthority($parsed["authority"]) &&
			$this->setPath($parsed["path"]) &&
			$this->setQuery($parsed["query"]) &&
			$this->setFragment($parsed["fragment"]);
	}

	private function setScheme(?string $scheme): bool
	{
		if ($scheme === null) {
			$this->scheme = null;
		} elseif (!preg_match('/^[A-Za-z][0-9A-Za-z+\-.]*$/', $scheme)) {
			$this->scheme = null;
			return false;
		} else {
			$this->scheme = strtolower($scheme);
		}

		return true;
	}

	private function setAuthority(?string $authority): bool
	{
		if ($authority === null) {
			$this->userinfo = null;
			$this->host = null;
			$this->port = null;
			return true;
		}

		$remaining = $authority;
		if (($userinfoEnd = strrpos($remaining, "@")) !== false) {
			$userinfo = substr($remaining, 0, $userinfoEnd);
			$remaining = substr($remaining, $userinfoEnd + 1);
		} else {
			$userinfo = null;
		}

		if (
			($portStart = strpos(
				$remaining,
				":",
				intval(strpos($remaining, "]")),
			)) !== false
		) {
			$port = substr($remaining, $portStart + 1);
			$remaining = substr($remaining, 0, $portStart);
		} else {
			$port = null;
		}

		return $this->setUserinfo($userinfo) &&
			$this->setHost($remaining) &&
			$this->setPort($port);
	}

	private function setUserinfo(?string $userinfo): bool
	{
		if ($userinfo === null) {
			$this->userinfo = null;
		} else {
			$this->userinfo = $this->replaceInvalidWithPctEncoding(
				$userinfo,
				'!$&\'()*+,;=:',
			);
			$this->schemeNormalization();
		}

		return true;
	}

	private function setHost(?string $host): bool
	{
		if ($host === null) {
			$this->host = null;
			return true;
		}

		if (substr($host, 0, 1) === "[" && substr($host, -1) === "]") {
			$literal = substr($host, 1, -1);
			if (!self::checkIpv6($literal)) {
				$this->host = null;
				return false;
			}
			$this->host = "[" . self::compressIpv6($literal) . "]";
		} else {
			$host = $this->replaceInvalidWithPctEncoding($host, '!$&\'()*+,;=');

			$position = 0;
			$strlen = strlen($host);
			while (
				($position += strcspn(
					$host,
					"ABCDEFGHIJKLMNOPQRSTUVWXYZ%",
					$position,
				)) < $strlen
			) {
				if ($host[$position] === "%") {
					$position += 3;
				} else {
					$host[$position] = strtolower($host[$position]);
					$position++;
				}
			}

			$this->host = $host;
		}

		$this->schemeNormalization();

		return true;
	}

	private function setPort(?string $port): bool
	{
		if ($port === null) {
			$this->port = null;
			return true;
		}

		if (strspn($port, "0123456789") === strlen($port)) {
			$this->port = (int) $port;
			$this->schemeNormalization();
			return true;
		}

		$this->port = null;
		return false;
	}

	private function setPath(string $path): bool
	{
		$valid = $this->replaceInvalidWithPctEncoding($path, '!$&\'()*+,;=@:/');

		// dot segments are only removed from strings that carry a scheme
		$this->path =
			$this->scheme !== null ? $this->removeDotSegments($valid) : $valid;
		$this->schemeNormalization();

		return true;
	}

	private function setQuery(?string $query): bool
	{
		if ($query === null) {
			$this->query = null;
		} else {
			$this->query = $this->replaceInvalidWithPctEncoding(
				$query,
				'!$&\'()*+,;=:@/?',
				true,
			);
			$this->schemeNormalization();
		}

		return true;
	}

	private function setFragment(?string $fragment): bool
	{
		if ($fragment === null) {
			$this->fragment = null;
		} else {
			$this->fragment = $this->replaceInvalidWithPctEncoding(
				$fragment,
				'!$&\'()*+,;=:@/?',
			);
			$this->schemeNormalization();
		}

		return true;
	}

	private function toUri(string $string): string
	{
		static $nonAscii;
		if ($nonAscii === null) {
			$nonAscii = implode("", range("\x80", "\xFF"));
		}

		$position = 0;
		$strlen = strlen($string);
		while (
			($position += strcspn($string, $nonAscii, $position)) < $strlen
		) {
			$string = substr_replace(
				$string,
				sprintf("%%%02X", ord($string[$position])),
				$position,
				1,
			);
			$position += 3;
			$strlen += 2;
		}

		return $string;
	}

	private function getIri(): string
	{
		$iri = "";
		if ($this->scheme !== null) {
			$iri .= $this->scheme . ":";
		}
		$authority = $this->getIauthority();
		if ($authority !== null) {
			$iri .= "//" . $authority;
		}
		if ($this->path !== "") {
			$iri .= $this->path;
		} elseif (
			!empty(self::NORMALIZATION[$this->scheme]["path"]) &&
			$authority !== null &&
			$authority !== ""
		) {
			$iri .= self::NORMALIZATION[$this->scheme]["path"];
		}
		if ($this->query !== null) {
			$iri .= "?" . $this->query;
		}
		if ($this->fragment !== null) {
			$iri .= "#" . $this->fragment;
		}

		return $iri;
	}

	private function getUri(): string
	{
		return $this->toUri($this->getIri());
	}

	private function getIauthority(): ?string
	{
		if (
			$this->userinfo === null &&
			$this->host === null &&
			$this->port === null
		) {
			return null;
		}

		$authority = "";
		if ($this->userinfo !== null) {
			$authority .= $this->userinfo . "@";
		}
		if ($this->host !== null) {
			$authority .= $this->host;
		}
		if ($this->port !== null && $this->port !== 0) {
			$authority .= ":" . $this->port;
		}

		return $authority;
	}

	private static function uncompressIpv6(string $ip): string
	{
		$c1 = -1;
		$c2 = -1;
		if (substr_count($ip, "::") === 1) {
			[$ip1, $ip2] = explode("::", $ip);
			$c1 = $ip1 === "" ? -1 : substr_count($ip1, ":");
			$c2 = $ip2 === "" ? -1 : substr_count($ip2, ":");
			if (strpos($ip2, ".") !== false) {
				$c2++;
			}

			if ($c1 === -1 && $c2 === -1) {
				$ip = "0:0:0:0:0:0:0:0";
			} elseif ($c1 === -1) {
				$ip = str_replace("::", str_repeat("0:", 7 - $c2), $ip);
			} elseif ($c2 === -1) {
				$ip = str_replace("::", str_repeat(":0", 7 - $c1), $ip);
			} else {
				$ip = str_replace(
					"::",
					":" . str_repeat("0:", 6 - $c2 - $c1),
					$ip,
				);
			}
		}

		return $ip;
	}

	/** @return array{string, string} */
	private static function splitIpv6Ipv4(string $ip): array
	{
		if (strpos($ip, ".") === false) {
			return [$ip, ""];
		}

		$pos = strrpos($ip, ":");
		return [substr($ip, 0, $pos), substr($ip, $pos + 1)];
	}

	private static function checkIpv6(string $ip): bool
	{
		$ip = self::uncompressIpv6($ip);
		[$ipv6, $ipv4] = self::splitIpv6Ipv4($ip);
		$ipv6 = explode(":", $ipv6);
		$ipv4 = explode(".", $ipv4);

		if (
			!(count($ipv6) === 8 && count($ipv4) === 1) &&
			!(count($ipv6) === 6 && count($ipv4) === 4)
		) {
			return false;
		}

		foreach ($ipv6 as $part) {
			if ($part === "" || strlen($part) > 4) {
				return false;
			}

			$part = ltrim($part, "0");
			if ($part === "") {
				$part = "0";
			}

			if (dechex((int) hexdec($part)) !== strtolower($part)) {
				return false;
			}
		}

		if (count($ipv4) === 4) {
			foreach ($ipv4 as $part) {
				$value = (int) $part;
				if ((string) $value !== $part || $value < 0 || $value > 0xff) {
					return false;
				}
			}
		}

		return true;
	}

	private static function compressIpv6(string $ip): string
	{
		$ip = self::uncompressIpv6($ip);
		$parts = self::splitIpv6Ipv4($ip);

		$parts[0] = preg_replace("/(^|:)0+([0-9])/", '\1\2', $parts[0]);

		if (
			preg_match_all(
				'/(?:^|:)(?:0(?::|$))+/',
				$parts[0],
				$matches,
				PREG_OFFSET_CAPTURE,
			)
		) {
			$max = 0;
			$pos = 0;
			foreach ($matches[0] as $match) {
				if (strlen($match[0]) > $max) {
					$max = strlen($match[0]);
					$pos = $match[1];
				}
			}

			$parts[0] = substr_replace($parts[0], "::", $pos, $max);
		}

		if ($parts[1] !== "") {
			return implode(":", $parts);
		}

		return $parts[0];
	}
}
