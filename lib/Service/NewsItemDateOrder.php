<?php

/**
 * NewsItemDateOrder
 *
 * Orders News widget items newest first by their publication date; items
 * without a readable date go last. Split from NewsWidgetService.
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

/**
 * Newest-first order of feed items (REQ-NEWS-003).
 *
 * @spec openspec/specs/news-widget/spec.md
 */
class NewsItemDateOrder {
	/**
	 * Order two items newest first; items without a parseable pubDate
	 * sink below dated ones and keep their relative order.
	 *
	 * @param array<string, mixed> $a First item.
	 * @param array<string, mixed> $b Second item.
	 *
	 * @return integer
	 *
	 * @spec openspec/specs/news-widget/spec.md
	 */
	public function compare(array $a, array $b): int {
		$aTs = $this->timestamp(item: $a);
		$bTs = $this->timestamp(item: $b);
		if ($aTs === false && $bTs === false) {
			return 0;
		}

		if ($aTs === false) {
			return 1;
		}

		if ($bTs === false) {
			return -1;
		}

		return ($bTs <=> $aTs);
	}//end compare()


	/**
	 * Unix timestamp of an item's pubDate, or false when absent or unparseable.
	 *
	 * @param array<string, mixed> $item Item.
	 *
	 * @return integer|false
	 */
	private function timestamp(array $item): int|false {
		if (isset($item['pubDate']) === false) {
			return false;
		}

		return strtotime(datetime: (string)$item['pubDate']);
	}//end timestamp()

}//end class
