<?php

/**
 * NewsItemDateOrderTest
 *
 * Ordering News widget items newest first.
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\NewsItemDateOrder;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NewsItemDateOrder.
 */
class NewsItemDateOrderTest extends TestCase {

	/**
	 * Newer dates come first; items without a readable date go last.
	 *
	 * @return void
	 */
	public function testNewestFirstUndatedLast(): void {
		$items = [
			['id' => 'old', 'pubDate' => '2026-01-01'],
			['id' => 'none'],
			['id' => 'new', 'pubDate' => 'Mon, 01 Dec 2026 10:00:00 +0000'],
			['id' => 'bad', 'pubDate' => 'not a date'],
			['id' => 'mid', 'pubDate' => '2026-06-01T00:00:00Z'],
		];

		usort($items, (new NewsItemDateOrder())->compare(...));

		$this->assertSame(['new', 'mid', 'old'], array_slice(array_column($items, 'id'), 0, 3));
		$this->assertEqualsCanonicalizing(['none', 'bad'], array_slice(array_column($items, 'id'), 3));
	}//end testNewestFirstUndatedLast()

	/**
	 * Two undated items compare equal.
	 *
	 * @return void
	 */
	public function testTwoUndatedAreEqual(): void {
		$this->assertSame(0, (new NewsItemDateOrder())->compare(['a' => 1], ['pubDate' => 'never']));
	}//end testTwoUndatedAreEqual()
}//end class
