<?php

/**
 * NewsFeedParserTest
 *
 * Parsing RSS and Atom feeds into News widget items.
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

use OCA\LaunchPad\Service\NewsFeedParser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for NewsFeedParser.
 */
class NewsFeedParserTest extends TestCase {

	/**
	 * An RSS item carries its title, link, date, sanitised summary, the
	 * channel title and an enclosure thumbnail.
	 *
	 * @return void
	 */
	public function testRssItem(): void {
		$items = (new NewsFeedParser($this->createStub(LoggerInterface::class)))->parse(
			'<rss><channel><title>Chan</title><item><title>T</title><link>https://s.test/t</link><guid>g-1</guid>'
				. '<pubDate>Mon, 01 Dec 2026 10:00:00 +0000</pubDate><description>&lt;p&gt;Hi&lt;/p&gt;&lt;script&gt;x&lt;/script&gt;</description>'
				. '<enclosure url="https://img.test/a.png" type="image/png"/></item></channel></rss>',
			'https://s.test/rss',
			'fallback'
		);

		$this->assertCount(1, $items);
		$this->assertSame('T', $items[0]['title']);
		$this->assertSame('https://s.test/t', $items[0]['link']);
		$this->assertSame('Chan', $items[0]['sourceTitle']);
		$this->assertSame('https://img.test/a.png', $items[0]['thumbnailUrl']);
		$this->assertStringContainsString('<p>Hi</p>', $items[0]['summary']);
		$this->assertStringNotContainsString('script', $items[0]['summary']);
	}//end testRssItem()

	/**
	 * An Atom entry takes its alternate link and the fallback source title
	 * when the feed has none.
	 *
	 * @return void
	 */
	public function testAtomEntry(): void {
		$items = (new NewsFeedParser($this->createStub(LoggerInterface::class)))->parse(
			'<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>A</title><link rel="alternate" href="https://s.test/a"/>'
				. '<published>2026-12-01T10:00:00Z</published><summary>s</summary></entry></feed>',
			'https://s.test/atom',
			'fallback'
		);

		$this->assertCount(1, $items);
		$this->assertSame('A', $items[0]['title']);
		$this->assertSame('https://s.test/a', $items[0]['link']);
		$this->assertSame('fallback', $items[0]['sourceTitle']);
	}//end testAtomEntry()

	/**
	 * A body that is not a feed gives no items.
	 *
	 * @return void
	 */
	public function testNotAFeedGivesNoItems(): void {
		$parser = new NewsFeedParser($this->createStub(LoggerInterface::class));

		$this->assertSame([], $parser->parse('not xml at all', 'https://s.test/', 'x'));
		$this->assertSame([], $parser->parse('<html><body/></html>', 'https://s.test/', 'x'));
	}//end testNotAFeedGivesNoItems()
}//end class
