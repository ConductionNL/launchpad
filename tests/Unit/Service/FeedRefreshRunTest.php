<?php

/**
 * FeedRefreshRunTest
 *
 * Unit tests for FeedRefreshRun: the per-refresh context of a feed fetch.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\FeedCache;
use OCA\LaunchPad\Db\FeedCacheMapper;
use OCA\LaunchPad\Service\FeedRefreshRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @uses \OCA\LaunchPad\Db\FeedCache
 */
#[CoversClass(\OCA\LaunchPad\Service\FeedRefreshRun::class)]
#[UsesClass(\OCA\LaunchPad\Db\FeedCache::class)]
class FeedRefreshRunTest extends TestCase
{
    private function startRun(FeedCache $row): FeedRefreshRun
    {
        $mapper = $this->createMock(FeedCacheMapper::class);
        $mapper->expects($this->once())->method('upsertUrl')->with(feedUrl: 'https://feed.example/rss')->willReturn($row);

        return new FeedRefreshRun(mapper: $mapper, feedUrl: 'https://feed.example/rss');
    }

    public function testItClaimsTheRowForTheUrlAndStampsTheStart(): void
    {
        $row = new FeedCache();
        $run = $this->startRun($row);

        $this->assertSame('https://feed.example/rss', $run->feedUrl);
        $this->assertSame($row, $run->row);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $run->now);
    }

    public function testResultCarriesStatusCountAndANonNegativeDuration(): void
    {
        $result = $this->startRun(new FeedCache())->result(status: 'ok', itemCount: 7);

        $this->assertSame('ok', $result['status']);
        $this->assertSame(7, $result['itemCount']);
        $this->assertGreaterThanOrEqual(0, $result['durationMs']);
    }

    public function testStampFetchedWritesTheRunTimeOnTheRow(): void
    {
        $row = new FeedCache();
        $run = $this->startRun($row);

        $run->stampFetched();

        $this->assertSame($run->now, $row->getLastFetchedAt());
    }

    public function testCachedItemCountCountsTheDecodedItems(): void
    {
        $row = new FeedCache();
        $row->setItemsJson(json_encode([['title' => 'a'], ['title' => 'b']]));

        $this->assertSame(2, $this->startRun($row)->cachedItemCount());
    }
}
