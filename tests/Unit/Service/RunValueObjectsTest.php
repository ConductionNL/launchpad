<?php

/**
 * RunValueObjectsTest
 *
 * The small run and query value objects hand their constructor arguments
 * to the services unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\BulkDeleteRun;
use OCA\LaunchPad\Service\BulkMoveRun;
use OCA\LaunchPad\Service\BulkReindexRun;
use OCA\LaunchPad\Service\PublicationWindow;
use OCA\LaunchPad\Service\PublicShareVisit;
use OCA\LaunchPad\Service\WeatherQuery;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the run and query value objects.
 *
 * @covers \OCA\LaunchPad\Service\BulkDeleteRun
 * @covers \OCA\LaunchPad\Service\BulkMoveRun
 * @covers \OCA\LaunchPad\Service\BulkReindexRun
 * @covers \OCA\LaunchPad\Service\PublicationWindow
 * @covers \OCA\LaunchPad\Service\PublicShareVisit
 * @covers \OCA\LaunchPad\Service\WeatherQuery
 */
final class RunValueObjectsTest extends TestCase
{
    public function testWeatherQueryKeepsItsArguments(): void
    {
        $query = new WeatherQuery('Utrecht', 'metric', 'nl');
        self::assertSame('Utrecht', $query->location);
        self::assertSame('metric', $query->units);
        self::assertSame('nl', $query->language);
    }

    public function testWeatherQueryIsReadonly(): void
    {
        $query = new WeatherQuery('Utrecht', 'metric', 'nl');
        $this->expectException(\Error::class);
        $query->location = 'Delft';
    }

    public function testPublicationWindowAllowsOpenEnds(): void
    {
        $open = new PublicationWindow(null, null);
        self::assertNull($open->publishAt);
        self::assertNull($open->unpublishAt);

        $window = new PublicationWindow('2026-12-01T00:00:00Z', '2026-12-31T00:00:00Z');
        self::assertSame('2026-12-01T00:00:00Z', $window->publishAt);
        self::assertSame('2026-12-31T00:00:00Z', $window->unpublishAt);
    }

    public function testPublicShareVisitKeepsTokenAndAddress(): void
    {
        $visit = new PublicShareVisit('abc123', '203.0.113.7');
        self::assertSame('abc123', $visit->token);
        self::assertSame('203.0.113.7', $visit->ipAddress);
    }

    public function testBulkRunsHoldMutableFlags(): void
    {
        $delete = new BulkDeleteRun();
        $delete->userId = 'alice';
        $delete->dryRun = true;
        $delete->cascade = false;
        self::assertSame('alice', $delete->userId);
        self::assertTrue($delete->dryRun);
        self::assertFalse($delete->cascade);

        $move = new BulkMoveRun();
        $move->parentUuid = null;
        $move->now = '2026-12-23T12:00:00Z';
        $move->dryRun = false;
        self::assertNull($move->parentUuid);
        self::assertSame('2026-12-23T12:00:00Z', $move->now);
        self::assertFalse($move->dryRun);

        $reindex = new BulkReindexRun();
        $reindex->now = '2026-12-23T12:00:00Z';
        $reindex->dryRun = true;
        self::assertSame('2026-12-23T12:00:00Z', $reindex->now);
        self::assertTrue($reindex->dryRun);
    }
}
