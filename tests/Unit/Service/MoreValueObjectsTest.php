<?php

/**
 * MoreValueObjectsTest
 *
 * The remaining dependency-free carrier objects hand their constructor
 * arguments to the services unchanged and start their tallies empty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Controller\GroupDashboardTarget;
use OCA\LaunchPad\Service\ShowcaseInstallOptions;
use OCA\LaunchPad\Service\TemplateResyncTally;
use OCA\LaunchPad\Service\WeatherProviderCall;
use OCA\LaunchPad\Service\WeatherQuery;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the carrier value objects without a Db or file dependency.
 *
 * @covers \OCA\LaunchPad\Controller\GroupDashboardTarget
 * @covers \OCA\LaunchPad\Service\ShowcaseInstallOptions
 * @covers \OCA\LaunchPad\Service\TemplateResyncTally
 * @covers \OCA\LaunchPad\Service\WeatherProviderCall
 * @uses \OCA\LaunchPad\Service\WeatherQuery
 */
final class MoreValueObjectsTest extends TestCase
{
    public function testShowcaseInstallOptionsKeepsItsArguments(): void
    {
        $options = new ShowcaseInstallOptions('nl', true);
        self::assertSame('nl', $options->lang);
        self::assertTrue($options->force);
    }

    public function testGroupDashboardTargetKeepsItsArguments(): void
    {
        $target = new GroupDashboardTarget('staff', 'uuid-1');
        self::assertSame('staff', $target->groupId);
        self::assertSame('uuid-1', $target->uuid);
    }

    public function testWeatherProviderCallKeepsUrlAndQuery(): void
    {
        $query = new WeatherQuery('Utrecht', 'metric', 'nl');
        $call = new WeatherProviderCall('https://example.test/w', $query);
        self::assertSame('https://example.test/w', $call->url);
        self::assertSame($query, $call->query);
    }

    public function testTemplateResyncTallyStartsEmptyWithDefaults(): void
    {
        $tally = new TemplateResyncTally([['id' => 1]], 'merge');
        self::assertSame([['id' => 1]], $tally->templatePlacements);
        self::assertSame('merge', $tally->strategy);
        self::assertSame('', $tally->templateName);
        self::assertFalse($tally->publishCopies);
        self::assertSame('', $tally->publisherId);
        self::assertSame([], $tally->reports);
        self::assertSame([], $tally->affected);
    }

    public function testTemplateResyncTallyKeepsPublishArguments(): void
    {
        $tally = new TemplateResyncTally([], 'replace', 'Welcome', true, 'admin');
        self::assertSame('Welcome', $tally->templateName);
        self::assertTrue($tally->publishCopies);
        self::assertSame('admin', $tally->publisherId);
    }
}
