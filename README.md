# RSSPie

**RSSPie** is an extension for MediaWiki that provides a parser for RSS and Atom feeds.

This version is a fork of the [original](https://gitlab.com/hydrawiki/extensions/rsspie/) RSSPie extension from Gamepedia. Although it no longer uses SimplePie, it aims to behave and be compatible with the original incarnation.

## Installation

### Using [phuo](https://github.com/t7ru/phuo)

```sh
phuo add github:xssvn/RSSPie
```

### Traditional

```sh
git clone https://github.com/xssvn/mediawiki-extensions-RSSPie.git extensions/RSSPie
```

In `LocalSettings.php`:

```php
wfLoadExtension( 'RSSPie' );
```

## License

[GPLv2](./LICENSE)
