<?php

/**
 * StoreRegistryBannerTest
 *
 * Unit tests for StoreRegistryBanner: turning a registry URL and name into
 * the banner entry, or null for a URL without a host.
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

use OCA\LaunchPad\Service\StoreRegistryBanner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\LaunchPad\Service\StoreRegistryBanner::class)]
class StoreRegistryBannerTest extends TestCase
{
    public function testAFullUrlKeepsSchemePortAndPathButDropsQueryAndFragment(): void
    {
        $banner = (new StoreRegistryBanner())->from(url: ' http://store.example:8080/apps/list?x=1#top ', name: ' My store ');

        $this->assertSame(['name' => 'My store', 'url' => 'http://store.example:8080/apps/list'], $banner);
    }

    public function testAMissingSchemeDefaultsToHttps(): void
    {
        $banner = (new StoreRegistryBanner())->from(url: '//store.example/path', name: 'Store');

        $this->assertSame('https://store.example/path', $banner['url']);
    }

    public function testABlankNameFallsBackToTheHost(): void
    {
        $banner = (new StoreRegistryBanner())->from(url: 'https://store.example', name: '   ');

        $this->assertSame(['name' => 'store.example', 'url' => 'https://store.example'], $banner);
    }

    public function testAUrlWithoutAHostGivesNull(): void
    {
        $this->assertNull((new StoreRegistryBanner())->from(url: 'not a url', name: 'x'));
        $this->assertNull((new StoreRegistryBanner())->from(url: '', name: 'x'));
    }
}
