<?php

/**
 * InstalledShippedTemplateTest
 *
 * Unit tests for InstalledShippedTemplate: the installed dashboard row paired with its shipped definition.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\InstalledShippedTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @uses \OCA\LaunchPad\Db\Dashboard
 */
#[CoversClass(\OCA\LaunchPad\Service\InstalledShippedTemplate::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class InstalledShippedTemplateTest extends TestCase
{
    public function testItExposesTheTemplateIdAndTheShippedVersionAsIntegers(): void
    {
        $template = new Dashboard();
        $template->setId(42);

        $installed = new InstalledShippedTemplate(definition: ['templateVersion' => '3'], template: $template);

        $this->assertSame(42, $installed->dashboardId());
        $this->assertSame(3, $installed->version());
    }
}
