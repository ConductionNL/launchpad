<?php

/**
 * NewsFeedParser
 *
 * Parses an RSS 2.0 or Atom feed into News widget items: title, link,
 * date, summary (sanitised), thumbnail and a stable guid. Split from
 * NewsWidgetService, which fetches, caches and merges the feeds.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Psr\Log\LoggerInterface;
use SimpleXMLElement;

/**
 * The items of one RSS or Atom feed.
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsFeedParser {
	/**
	 * Cleans each item's summary.
	 *
	 * @var NewsSummarySanitiser
	 */
	private readonly NewsSummarySanitiser $sanitiser;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs a feed that does not parse.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
		$this->sanitiser = new NewsSummarySanitiser();
	}//end __construct()

	/**
	 * Parse a raw feed payload (RSS 2.0 or Atom 1.0) into the canonical
	 * item shape. Items without a guid receive a synthetic
	 * `sha1(title|pubDate|sourceUrl)` identifier (REQ-NEWS-003).
	 *
	 * @param string $feedContent Raw XML payload.
	 * @param string $sourceUrl URL the payload was fetched from.
	 * @param string $sourceTitle Display name for the feed; replaced by
	 *                            the channel/feed title when present.
	 *
	 * @return array<int, array<string, mixed>> Parsed items.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function parse(string $feedContent, string $sourceUrl, string $sourceTitle): array {
		if (trim(string: $feedContent) === '') {
			return [];
		}

		$xml = $this->loadFeedXml(feedContent: $feedContent, sourceUrl: $sourceUrl);
		if ($xml === null) {
			return [];
		}

		$source = new FeedSource(url: $sourceUrl, title: $sourceTitle);

		// Atom 1.0: <feed><entry/>…</feed>.
		if ($xml->getName() === 'feed') {
			return $this->normaliseAtomFeed(feed: $xml, source: $source->titledBy(node: $xml));
		}

		return $this->normaliseRssFeed(xml: $xml, fallback: $source);
	}//end parse()


	/**
	 * Convert every `<entry>` of an Atom feed into the canonical item shape.
	 *
	 * @param SimpleXMLElement $feed The Atom `<feed>` root.
	 * @param FeedSource $source Feed URL and resolved display name.
	 *
	 * @return array<int, array<string, mixed>> Parsed items.
	 */
	private function normaliseAtomFeed(SimpleXMLElement $feed, FeedSource $source): array {
		$items = [];
		foreach ($feed->entry as $entry) {
			$items[] = $this->normaliseAtomEntry(entry: $entry, source: $source);
		}

		return $items;
	}//end normaliseAtomFeed()


	/**
	 * Convert every `<item>` of an RSS 2.0 channel into the canonical item
	 * shape, accepting the bare `<channel>` root some publishers ship.
	 *
	 * @param SimpleXMLElement $xml The parsed feed document.
	 * @param FeedSource $fallback Feed URL and the display name used when
	 *                             the channel has no title.
	 *
	 * @return array<int, array<string, mixed>> Parsed items, empty for an
	 *                                          unsupported root.
	 */
	private function normaliseRssFeed(SimpleXMLElement $xml, FeedSource $fallback): array {
		$rootName = $xml->getName();
		$channel = self::resolveRssChannel(xml: $xml, rootName: $rootName);
		if ($channel === null) {
			$this->logger->info(
				message: 'NewsWidget: unsupported feed root <' . $rootName . '> for ' . $fallback->url
			);
			return [];
		}

		$source = $fallback->titledBy(node: $channel);
		$items = [];
		foreach ($channel->item as $item) {
			$items[] = $this->normaliseRssItem(item: $item, source: $source);
		}

		return $items;
	}//end normaliseRssFeed()


	/**
	 * Parse a raw feed payload, logging and returning null when the XML is
	 * not well-formed so the caller can skip the feed.
	 *
	 * C2: LIBXML_NOENT is deliberately NOT passed — it resolves (not
	 * disables) entities, enabling XXE. LIBXML_NONET blocks external
	 * DTD/entity fetches.
	 *
	 * @param string $feedContent Raw XML payload.
	 * @param string $sourceUrl URL the payload came from (for logging).
	 *
	 * @return SimpleXMLElement|null Parsed document, or null when malformed.
	 */
	private function loadFeedXml(string $feedContent, string $sourceUrl): ?SimpleXMLElement {
		$previousErrors = libxml_use_internal_errors(use_errors: true);
		$xml = simplexml_load_string(
			data: $feedContent,
			class_name: SimpleXMLElement::class,
			options: LIBXML_NONET
		);
		libxml_clear_errors();
		libxml_use_internal_errors(use_errors: $previousErrors);

		if ($xml === false) {
			$this->logger->info(
				message: 'NewsWidget: could not parse feed XML for ' . $sourceUrl
			);
			return null;
		}

		return $xml;
	}//end loadFeedXml()


	/**
	 * Locate the RSS `<channel>` node for either supported RSS shape.
	 *
	 * Accepts the standard `<rss><channel>` nesting and the bare
	 * `<channel>` root some publishers ship without an `<rss>` wrapper.
	 *
	 * @param SimpleXMLElement $xml The parsed feed document.
	 * @param string $rootName Name of the document root element.
	 *
	 * @return SimpleXMLElement|null The channel node, or null when the
	 *                               root is not a supported RSS shape.
	 */
	private static function resolveRssChannel(SimpleXMLElement $xml, string $rootName): ?SimpleXMLElement {
		if ($rootName === 'rss' && isset($xml->channel) === true) {
			return $xml->channel;
		}

		if ($rootName === 'channel') {
			return $xml;
		}

		return null;
	}//end resolveRssChannel()


	/**
	 * Text of the first child element present out of `$names`.
	 *
	 * Encodes the "optional child, empty string when absent" convention
	 * the feed normalisers apply to every scalar field. A child that
	 * exists but is empty still wins over a later name in the list.
	 *
	 * @param SimpleXMLElement $node Parent node.
	 * @param array $names Child element names, tried in order.
	 *
	 * @return string Text of the first present child, or '' when none is.
	 */
	private static function childText(SimpleXMLElement $node, array $names): string {
		foreach ($names as $name) {
			if (isset($node->$name) === true) {
				return (string)$node->$name;
			}
		}

		return '';
	}//end childText()


	/**
	 * Convert a single Atom `<entry>` into the canonical item shape.
	 *
	 * @param SimpleXMLElement $entry The Atom entry node.
	 * @param FeedSource $source The feed URL and display name.
	 *
	 * @return array<string, mixed> Canonical item.
	 */
	private function normaliseAtomEntry(SimpleXMLElement $entry, FeedSource $source): array {
		return $this->canonicalItem(
			fields: [
				'guid' => self::childText(node: $entry, names: ['id']),
				'title' => self::childText(node: $entry, names: ['title']),
				'summary' => self::childText(node: $entry, names: ['summary', 'content']),
				'link' => self::atomLink(entry: $entry),
				'pubDate' => self::childText(node: $entry, names: ['updated', 'published']),
				'thumbnailUrl' => null,
			],
			source: $source
		);
	}//end normaliseAtomEntry()


	/**
	 * The `href` of an Atom entry's `<link href="…"/>`, or '' without one.
	 *
	 * @param SimpleXMLElement $entry The Atom entry node.
	 *
	 * @return string
	 */
	private static function atomLink(SimpleXMLElement $entry): string {
		if (isset($entry->link) === false) {
			return '';
		}

		$href = $entry->link['href'] ?? null;
		if ($href === null) {
			return '';
		}

		return (string)$href;
	}//end atomLink()


	/**
	 * Convert a single RSS `<item>` into the canonical item shape.
	 *
	 * @param SimpleXMLElement $item The RSS item node.
	 * @param FeedSource $source The feed URL and display name.
	 *
	 * @return array<string, mixed> Canonical item.
	 */
	private function normaliseRssItem(SimpleXMLElement $item, FeedSource $source): array {
		return $this->canonicalItem(
			fields: [
				'guid' => self::childText(node: $item, names: ['guid']),
				'title' => self::childText(node: $item, names: ['title']),
				'summary' => self::childText(node: $item, names: ['description']),
				'link' => self::childText(node: $item, names: ['link']),
				'pubDate' => self::childText(node: $item, names: ['pubDate']),
				'thumbnailUrl' => self::rssThumbnail(item: $item),
			],
			source: $source
		);
	}//end normaliseRssItem()


	/**
	 * The URL of an RSS item's image enclosure (an enclosure without a
	 * type counts as an image), or null without one.
	 *
	 * @param SimpleXMLElement $item The RSS item node.
	 *
	 * @return string|null
	 */
	private static function rssThumbnail(SimpleXMLElement $item): ?string {
		if (isset($item->enclosure) === false) {
			return null;
		}

		$url = $item->enclosure['url'] ?? null;
		$type = $item->enclosure['type'] ?? null;
		if ($url !== null && self::isImageEnclosureType(type: $type) === true) {
			return (string)$url;
		}

		return null;
	}//end rssThumbnail()


	/**
	 * Whether an enclosure type marks an image; a missing type counts as one.
	 *
	 * @param SimpleXMLElement|null $type The enclosure's `type` attribute.
	 *
	 * @return boolean
	 */
	private static function isImageEnclosureType(?SimpleXMLElement $type): bool {
		return $type === null || str_starts_with(haystack: (string)$type, needle: 'image/') === true;
	}//end isImageEnclosureType()


	/**
	 * Complete the fields read from one feed entry into the canonical item
	 * shape: a synthetic `sha1(title|pubDate|sourceUrl)` guid when the
	 * entry has none, the sanitised summary and the feed source.
	 *
	 * @param array<string, string|null> $fields Fields read from the entry: guid, title, summary, link,
	 *                                           pubDate (strings) and thumbnailUrl (string or null).
	 * @param FeedSource $source The feed URL and display name.
	 *
	 * @return array<string, mixed> Canonical item.
	 */
	private function canonicalItem(array $fields, FeedSource $source): array {
		$fields['guid'] = self::guidOf(fields: $fields, source: $source);
		$fields['summary'] = $this->sanitiser->sanitise(html: $fields['summary']);

		return $source->item(fields: $fields);
	}//end canonicalItem()


	/**
	 * The entry's own guid, or `sha1(title|pubDate|sourceUrl)` when empty.
	 *
	 * @param array{guid: string, title: string, pubDate: string} $fields Fields read from the entry.
	 * @param FeedSource $source The feed URL and display name.
	 *
	 * @return string
	 */
	private static function guidOf(array $fields, FeedSource $source): string {
		if ($fields['guid'] !== '') {
			return $fields['guid'];
		}

		return sha1(string: $fields['title'] . '|' . $fields['pubDate'] . '|' . $source->url);
	}//end guidOf()

}//end class
