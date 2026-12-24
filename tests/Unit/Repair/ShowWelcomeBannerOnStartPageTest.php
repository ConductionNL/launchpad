<?php

/**
 * ShowWelcomeBannerOnStartPage test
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
use OCA\LaunchPad\Repair\ShowWelcomeBannerOnStartPage;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A start page with the seeded greeting header gets the welcome banner, and
 * nothing anyone changed is lost.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
#[CoversClass(\OCA\LaunchPad\Repair\ShowWelcomeBannerOnStartPage::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class ShowWelcomeBannerOnStartPageTest extends TestCase {

	/**
	 * The placements the step updated, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * The placements the step deleted, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $deleted = [];

	/**
	 * The seeded greeting becomes a seven-column banner, the brand tiles move
	 * beside it and the empty "Working together" heading goes.
	 *
	 * @return void
	 */
	public function testTheSeededStartPageGetsTheBannerRow(): void {
		$header = $this->header(id: 1);
		$page   = [
			$header,
			$this->placement(id: 2, type: 'section-heading', grid: [6, 19, 6, 1]),
			$this->placement(id: 3, type: 'section-heading', grid: [0, 19, 6, 1]),
			$this->tile(id: 4, title: 'Conduction', x: 6),
			$this->tile(id: 5, title: 'Sendent', x: 7),
			$this->tile(id: 6, title: 'Nextcloud', x: 8),
		];

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('1 start page(s) got the welcome banner.');
		$this->step(headers: [$header], page: $page, slug: 'start')->run($output);

		$this->assertSame(expected: 7, actual: $header->getGridWidth());
		$this->assertSame(
			expected: ['title' => 'Vandaag', 'greeting' => true, 'showDate' => true, 'showWeek' => true, 'banner' => true],
			actual: $header->getContentArray()
		);
		$this->assertSame(
			expected: [[7, 0], [8, 0], [9, 0]],
			actual: array_map(static fn (WidgetPlacement $p): array => [$p->getGridX(), $p->getGridY()], array_slice($page, 3))
		);
		$this->assertSame(expected: [2], actual: array_keys($this->deleted));
		$this->assertArrayNotHasKey(key: 3, array: $this->updated);
	}//end testTheSeededStartPageGetsTheBannerRow()

	/**
	 * A tile someone added under "Working together" keeps the heading, and a
	 * tile someone moved stays where it is.
	 *
	 * @return void
	 */
	public function testWhatSomeoneAddedOrMovedIsKept(): void {
		$header = $this->header(id: 1);
		$moved  = $this->tile(id: 5, title: 'Sendent', x: 3);
		$page   = [
			$header,
			$this->placement(id: 2, type: 'section-heading', grid: [6, 19, 6, 1]),
			$this->tile(id: 4, title: 'Conduction', x: 6),
			$moved,
			$this->tile(id: 7, title: 'Intranet', x: 9),
		];
		$moved->setGridY(30);

		$this->step(headers: [$header], page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [7, 0], actual: [$page[2]->getGridX(), $page[2]->getGridY()]);
		$this->assertSame(expected: [3, 30], actual: [$moved->getGridX(), $moved->getGridY()]);
		$this->assertSame(expected: [9, 20], actual: [$page[4]->getGridX(), $page[4]->getGridY()]);
		$this->assertSame(expected: [], actual: $this->deleted);
	}//end testWhatSomeoneAddedOrMovedIsKept()

	/**
	 * The older two-wide brand tiles stay under "Working together": moved one
	 * column apart they would cover each other (ArrangeStartPageTop places them).
	 *
	 * @return void
	 */
	public function testTwoWideBrandTilesAreLeftForTheRowStep(): void {
		$header = $this->header(id: 1);
		$wide   = $this->tile(id: 4, title: 'Conduction', x: 6);
		$wide->setGridWidth(2);
		$wide->setGridHeight(3);
		$page = [$header, $this->placement(id: 2, type: 'section-heading', grid: [6, 19, 6, 1]), $wide];

		$this->step(headers: [$header], page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: 7, actual: $header->getGridWidth());
		$this->assertSame(expected: [6, 20], actual: [$wide->getGridX(), $wide->getGridY()]);
		$this->assertSame(expected: [], actual: $this->deleted);
	}//end testTwoWideBrandTilesAreLeftForTheRowStep()

	/**
	 * A changed header, a header on another dashboard and a banner already
	 * shown are left alone.
	 *
	 * @return void
	 */
	public function testAChangedHeaderOrAnotherDashboardIsLeftAlone(): void {
		$changed = $this->header(id: 1);
		$changed->setContentArray(content: array_merge($changed->getContentArray(), ['subtitle' => 'Welcome']));
		$resized = $this->header(id: 2);
		$resized->setGridHeight(3);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 start page(s) got the welcome banner.');
		$this->step(headers: [$changed, $resized], page: [], slug: 'start')->run($output);

		$this->updated = [];
		$other = $this->header(id: 3);
		$this->step(headers: [$other], page: [], slug: 'my-dashboard')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertSame(expected: 10, actual: $other->getGridWidth());
	}//end testAChangedHeaderOrAnotherDashboardIsLeftAlone()

	/**
	 * A failure is a warning, never a failed upgrade.
	 *
	 * @return void
	 */
	public function testAFailureIsAWarning(): void {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->willThrowException(new RuntimeException(message: 'db gone'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		$step = new ShowWelcomeBannerOnStartPage(
			placements: $placements,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$step->run($output);
		$this->assertSame(expected: 'Show the welcome banner on the start page', actual: $step->getName());
	}//end testAFailureIsAWarning()

	/**
	 * The step over the given headers and the start page's placements.
	 *
	 * @param array<int, WidgetPlacement> $headers The header placements.
	 * @param array<int, WidgetPlacement> $page    Every placement of the dashboard.
	 * @param string                      $slug    The dashboard's slug.
	 *
	 * @return ShowWelcomeBannerOnStartPage
	 */
	private function step(array $headers, array $page, string $slug): ShowWelcomeBannerOnStartPage {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->with('header')->willReturn($headers);
		$placements->method('findByDashboardId')->willReturn($page);
		$placements->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});
		$placements->method('delete')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->deleted[$p->getId()] = $p;
			return $p;
		});

		$dashboard = new Dashboard();
		$dashboard->setSlug($slug);
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);

		return new ShowWelcomeBannerOnStartPage(
			placements: $placements,
			dashboards: $dashboards,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * The greeting header as the start page was seeded with it.
	 *
	 * @param int $id The placement id.
	 *
	 * @return WidgetPlacement
	 */
	private function header(int $id): WidgetPlacement {
		$header = $this->placement(id: $id, type: 'header', grid: [0, 0, 10, 2]);
		$header->setContentArray(content: [
			'title' => 'Vandaag',
			'greeting' => true,
			'showDate' => true,
			'showWeek' => true,
			'greetingLine' => true,
		]);

		return $header;
	}//end header()

	/**
	 * A seeded brand tile on the "Working together" row.
	 *
	 * @param int    $id    The placement id.
	 * @param string $title The tile title.
	 * @param int    $x     Its column.
	 *
	 * @return WidgetPlacement
	 */
	private function tile(int $id, string $title, int $x): WidgetPlacement {
		$tile = $this->placement(id: $id, type: 'tile', grid: [$x, 20, 1, 2]);
		$tile->setTileTitle($title);

		return $tile;
	}//end tile()

	/**
	 * A placement of a type on the dashboard.
	 *
	 * @param int             $id   The placement id.
	 * @param string          $type The widget type.
	 * @param array<int, int> $grid x, y, width, height.
	 *
	 * @return WidgetPlacement
	 */
	private function placement(int $id, string $type, array $grid): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId(9);
		$placement->setWidgetId($type);
		$placement->setGridX($grid[0]);
		$placement->setGridY($grid[1]);
		$placement->setGridWidth($grid[2]);
		$placement->setGridHeight($grid[3]);

		return $placement;
	}//end placement()
}//end class
