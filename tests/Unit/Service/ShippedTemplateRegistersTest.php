<?php

/**
 * ShippedTemplateRegistersTest
 *
 * Unit tests for ShippedTemplateRegisters: finding the register slugs a
 * shipped template's widgets read from.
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

use OCA\LaunchPad\Service\ShippedTemplateRegisters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\LaunchPad\Service\ShippedTemplateRegisters::class)]
class ShippedTemplateRegistersTest extends TestCase
{
    public function testAnObjectListReadsItsOwnRegister(): void
    {
        $widgets = [['widgetId' => 'object-list', 'content' => ['register' => 'cases']]];

        $this->assertSame(['cases'], (new ShippedTemplateRegisters())->find(widgets: $widgets));
    }

    public function testSourceWidgetsReadTheRegisterOfTheirSource(): void
    {
        $widgets = [
            ['widgetId' => 'stat', 'content' => ['source' => ['register' => 'a']]],
            ['widgetId' => 'object-table', 'content' => ['source' => ['register' => 'b']]],
            ['widgetId' => 'gauge', 'content' => ['source' => ['register' => 'c']]],
            ['widgetId' => 'news', 'content' => ['source' => ['register' => 'ignored']]],
        ];

        $this->assertSame(['a', 'b', 'c'], (new ShippedTemplateRegisters())->find(widgets: $widgets));
    }

    public function testSegmentsAndChartSourcesAreIncludedAndDeduplicated(): void
    {
        $widgets = [
            ['widgetId' => 'stat', 'content' => ['source' => ['register' => 'a'], 'segments' => [['source' => ['register' => 'b']]]]],
            ['widgetId' => 'chart', 'content' => ['dataSource' => ['register' => 'a', 'bucket' => ['sources' => [['register' => 'c'], ['register' => 'b']]]]]],
        ];

        $this->assertSame(['a', 'b', 'c'], (new ShippedTemplateRegisters())->find(widgets: $widgets));
    }

    public function testMalformedWidgetsAndEmptyRegistersAreSkipped(): void
    {
        $widgets = ['text', ['widgetId' => 'object-list', 'content' => []], ['widgetId' => 'chart']];

        $this->assertSame([], (new ShippedTemplateRegisters())->find(widgets: $widgets));
    }
}
