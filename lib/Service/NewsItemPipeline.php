<?php

/**
 * NewsItemPipeline
 *
 * Turns a feed body into news items and tidies them: parse RSS or Atom,
 * drop duplicates by guid, order by date, sanitise a summary. Split out of
 * NewsWidgetService, which keeps fetching and the allow-list.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Psr\Log\LoggerInterface;

/**
 * Parses, de-duplicates, orders and sanitises news items.
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsItemPipeline {

	/**
	 * Parses RSS and Atom feeds into items (REQ-NEWS-003).
	 *
	 * @var NewsFeedParser|null Built on first use.
	 */
	private ?NewsFeedParser $feedParser = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger PSR logger for the feed parser.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Parse an RSS 2.0 or Atom 1.0 feed body into normalised items.
	 *
	 * @param string $feedContent Raw feed body.
	 * @param string $sourceUrl Feed URL.
	 * @param string $sourceTitle Title to show for the feed.
	 *
	 * @return array<int, array<string, mixed>> The items.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function parse(string $feedContent, string $sourceUrl, string $sourceTitle): array {
		$this->feedParser ??= new NewsFeedParser(logger: $this->logger);
		return $this->feedParser->parse(feedContent: $feedContent, sourceUrl: $sourceUrl, sourceTitle: $sourceTitle);
	}//end parse()

	/**
	 * Deduplicate parsed items by `guid`, keeping the first occurrence
	 * (REQ-NEWS-003).
	 *
	 * @param array<int, array<string, mixed>> $items Items to dedupe.
	 *
	 * @return array<int, array<string, mixed>> Deduped items.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function deduplicate(array $items): array {
		$seen = [];
		$out = [];
		foreach ($items as $item) {
			// Items missing a guid bypass the dedupe map but still flow
			// through so we don't lose them; the synthetic guid in
			// normaliseRssItem / normaliseAtomEntry ensures this path is
			// rarely hit.
			$guid = self::itemGuid(item: $item);
			if ($guid !== '' && isset($seen[$guid]) === true) {
				continue;
			}

			if ($guid !== '') {
				$seen[$guid] = true;
			}

			$out[] = $item;
		}

		return $out;
	}//end deduplicate()

	/**
	 * An item's guid as a string, or '' when it has none.
	 *
	 * @param array<string, mixed> $item Item.
	 *
	 * @return string
	 */
	private static function itemGuid(array $item): string {
		if (isset($item['guid']) === true) {
			return (string)$item['guid'];
		}

		return '';
	}//end itemGuid()

	/**
	 * Order items newest first.
	 *
	 * @param array<int, array<string, mixed>> $items The items.
	 *
	 * @return array<int, array<string, mixed>> The items, newest first.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function sortByDate(array $items): array {
		$sortable = $items;
		usort(array: $sortable, callback: (new NewsItemDateOrder())->compare(...));

		return $sortable;
	}//end sortByDate()

	/**
	 * Strip a summary down to the safe subset of HTML.
	 *
	 * @param string $html Raw summary HTML.
	 *
	 * @return string The sanitised HTML.
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function sanitise(string $html): string {
		return (new NewsSummarySanitiser())->sanitise(html: $html);
	}//end sanitise()
}//end class
