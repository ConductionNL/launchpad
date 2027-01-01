<?php

/**
 * Unit tests for the dashboard title widget: one per dashboard, added at the
 * top with everything else moved down, never removed, hidden or doubled.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Exception\TitleWidgetException;
use OCA\LaunchPad\Service\PlacementService;
use OCA\LaunchPad\Service\PlacementUpdater;
use OCA\LaunchPad\Service\PlacementUpdaters;
use OCA\LaunchPad\Service\ResyncDiffer;
use OCA\LaunchPad\Service\TileUpdater;
use OCA\LaunchPad\Service\TitlePlacementService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\TitlePlacementService::class)]
#[CoversClass(\OCA\LaunchPad\Service\PlacementService::class)]
#[CoversClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementUpdater::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementUpdaters::class)]
#[UsesClass(\OCA\LaunchPad\Service\TileUpdater::class)]
#[UsesClass(\OCA\LaunchPad\Service\VideoContent::class)]
#[UsesClass(\OCA\LaunchPad\Service\FreeSpotFinder::class)]
#[CoversClass(\OCA\LaunchPad\Service\ResyncDiffer::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementLayout::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\TileLinkValidator::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementSpots::class)]
class TitlePlacementServiceTest extends TestCase {
	private WidgetPlacementMapper&MockObject $placements;
	private DashboardMapper&MockObject $dashboards;

	protected function setUp(): void {
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$dashboard = new Dashboard();
		$dashboard->setGridColumns(12);
		$this->dashboards->method('find')->willReturn($dashboard);
	}

	private static function placement(int $id, string $widgetId, int $gridY): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId(7);
		$placement->setWidgetId($widgetId);
		$placement->setGridX(0);
		$placement->setGridY($gridY);
		$placement->setGridWidth(4);
		$placement->setGridHeight(2);
		return $placement;
	}

	private function placementService(): PlacementService {
		return new PlacementService(
			placementMapper: $this->placements,
			updaters: new PlacementUpdaters(tileUpdater: new TileUpdater(), placementUpdater: new PlacementUpdater())
		);
	}

	public function testANewDashboardGetsItsTitleAtTheTopFullWidth(): void {
		$this->placements->method('findByDashboardId')->willReturn([]);
		$this->placements->expects($this->never())->method('update');
		$this->placements->expects($this->once())->method('insert')->willReturnArgument(0);

		$title = (new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7);

		$this->assertNotNull($title);
		$this->assertSame('title', $title->getWidgetId());
		$this->assertSame([0, 0, 12, 2], [$title->getGridX(), $title->getGridY(), $title->getGridWidth(), $title->getGridHeight()]);
		$this->assertSame(1, $title->getIsCompulsory());
		$this->assertSame(['subline' => 'greeting', 'greeting' => true, 'showDate' => true, 'showWeek' => true], $title->getContentArray());
	}

	public function testAShowcaseWithoutTitleMovesItsWidgetsDownByTwo(): void {
		$tiles    = self::placement(id: 1, widgetId: 'tile', gridY: 0);
		$calendar = self::placement(id: 2, widgetId: 'calendar', gridY: 4);
		$this->placements->method('findByDashboardId')->willReturn([$tiles, $calendar]);
		$this->placements->expects($this->exactly(2))->method('update')->willReturnArgument(0);
		$this->placements->expects($this->once())->method('insert')->willReturnArgument(0);

		(new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7, subline: 'description');

		$this->assertSame(2, $tiles->getGridY());
		$this->assertSame(6, $calendar->getGridY());
	}

	public function testAGroundGreetingBecomesTheTitleInPlace(): void {
		$header = self::placement(id: 1, widgetId: 'header', gridY: 0);
		$header->setContentArray(content: ['ground' => true, 'greeting' => true, 'showWeek' => true, 'title' => 'Vandaag']);
		$tiles = self::placement(id: 2, widgetId: 'tile', gridY: 2);
		$this->placements->method('findByDashboardId')->willReturn([$header, $tiles]);
		$this->placements->expects($this->once())->method('update')->willReturnArgument(0);
		$this->placements->expects($this->never())->method('insert');

		$title = (new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7);

		$this->assertSame($header, $title);
		$this->assertSame('title', $header->getWidgetId());
		$this->assertSame(['subline' => 'greeting', 'greeting' => true, 'showDate' => false, 'showWeek' => true], $header->getContentArray());
		$this->assertSame(2, $tiles->getGridY());
	}

	public function testAGroundGreetingKeepsItsEmblem(): void {
		$header = self::placement(id: 1, widgetId: 'header', gridY: 0);
		$header->setContentArray(content: ['ground' => true, 'greeting' => false, 'showDate' => true, 'showWeek' => true, 'emblem' => true]);
		$this->placements->method('findByDashboardId')->willReturn([$header]);
		$this->placements->method('update')->willReturnArgument(0);

		(new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7);

		$this->assertSame(['subline' => 'greeting', 'greeting' => false, 'showDate' => true, 'showWeek' => true, 'emblem' => true], $header->getContentArray());

		$other = self::placement(id: 2, widgetId: 'header', gridY: 0);
		$other->setContentArray(content: ['ground' => true, 'emblem' => '']);
		TitlePlacementService::convertGroundHeader(header: $other, now: '2026-12-05 10:00:00');
		$this->assertArrayNotHasKey('emblem', $other->getContentArray());
	}

	public function testAGroundGreetingKeepsItsTitleLayout(): void {
		$header = self::placement(id: 1, widgetId: 'header', gridY: 0);
		$header->setContentArray(content: ['ground' => true, 'greeting' => true, 'emblem' => true, 'blockOffset' => -16, 'textGap' => 6, 'inlineInset' => 0]);
		TitlePlacementService::convertGroundHeader(header: $header, now: '2026-12-06 04:30:00');
		$content = $header->getContentArray();
		$this->assertSame(-16, $content['blockOffset']);
		$this->assertSame(6, $content['textGap']);
		$this->assertSame(0, $content['inlineInset']);

		$other = self::placement(id: 2, widgetId: 'header', gridY: 0);
		$other->setContentArray(content: ['ground' => true, 'blockOffset' => 'x', 'textGap' => null]);
		TitlePlacementService::convertGroundHeader(header: $other, now: '2026-12-06 04:30:00');
		$this->assertArrayNotHasKey('blockOffset', $other->getContentArray());
		$this->assertArrayNotHasKey('textGap', $other->getContentArray());
	}

	public function testADashboardWithItsTitleIsLeftAlone(): void {
		$this->placements->method('findByDashboardId')->willReturn([self::placement(id: 1, widgetId: 'title', gridY: 0), self::placement(id: 2, widgetId: 'tile', gridY: 2)]);
		$this->placements->expects($this->never())->method('update');
		$this->placements->expects($this->never())->method('insert');

		$this->assertNull((new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7));
	}

	public function testADashboardOpeningWithTheTodayFirstHeroGetsNoTitle(): void {
		$this->placements->method('findByDashboardId')->willReturn([self::placement(id: 1, widgetId: 'today-first', gridY: 0), self::placement(id: 2, widgetId: 'tile', gridY: 5)]);
		$this->placements->expects($this->never())->method('update');
		$this->placements->expects($this->never())->method('insert');

		$this->assertNull((new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7));
	}

	public function testAnUnknownSublineFallsBackToGreeting(): void {
		$this->assertSame('greeting', TitlePlacementService::content(subline: 'banner')['subline']);
		$this->assertSame(
			['subline' => 'none', 'greeting' => true, 'showDate' => true, 'showWeek' => false],
			TitlePlacementService::content(subline: 'none', switches: ['showWeek' => false, 'title' => 'Vandaag'])
		);
	}

	public function testASecondTitleIsRefused(): void {
		$this->placements->method('findByDashboardId')->willReturn([self::placement(id: 1, widgetId: 'title', gridY: 0)]);
		$this->placements->expects($this->never())->method('insert');

		$this->expectException(TitleWidgetException::class);
		$this->placementService()->addWidget(dashboardId: 7, widgetId: 'title');
	}

	public function testAFirstTitleThroughTheApiIsCompulsory(): void {
		$this->placements->method('findByDashboardId')->willReturn([]);
		$this->placements->expects($this->once())->method('insert')->willReturnArgument(0);

		$title = $this->placementService()->addWidget(dashboardId: 7, widgetId: 'title', layout: ['isCompulsory' => 0]);

		$this->assertSame(1, $title->getIsCompulsory());
	}

	public function testTheTitleIsNotRemoved(): void {
		$this->placements->method('find')->willReturn(self::placement(id: 10, widgetId: 'title', gridY: 0));
		$this->placements->expects($this->never())->method('delete');

		$this->expectException(TitleWidgetException::class);
		$this->placementService()->removePlacement(placementId: 10);
	}

	public function testOtherWidgetsAreStillRemoved(): void {
		$this->placements->method('find')->willReturn(self::placement(id: 11, widgetId: 'tile', gridY: 2));
		$this->placements->expects($this->once())->method('delete');

		$this->placementService()->removePlacement(placementId: 11);
	}

	public function testTheTitleIsNotHiddenButMovesAndResizes(): void {
		$title = self::placement(id: 10, widgetId: 'title', gridY: 0);
		$title->setIsVisible(1);
		$this->placements->method('find')->willReturn($title);
		$this->placements->method('update')->willReturnArgument(0);

		$this->placementService()->updatePlacement(placementId: 10, data: ['isVisible' => 0, 'gridX' => 6, 'gridWidth' => 6]);

		$this->assertSame(1, $title->getIsVisible());
		$this->assertSame([6, 6], [$title->getGridX(), $title->getGridWidth()]);
	}

	public function testAnUpdateAppliesTheGridAndTheRuleMatchParts(): void {
		$tile = self::placement(id: 12, widgetId: 'tile', gridY: 2);
		$this->placements->method('find')->willReturn($tile);
		$this->placements->method('update')->willReturnArgument(0);

		$this->placementService()->updatePlacement(placementId: 12, data: ['gridX' => 5, 'ruleMatch' => 'all']);

		$this->assertSame(5, $tile->getGridX());
		$this->assertSame('all', $tile->getRuleMatch());
	}

	public function testOtherWidgetsAreStillHidden(): void {
		$tile = self::placement(id: 11, widgetId: 'tile', gridY: 2);
		$tile->setIsVisible(1);
		$this->placements->method('find')->willReturn($tile);
		$this->placements->method('update')->willReturnArgument(0);

		$this->placementService()->updatePlacement(placementId: 11, data: ['isVisible' => 0]);

		$this->assertSame(0, $tile->getIsVisible());
	}

	public function testAResyncNeitherRemovesNorDoublesTheTitle(): void {
		$copyTitle = self::placement(id: 20, widgetId: 'title', gridY: 0);
		$userTile  = self::placement(id: 21, widgetId: 'tile', gridY: 2);
		$templateTitle = self::placement(id: 30, widgetId: 'title', gridY: 0);

		$diff = (new ResyncDiffer())->bound(strategy: 'overwrite', columns: 12)->diff(
			templatePlacements: [$templateTitle],
			copyPlacements: [$copyTitle, $userTile]
		);

		$this->assertSame([], $diff['toAdd']);
		$this->assertSame([21], array_map(static fn (WidgetPlacement $p): int => (int) $p->getId(), $diff['toRemove']));
		$this->assertContains($copyTitle, $diff['toPreserve']);
	}
	public function testATitleOnAnUnreadableDashboardIsTwelveColumnsWide(): void {
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->dashboards->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		$this->placements->method('findByDashboardId')->willReturn([]);
		$this->placements->expects($this->once())->method('insert')->willReturnArgument(0);

		$title = (new TitlePlacementService($this->placements, $this->dashboards))->ensure(dashboardId: 7);

		$this->assertSame([0, 0, 12, 2], [$title->getGridX(), $title->getGridY(), $title->getGridWidth(), $title->getGridHeight()]);
	}
}
