<?php

/**
 * Unit tests for the template re-sync diff: which of a copy's placements are
 * added, updated, removed or left alone, per strategy.
 *
 * @category Test
 * @package  Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\FreeSpotFinder;
use OCA\LaunchPad\Service\PlacementLayout;
use OCA\LaunchPad\Service\ResyncDiffer;
use OCA\LaunchPad\Service\TemplateResyncService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ResyncDiffer::class)]
#[UsesClass(PlacementLayout::class)]
#[UsesClass(FreeSpotFinder::class)]
#[UsesClass(WidgetPlacement::class)]
class ResyncDifferTest extends TestCase {
	private function placement(int $id, string $widgetId, int $x = 0, int $y = 0, ?int $origin = null, int $compulsory = 0): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setWidgetId($widgetId);
		$placement->setGridX($x);
		$placement->setGridY($y);
		$placement->setGridWidth(4);
		$placement->setGridHeight(2);
		$placement->setIsCompulsory($compulsory);
		$placement->setTemplatePlacementId($origin);
		return $placement;
	}

	private function differ(string $strategy, int $columns = 12): ResyncDiffer {
		return (new ResyncDiffer())->bound($strategy, $columns);
	}

	public function testAnUnchangedMatchedPlacementIsPreserved(): void {
		$template = $this->placement(1, 'files');
		$copy     = $this->placement(10, 'files', origin: 1);

		$diff = $this->differ(TemplateResyncService::STRATEGY_OVERWRITE)->diff([$template], [$copy]);

		$this->assertSame([$copy], $diff['toPreserve']);
		$this->assertSame([], $diff['toUpdate']);
		$this->assertSame([], $diff['toAdd']);
		$this->assertFalse((new ResyncDiffer())->hasChanges($diff));
	}

	public function testAChangedTemplateFieldGoesToUpdate(): void {
		$template = $this->placement(1, 'files', x: 4);
		$copy     = $this->placement(10, 'files', origin: 1);

		$diff = $this->differ(TemplateResyncService::STRATEGY_OVERWRITE)->diff([$template], [$copy]);

		$this->assertCount(1, $diff['toUpdate']);
		$this->assertSame($copy, $diff['toUpdate'][0]['copy']);
		$this->assertSame($template, $diff['toUpdate'][0]['template']);
		$this->assertFalse($diff['toUpdate'][0]['keepLayout']);
		$this->assertTrue((new ResyncDiffer())->hasChanges($diff));
	}

	public function testATemplatePlacementWithNoCopyIsAdded(): void {
		$template = $this->placement(1, 'files');

		$diff = $this->differ(TemplateResyncService::STRATEGY_MERGE)->diff([$template], []);

		$this->assertSame([$template], $diff['toAdd']);
		$this->assertSame([], $diff['addSpots']);
	}

	public function testAPlacementWhoseTemplateWasDeletedIsRemovedUnderMergeAndOverwrite(): void {
		$copy = $this->placement(10, 'files', origin: 99);

		foreach ([TemplateResyncService::STRATEGY_MERGE, TemplateResyncService::STRATEGY_OVERWRITE] as $strategy) {
			$diff = $this->differ($strategy)->diff([], [$copy]);
			$this->assertSame([$copy], $diff['toRemove'], $strategy);
			$this->assertTrue((new ResyncDiffer())->hasChanges($diff));
		}
	}

	public function testAddOnlyKeepsAPlacementWhoseTemplateWasDeleted(): void {
		$copy = $this->placement(10, 'files', origin: 99);

		$diff = $this->differ(TemplateResyncService::STRATEGY_ADD_ONLY)->diff([], [$copy]);

		$this->assertSame([$copy], $diff['toPreserve']);
		$this->assertSame([], $diff['toRemove']);
	}

	public function testAUserAddedPlacementIsRemovedOnOverwriteAndKeptOtherwise(): void {
		$copy = $this->placement(10, 'mine');

		$overwrite = $this->differ(TemplateResyncService::STRATEGY_OVERWRITE)->diff([], [$copy]);
		$merge     = $this->differ(TemplateResyncService::STRATEGY_MERGE)->diff([], [$copy]);

		$this->assertSame([$copy], $overwrite['toRemove']);
		$this->assertSame([$copy], $merge['toPreserve']);
		$this->assertSame([], $merge['toRemove']);
	}

	public function testAddOnlyNeverUpdatesANonCompulsoryPlacement(): void {
		$template = $this->placement(1, 'files', x: 4);
		$copy     = $this->placement(10, 'files', origin: 1);

		$diff = $this->differ(TemplateResyncService::STRATEGY_ADD_ONLY)->diff([$template], [$copy]);

		$this->assertSame([], $diff['toUpdate']);
		$this->assertSame([$copy], $diff['toPreserve']);
	}

	public function testAddOnlyStillAlignsACompulsoryPlacement(): void {
		$template = $this->placement(1, 'files', x: 4, compulsory: 1);
		$copy     = $this->placement(10, 'files', origin: 1);

		$diff = $this->differ(TemplateResyncService::STRATEGY_ADD_ONLY)->diff([$template], [$copy]);

		$this->assertCount(1, $diff['toUpdate']);
	}

	public function testAddOnlyPlacesAnAdditionOnAFreeSpot(): void {
		$template = $this->placement(1, 'files');
		$copy     = $this->placement(10, 'other');

		$diff = $this->differ(TemplateResyncService::STRATEGY_ADD_ONLY)->diff([$template], [$copy]);

		$this->assertSame([$template], $diff['toAdd']);
		$this->assertArrayHasKey(0, $diff['addSpots']);
		$spot = $diff['addSpots'][0];
		$this->assertSame(4, $spot['gridWidth']);
		$this->assertSame(2, $spot['gridHeight']);
		$overlaps = $spot['gridX'] < 4 && $spot['gridY'] < 2;
		$this->assertFalse($overlaps, 'the added widget must not sit on the existing one');
	}

	public function testMergeKeepsTheLayoutAnOwnerChangedButTakesOtherFields(): void {
		$template = $this->placement(1, 'files');
		$template->setCustomTitle('New title');
		$copy = $this->placement(10, 'files', origin: 1);
		$copy->setSyncedLayout((new PlacementLayout())->layoutOf($copy));
		$copy->setGridX(8);

		$diff = $this->differ(TemplateResyncService::STRATEGY_MERGE)->diff([$template], [$copy]);

		$this->assertCount(1, $diff['toUpdate']);
		$this->assertTrue($diff['toUpdate'][0]['keepLayout']);
	}

	public function testMergeIgnoresAnOwnerMoveWhenNothingElseDiffers(): void {
		$template = $this->placement(1, 'files');
		$copy     = $this->placement(10, 'files', origin: 1);
		$copy->setSyncedLayout((new PlacementLayout())->layoutOf($copy));
		$copy->setGridX(8);

		$diff = $this->differ(TemplateResyncService::STRATEGY_MERGE)->diff([$template], [$copy]);

		$this->assertSame([], $diff['toUpdate']);
		$this->assertSame([$copy], $diff['toPreserve']);
	}

	public function testMergeResetsTheLayoutOfACompulsoryWidgetTheOwnerMoved(): void {
		$template = $this->placement(1, 'files', compulsory: 1);
		$copy     = $this->placement(10, 'files', origin: 1);
		$copy->setSyncedLayout((new PlacementLayout())->layoutOf($copy));
		$copy->setGridX(8);

		$diff = $this->differ(TemplateResyncService::STRATEGY_MERGE)->diff([$template], [$copy]);

		$this->assertCount(1, $diff['toUpdate']);
		$this->assertFalse($diff['toUpdate'][0]['keepLayout']);
	}

	public function testTheCopysTitleWidgetIsNeverRemovedAndTheTemplatesIsNotDoubled(): void {
		$templateTitle = $this->placement(1, 'title');
		$copyTitle     = $this->placement(10, 'title');

		$diff = $this->differ(TemplateResyncService::STRATEGY_OVERWRITE)->diff([$templateTitle], [$copyTitle]);

		$this->assertSame([$copyTitle], $diff['toPreserve']);
		$this->assertSame([], $diff['toRemove']);
		$this->assertSame([], $diff['toAdd']);
	}

	public function testAnUnknownStrategyDiffsAsMerge(): void {
		$copy = $this->placement(10, 'mine');

		$diff = $this->differ('nonsense')->diff([], [$copy]);

		$this->assertSame([$copy], $diff['toPreserve']);
	}

	public function testBoundLeavesTheOriginalDifferAlone(): void {
		$original = new ResyncDiffer();
		$copy     = $this->placement(10, 'mine');

		$original->bound(TemplateResyncService::STRATEGY_OVERWRITE, 12);

		$this->assertSame([$copy], $original->diff([], [$copy])['toPreserve']);
	}
}
