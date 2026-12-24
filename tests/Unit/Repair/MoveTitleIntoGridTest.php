<?php

/**
 * MoveTitleIntoGrid test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Repair\MoveTitleIntoGrid;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every dashboard gets its title widget on upgrade, reading as before: a
 * ground greeting becomes the title, anything else gets the title on top
 * with the rest two rows lower, once.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
 */
#[CoversClass(\OCA\LaunchPad\Repair\MoveTitleIntoGrid::class)]
#[UsesClass(\OCA\LaunchPad\Service\TitlePlacementService::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class MoveTitleIntoGridTest extends TestCase {

	/**
	 * The stored placements, by dashboard id.
	 *
	 * @var array<int, list<WidgetPlacement>>
	 */
	private array $stored = [];


	/**
	 * A ground greeting header becomes the title in greeting mode, in place, and nothing else moves.
	 *
	 * @return void
	 */
	public function testTheStartPageKeepsItsGreetingRow(): void {
		$header = $this->placement(id: 1, type: 'header', grid: [0, 0, 6, 2], content: ['ground' => true, 'greeting' => true, 'showWeek' => true, 'title' => 'Vandaag']);
		$tiles  = $this->placement(id: 2, type: 'tile', grid: [6, 0, 1, 1]);
		$this->stored = [7 => [$header, $tiles]];

		$this->step()->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: 'title', actual: $header->getWidgetId());
		$this->assertSame(expected: [0, 0, 6, 2], actual: self::grid(placement: $header));
		$this->assertSame(
			expected: ['subline' => 'greeting', 'greeting' => true, 'showDate' => false, 'showWeek' => true],
			actual: $header->getContentArray()
		);
		$this->assertSame(expected: 1, actual: $header->getIsCompulsory());
		$this->assertSame(expected: [6, 0, 1, 1], actual: self::grid(placement: $tiles));
		$this->assertCount(expectedCount: 2, haystack: $this->stored[7]);
	}//end testTheStartPageKeepsItsGreetingRow()

	/**
	 * A plain dashboard gets the title at the top in description mode, its
	 * widgets two rows lower.
	 *
	 * @return void
	 */
	public function testAPlainDashboardMovesDownByTwo(): void {
		$first  = $this->placement(id: 1, type: 'text', grid: [0, 0, 6, 4]);
		$second = $this->placement(id: 2, type: 'calendar', grid: [0, 4, 6, 4]);
		$this->stored   = [7 => [$first, $second]];

		$this->step()->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [2, 6], actual: [$first->getGridY(), $second->getGridY()]);
		$title = $this->stored[7][2];
		$this->assertSame(expected: 'title', actual: $title->getWidgetId());
		$this->assertSame(expected: [0, 0, 12, 2], actual: self::grid(placement: $title));
		$this->assertSame(expected: 'description', actual: $title->getContentArray()['subline']);
	}//end testAPlainDashboardMovesDownByTwo()

	/**
	 * A second run adds and moves nothing.
	 *
	 * @return void
	 */
	public function testASecondRunChangesNothing(): void {
		$this->stored = [7 => [$this->placement(id: 1, type: 'text', grid: [0, 0, 6, 4])]];
		$this->step()->run($this->createMock(originalClassName: IOutput::class));
		$after = array_map(self::grid(...), $this->stored[7]);

		$this->step()->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: $after, actual: array_map(self::grid(...), $this->stored[7]));
		$this->assertCount(expectedCount: 2, haystack: $this->stored[7]);
	}//end testASecondRunChangesNothing()

	/**
	 * The step over dashboard 7 with the stored placements.
	 *
	 * @return MoveTitleIntoGrid
	 */
	private function step(): MoveTitleIntoGrid {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchAll')->willReturn([['id' => 7]]);
		$query = $this->createMock(originalClassName: IQueryBuilder::class);
		$query->method('select')->willReturnSelf();
		$query->method('from')->willReturnSelf();
		$query->method('orderBy')->willReturnSelf();
		$query->method('executeQuery')->willReturn($result);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);

		$dashboard = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId(7);
		$dashboard->setGridColumns(12);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);

		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturnCallback(fn (int $id): array => $this->stored[$id] ?? []);
		$placements->method('update')->willReturnArgument(0);
		$placements->method('insert')->willReturnCallback(function (WidgetPlacement $placement): WidgetPlacement {
			$this->stored[(int) $placement->getDashboardId()][] = $placement;
			return $placement;
		});


		return new MoveTitleIntoGrid(
			db: $db,
			dashboards: $dashboards,
			placements: $placements,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * A stored placement on dashboard 7.
	 *
	 * @param int                  $id      Its id.
	 * @param string               $type    Its widget type.
	 * @param array{int,int,int,int} $grid  x, y, width, height.
	 * @param array<string, mixed> $content Its content.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(int $id, string $type, array $grid, array $content=[]): WidgetPlacement {
		$placement = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setId($id);
		$placement->setDashboardId(7);
		$placement->setWidgetId($type);
		$placement->setGridX($grid[0]);
		$placement->setGridY($grid[1]);
		$placement->setGridWidth($grid[2]);
		$placement->setGridHeight($grid[3]);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setContentArray(content: $content);
		return $placement;
	}//end placement()

	/**
	 * A placement's place and size.
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return list<int>
	 */
	private static function grid(WidgetPlacement $placement): array {
		return [(int) $placement->getGridX(), (int) $placement->getGridY(), (int) $placement->getGridWidth(), (int) $placement->getGridHeight()];
	}//end grid()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$this->assertSame(expected: 'Put the title of every dashboard into its grid', actual: $this->step()->getName());
	}//end testName()

	/**
	 * Unreadable dashboards are a warning, and nothing is touched.
	 *
	 * @return void
	 */
	public function testUnreadableDashboardsAreAWarning(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('no table'));
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->expects($this->never())->method('findByDashboardId');
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[MoveTitleIntoGrid] could not read the dashboards: no table');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with('The dashboards did not get their title widget: no table');
		$output->expects($this->never())->method('info');

		(new MoveTitleIntoGrid(
			db: $db,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			placements: $placements,
			logger: $logger
		))->run($output);
	}//end testUnreadableDashboardsAreAWarning()

	/**
	 * A failing dashboard is logged with its id and does not count.
	 *
	 * @return void
	 */
	public function testAFailingDashboardIsLoggedAndSkipped(): void {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchAll')->willReturn([['id' => 7]]);
		$query = $this->createMock(originalClassName: IQueryBuilder::class);
		$query->method('select')->willReturnSelf();
		$query->method('from')->willReturnSelf();
		$query->method('orderBy')->willReturnSelf();
		$query->method('executeQuery')->willReturn($result);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($query);
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willThrowException(new \RuntimeException('locked'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[MoveTitleIntoGrid] dashboard {id}: locked', ['id' => 7]);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 dashboard(s) got their title widget.');

		(new MoveTitleIntoGrid(
			db: $db,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			placements: $placements,
			logger: $logger
		))->run($output);
	}//end testAFailingDashboardIsLoggedAndSkipped()
}//end class
