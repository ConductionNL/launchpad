<?php

/**
 * ArrangeStartPageTop test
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
use OCA\LaunchPad\Repair\ArrangeStartPageTop;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The top of a start page becomes the title over one row of banner, brand
 * tiles and weather at equal height; what someone moved is kept.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
#[CoversClass(\OCA\LaunchPad\Repair\ArrangeStartPageTop::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\StartPageTopLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\StartPageRow::class)]
class ArrangeStartPageTopTest extends TestCase {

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
	 * The start page as the title repair left it on an older install: the
	 * two-wide brand tiles still under "Working together". They join the
	 * banner row two columns each beside a four-column banner, the row is
	 * three high, the rest moves down by one and the empty heading goes.
	 *
	 * @return void
	 */
	public function testTheOlderStartPageGetsOneRow(): void {
		$page = [
			$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]),
			$this->banner(id: 2),
			$this->placement(id: 3, type: 'weather', grid: [10, 2, 2, 2]),
			$this->placement(id: 4, type: 'attention', grid: [0, 4, 12, 3]),
			$this->placement(id: 5, type: 'section-heading', grid: [0, 21, 6, 1]),
			$this->placement(id: 6, type: 'section-heading', grid: [6, 21, 6, 1]),
			$this->tile(id: 7, title: 'Nextcloud', grid: [10, 22, 2, 3]),
			$this->tile(id: 8, title: 'Conduction', grid: [6, 22, 2, 3]),
			$this->tile(id: 9, title: 'Sendent', grid: [8, 22, 2, 3]),
			$this->tile(id: 10, title: 'Files', grid: [0, 22, 1, 2]),
		];

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('1 start page(s) laid out.');
		$this->step(page: $page, slug: 'start')->run($output);

		$this->assertSame(expected: [0, 0, 12, 2], actual: $this->grid(placement: $page[0]));
		$this->assertSame(expected: [0, 2, 4, 3], actual: $this->grid(placement: $page[1]));
		$this->assertSame(expected: [10, 2, 2, 3], actual: $this->grid(placement: $page[2]));
		$this->assertSame(expected: [4, 2, 2, 3], actual: $this->grid(placement: $page[7]));
		$this->assertSame(expected: [6, 2, 2, 3], actual: $this->grid(placement: $page[8]));
		$this->assertSame(expected: [8, 2, 2, 3], actual: $this->grid(placement: $page[6]));
		$this->assertTrue(condition: $page[7]->getContentArray()['iconOnly']);
		$this->assertSame(expected: [0, 5, 12, 3], actual: $this->grid(placement: $page[3]));
		$this->assertSame(expected: [0, 22, 6, 1], actual: $this->grid(placement: $page[4]));
		$this->assertSame(expected: [0, 23, 1, 2], actual: $this->grid(placement: $page[9]));
		$this->assertSame(expected: [6], actual: array_keys($this->deleted));
	}//end testTheOlderStartPageGetsOneRow()

	/**
	 * An older seed (single-cell tiles beside a two-high banner) grows to
	 * three rows; the tiles become two columns wide beside a narrower banner.
	 *
	 * @return void
	 */
	public function testThePreviousSeedRowGrows(): void {
		$page = [
			$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]),
			$this->banner(id: 2),
			$this->tile(id: 3, title: 'Conduction', grid: [7, 2, 1, 2]),
			$this->tile(id: 4, title: 'Sendent', grid: [8, 2, 1, 2]),
			$this->tile(id: 5, title: 'Nextcloud', grid: [9, 2, 1, 2]),
			$this->placement(id: 6, type: 'weather', grid: [10, 2, 2, 2]),
			$this->placement(id: 7, type: 'attention', grid: [0, 4, 12, 3]),
		];

		$this->step(page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(
			expected: [[0, 2, 4, 3], [4, 2, 2, 3], [6, 2, 2, 3], [8, 2, 2, 3], [10, 2, 2, 3], [0, 5, 12, 3]],
			actual: array_map(fn (WidgetPlacement $p): array => $this->grid(placement: $p), array_slice($page, 1))
		);
		$this->assertSame(expected: [], actual: $this->deleted);
	}//end testThePreviousSeedRowGrows()

	/**
	 * The previous seed (a three-high row with single-cell tiles beside a
	 * seven-column banner) gets the two-column tiles beside a four-column
	 * banner; nothing below the row moves.
	 *
	 * @return void
	 */
	public function testThePreviousRowGetsWideBrandTiles(): void {
		$banner = $this->banner(id: 2);
		$banner->setGridHeight(3);
		$page = [
			$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]),
			$banner,
			$this->tile(id: 3, title: 'Conduction', grid: [7, 2, 1, 3]),
			$this->tile(id: 4, title: 'Sendent', grid: [8, 2, 1, 3]),
			$this->tile(id: 5, title: 'Nextcloud', grid: [9, 2, 1, 3]),
			$this->placement(id: 6, type: 'weather', grid: [10, 2, 2, 3]),
			$this->placement(id: 7, type: 'attention', grid: [0, 5, 12, 3]),
		];

		$this->step(page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(
			expected: [[0, 2, 4, 3], [4, 2, 2, 3], [6, 2, 2, 3], [8, 2, 2, 3], [10, 2, 2, 3], [0, 5, 12, 3]],
			actual: array_map(fn (WidgetPlacement $p): array => $this->grid(placement: $p), array_slice($page, 1))
		);
		$this->assertArrayNotHasKey(key: 7, array: $this->updated);
		$this->assertTrue(condition: $page[2]->getContentArray()['iconOnly']);

		$this->updated = [];
		$this->step(page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testThePreviousRowGetsWideBrandTiles()

	/**
	 * A tile someone moved, a widget on a tile's cell and the heading over a
	 * tile someone added stay where they are.
	 *
	 * @return void
	 */
	public function testWhatSomeoneMovedIsKept(): void {
		$page = [
			$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]),
			$this->banner(id: 2),
			$this->placement(id: 3, type: 'clock', grid: [7, 2, 1, 2]),
			$this->placement(id: 4, type: 'section-heading', grid: [0, 21, 6, 1]),
			$this->placement(id: 5, type: 'section-heading', grid: [6, 21, 6, 1]),
			$this->tile(id: 6, title: 'Conduction', grid: [6, 22, 2, 3]),
			$this->tile(id: 7, title: 'Sendent', grid: [2, 10, 2, 3]),
			$this->tile(id: 8, title: 'Intranet', grid: [10, 22, 2, 3]),
		];

		$this->step(page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [7, 2, 1, 2], actual: $this->grid(placement: $page[2]));
		$this->assertSame(expected: [4, 2, 2, 3], actual: $this->grid(placement: $page[5]));
		$this->assertSame(expected: [2, 11, 2, 3], actual: $this->grid(placement: $page[6]));
		$this->assertSame(expected: [10, 23, 2, 3], actual: $this->grid(placement: $page[7]));
		$this->assertSame(expected: [], actual: $this->deleted);
	}//end testWhatSomeoneMovedIsKept()

	/**
	 * A banner someone resized, another dashboard, a moved title and a
	 * second run change nothing.
	 *
	 * @return void
	 */
	public function testAChangedPageOrASecondRunChangesNothing(): void {
		$resized = $this->banner(id: 2);
		$resized->setGridHeight(4);
		$this->step(page: [$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]), $resized], slug: 'start')
			->run($this->createMock(originalClassName: IOutput::class));
		$this->step(page: [$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]), $this->banner(id: 3)], slug: 'my-dashboard')
			->run($this->createMock(originalClassName: IOutput::class));
		$this->step(page: [$this->placement(id: 1, type: 'title', grid: [6, 0, 6, 2]), $this->banner(id: 4)], slug: 'start')
			->run($this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: [], actual: $this->updated);

		$page = [$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]), $this->banner(id: 5)];
		$this->step(page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));
		$this->updated = [];
		$output        = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 start page(s) laid out.');
		$this->step(page: $page, slug: 'start')->run($output);
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testAChangedPageOrASecondRunChangesNothing()

	/**
	 * A header that is not the seeded banner is left alone.
	 *
	 * @return void
	 */
	public function testAHeaderThatIsNoBannerIsLeftAlone(): void {
		$header = $this->placement(id: 2, type: 'header', grid: [0, 2, 7, 2]);
		$header->setContentArray(content: ['title' => 'Welkom']);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 start page(s) laid out.');

		$this->step(page: [$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]), $header], slug: 'start')->run($output);

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertSame(expected: [0, 2, 7, 2], actual: $this->grid(placement: $header));
	}//end testAHeaderThatIsNoBannerIsLeftAlone()

	/**
	 * A banner the page query does not return is laid out as the header
	 * query gave it.
	 *
	 * @return void
	 */
	public function testABannerMissingFromThePageIsLaidOutAsFound(): void {
		$banner = $this->banner(id: 2);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('1 start page(s) laid out.');

		$this->step(page: [$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2])], slug: 'start', headers: [$banner])->run($output);

		$this->assertSame(expected: [2], actual: array_keys($this->updated));
		$this->assertSame(expected: [0, 2, 4, 3], actual: $this->grid(placement: $banner));
	}//end testABannerMissingFromThePageIsLaidOutAsFound()

	/**
	 * With a slot taken by someone else's widget, a brand tile without a
	 * free slot stays where it was.
	 *
	 * @return void
	 */
	public function testATileWithoutAFreeSlotStays(): void {
		$page = [
			$this->placement(id: 1, type: 'title', grid: [0, 0, 12, 2]),
			$this->banner(id: 2),
			$this->placement(id: 3, type: 'clock', grid: [6, 2, 1, 2]),
			$this->tile(id: 4, title: 'Conduction', grid: [7, 2, 1, 2]),
			$this->tile(id: 5, title: 'Sendent', grid: [8, 2, 1, 2]),
			$this->tile(id: 6, title: 'Nextcloud', grid: [9, 2, 1, 2]),
		];

		$this->step(page: $page, slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [4, 2, 2, 3], actual: $this->grid(placement: $page[3]));
		$this->assertSame(expected: [8, 2, 2, 3], actual: $this->grid(placement: $page[4]));
		$this->assertSame(expected: [9, 2, 1, 2], actual: $this->grid(placement: $page[5]));
		$this->assertArrayNotHasKey(key: 'iconOnly', array: $page[5]->getContentArray());
		$this->assertArrayNotHasKey(key: 6, array: $this->updated);
	}//end testATileWithoutAFreeSlotStays()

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
		$step = new ArrangeStartPageTop(
			placements: $placements,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$step->run($output);
		$this->assertSame(expected: 'Lay out the top of the start page', actual: $step->getName());
	}//end testAFailureIsAWarning()

	/**
	 * The step over one dashboard's placements.
	 *
	 * @param array<int, WidgetPlacement> $page Every placement of the dashboard.
	 * @param string                      $slug The dashboard's slug.
	 * @param array<int, WidgetPlacement>|null $headers The header query's answer, the page's headers by default.
	 *
	 * @return ArrangeStartPageTop
	 */
	private function step(array $page, string $slug, ?array $headers=null): ArrangeStartPageTop {
		// The mapper returns a new object per query: the header query's banner is a copy of the page's.
		$headers  ??= array_map(
			static fn (WidgetPlacement $p): WidgetPlacement => clone $p,
			array_values(array_filter($page, static fn (WidgetPlacement $p): bool => $p->getWidgetId() === 'header'))
		);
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

		return new ArrangeStartPageTop(
			placements: $placements,
			dashboards: $dashboards,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * The welcome banner as the banner repair left it, under the title.
	 *
	 * @param int $id The placement id.
	 *
	 * @return WidgetPlacement
	 */
	private function banner(int $id): WidgetPlacement {
		$banner = $this->placement(id: $id, type: 'header', grid: [0, 2, 7, 2]);
		$banner->setContentArray(content: ['title' => 'Vandaag', 'greeting' => true, 'banner' => true]);

		return $banner;
	}//end banner()

	/**
	 * A link tile with a title.
	 *
	 * @param int             $id    The placement id.
	 * @param string          $title The tile's title.
	 * @param array<int, int> $grid  x, y, width, height.
	 *
	 * @return WidgetPlacement
	 */
	private function tile(int $id, string $title, array $grid): WidgetPlacement {
		$tile = $this->placement(id: $id, type: 'tile', grid: $grid);
		$tile->setTileTitle($title);
		$tile->setContentArray(content: ['mode' => 'link']);

		return $tile;
	}//end tile()

	/**
	 * A placement of a type on dashboard 1.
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
		$placement->setDashboardId(1);
		$placement->setWidgetId($type);
		$placement->setGridX($grid[0]);
		$placement->setGridY($grid[1]);
		$placement->setGridWidth($grid[2]);
		$placement->setGridHeight($grid[3]);

		return $placement;
	}//end placement()

	/**
	 * A placement's grid as [x, y, w, h].
	 *
	 * @param WidgetPlacement $placement The placement.
	 *
	 * @return array<int, int>
	 */
	private function grid(WidgetPlacement $placement): array {
		return [$placement->getGridX(), $placement->getGridY(), $placement->getGridWidth(), $placement->getGridHeight()];
	}//end grid()
}//end class
