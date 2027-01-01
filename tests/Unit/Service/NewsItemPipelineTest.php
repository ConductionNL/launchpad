<?php

/**
 * NewsItemPipelineTest
 *
 * De-duplicating, ordering and sanitising News widget items.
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

use OCA\LaunchPad\Service\NewsItemPipeline;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(NewsItemPipeline::class)]
class NewsItemPipelineTest extends TestCase {

	private NewsItemPipeline $pipeline;

	protected function setUp(): void {
		$this->pipeline = new NewsItemPipeline(logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	public function testDeduplicateKeepsTheFirstItemPerGuidAndAllItemsWithoutOne(): void {
		$items = [
			['guid' => 'a', 'title' => 'first'],
			['guid' => 'a', 'title' => 'second'],
			['title' => 'no guid 1'],
			['title' => 'no guid 2'],
			['guid' => 'b', 'title' => 'third'],
		];

		$out = $this->pipeline->deduplicate(items: $items);

		$this->assertSame(
			expected: ['first', 'no guid 1', 'no guid 2', 'third'],
			actual: array_column(array: $out, column_key: 'title')
		);
	}//end testDeduplicateKeepsTheFirstItemPerGuidAndAllItemsWithoutOne()

	public function testSortByDateOrdersNewestFirstAndLeavesTheInputAlone(): void {
		$items = [
			['title' => 'old', 'pubDate' => '2026-01-01T10:00:00+00:00'],
			['title' => 'new', 'pubDate' => '2026-03-01T10:00:00+00:00'],
		];

		$out = $this->pipeline->sortByDate(items: $items);

		$this->assertSame(expected: ['new', 'old'], actual: array_column(array: $out, column_key: 'title'));
		$this->assertSame(expected: 'old', actual: $items[0]['title']);
	}//end testSortByDateOrdersNewestFirstAndLeavesTheInputAlone()

	public function testSanitiseRemovesScriptButKeepsText(): void {
		$out = $this->pipeline->sanitise(html: '<p>Hello</p><script>alert(1)</script>');

		$this->assertStringNotContainsString(needle: '<script', haystack: $out);
		$this->assertStringContainsString(needle: 'Hello', haystack: $out);
	}//end testSanitiseRemovesScriptButKeepsText()

	public function testParseReadsAnRssItem(): void {
		$rss = '<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><item><title>One</title>'
			. '<link>https://a.example.com/1</link><guid>g1</guid><pubDate>Mon, 01 Jan 2026 10:00:00 +0000</pubDate>'
			. '<description>Body</description></item></channel></rss>';

		$items = $this->pipeline->parse(feedContent: $rss, sourceUrl: 'https://a.example.com/rss', sourceTitle: 'A');

		$this->assertCount(expectedCount: 1, haystack: $items);
		$this->assertSame(expected: 'One', actual: $items[0]['title']);
	}//end testParseReadsAnRssItem()
}//end class
