<?php

/**
 * ShippedTemplateArchiveTest
 *
 * Unit tests for ShippedTemplateArchive: the one-dashboard zip a shipped template is imported from.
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

use OCA\LaunchPad\Service\ShippedTemplateArchive;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 */
#[CoversClass(\OCA\LaunchPad\Service\ShippedTemplateArchive::class)]
class ShippedTemplateArchiveTest extends TestCase
{
    public function testItWritesAManifestAndTheDashboardUnderItsUuid(): void
    {
        $dashboard = ['uuid' => 'abc-123', 'name' => 'Café / start', 'widgets' => []];
        $path      = (new ShippedTemplateArchive())->write(dashboard: $dashboard);

        try {
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path) === true);
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
            $stored   = (string) $zip->getFromName('dashboards/abc-123.json');
            $zip->close();
        } finally {
            unlink($path);
        }

        $this->assertSame(['schemaVersion' => 1, 'scope' => 'dashboard', 'dashboardCount' => 1], $manifest);
        $this->assertSame($dashboard, json_decode($stored, true));
        $this->assertStringContainsString('Café / start', $stored);
    }
}
