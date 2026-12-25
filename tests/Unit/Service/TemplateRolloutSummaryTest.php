<?php

/**
 * TemplateRolloutSummaryTest
 *
 * Unit tests for TemplateRolloutSummary: the gained / lost / changed-by-owner
 * counts shown before a template change is rolled out to its copies.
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\TemplateRolloutSummary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 * @uses \OCA\LaunchPad\Service\PlacementLayout
 */
#[CoversClass(\OCA\LaunchPad\Service\TemplateRolloutSummary::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementLayout::class)]
class TemplateRolloutSummaryTest extends TestCase
{
    private TemplateRolloutSummary $summary;

    protected function setUp(): void
    {
        $this->summary = new TemplateRolloutSummary();
    }

    private function placement(int $id, ?int $origin=null, string $title='', string $widget='w', ?string $synced=null, int $x=0): WidgetPlacement
    {
        $placement = new WidgetPlacement();
        $placement->setId($id);
        $placement->setTemplatePlacementId($origin);
        $placement->setTileTitle($title === '' ? null : $title);
        $placement->setWidgetId($widget);
        $placement->setGridX($x);
        $placement->setGridY(0);
        $placement->setGridWidth(2);
        $placement->setGridHeight(2);
        $placement->setSyncedLayout($synced);
        return $placement;
    }

    public function testNoCopiesYieldsAnEmptySummary(): void
    {
        $result = $this->summary->summarize(templatePlacements: [$this->placement(1)], copies: []);

        $this->assertSame(['gained' => [], 'lost' => [], 'changedByOwnerCount' => 0], $result);
    }

    public function testATemplatePlacementNoCopyHoldsIsGained(): void
    {
        $templates = [$this->placement(1, title: 'News'), $this->placement(2, title: 'Files')];
        $copies    = [[$this->placement(10, origin: 1)]];

        $result = $this->summary->summarize(templatePlacements: $templates, copies: $copies);

        $this->assertSame(['Files'], $result['gained']);
        $this->assertSame([], $result['lost']);
    }

    public function testACopyPlacementTheTemplateNoLongerHasIsLostOnce(): void
    {
        $templates = [$this->placement(1, title: 'News')];
        $copies    = [
            [$this->placement(10, origin: 1), $this->placement(11, origin: 9, title: 'Old tile')],
            [$this->placement(20, origin: 1), $this->placement(21, origin: 9, title: 'Old tile')],
        ];

        $result = $this->summary->summarize(templatePlacements: $templates, copies: $copies);

        $this->assertSame(['Old tile'], $result['lost']);
        $this->assertSame([], $result['gained']);
    }

    public function testOwnerChangesAreCounted(): void
    {
        $templates = [$this->placement(1, title: 'News')];
        $moved     = $this->placement(10, origin: 1, synced: '0,0,2,2', x: 3);
        $ownAdded  = [$this->placement(20, origin: 1), $this->placement(21)];
        $untouched = [$this->placement(30, origin: 1, synced: '0,0,2,2')];

        $result = $this->summary->summarize(templatePlacements: $templates, copies: [[$moved], $ownAdded, $untouched]);

        $this->assertSame(2, $result['changedByOwnerCount']);
    }

    public function testACopyThatDeletedATemplatePlacementCountsAsChanged(): void
    {
        $templates = [$this->placement(1, title: 'News'), $this->placement(2, title: 'Files')];
        $copies    = [
            [$this->placement(10, origin: 1), $this->placement(11, origin: 2)],
            [$this->placement(20, origin: 1)],
        ];

        $result = $this->summary->summarize(templatePlacements: $templates, copies: $copies);

        $this->assertSame(1, $result['changedByOwnerCount']);
    }

    public function testNamePrefersCustomTitleThenTileTitleThenWidgetId(): void
    {
        $custom = $this->placement(1, title: 'Tile', widget: 'files');
        $custom->setCustomTitle('Custom');
        $tile   = $this->placement(2, title: 'Tile', widget: 'files');
        $plain  = $this->placement(3, widget: 'calendar');
        $blank  = $this->placement(4, title: '  ', widget: 'talk');

        $result = $this->summary->summarize(
            templatePlacements: [$custom, $tile, $plain, $blank],
            copies: [[$this->placement(10, origin: 99)]]
        );

        $this->assertSame(['Custom', 'Tile', 'calendar', 'talk'], $result['gained']);
    }
}
