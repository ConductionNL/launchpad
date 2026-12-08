<?php

/**
 * HideCalendarTitleOnStartPage test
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
use OCA\LaunchPad\Repair\HideCalendarTitleOnStartPage;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The start page's calendar shows one title (#3441); a calendar whose author
 * chose its title, or one on another dashboard, is left alone.
 *
 * @covers \OCA\LaunchPad\Repair\HideCalendarTitleOnStartPage
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 * @uses \OCA\LaunchPad\Db\ContainerChildKeys
 * @uses \OCA\LaunchPad\Db\Dashboard
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 */
class HideCalendarTitleOnStartPageTest extends TestCase {

	/**
	 * The placements the step updated, by id.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * A start page calendar without showTitle gets showTitle false.
	 *
	 * @return void
	 */
	public function testTheStartPageCalendarHidesItsOwnTitle(): void {
		$calendar = $this->calendar(id: 1, content: ['viewMode' => 'agenda', 'title' => 'Agenda vandaag']);

		$this->step(calendars: [$calendar], slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [1], actual: array_keys($this->updated));
		$this->assertFalse(condition: $calendar->getContentArray()['showTitle']);
		$this->assertSame(expected: 'agenda', actual: $calendar->getContentArray()['viewMode']);
	}//end testTheStartPageCalendarHidesItsOwnTitle()

	/**
	 * A calendar whose showTitle was chosen, either way, is kept; running
	 * the step twice changes nothing the second time.
	 *
	 * @return void
	 */
	public function testAChosenTitleIsKept(): void {
		$shown  = $this->calendar(id: 2, content: ['showTitle' => true]);
		$hidden = $this->calendar(id: 3, content: ['showTitle' => false]);

		$this->step(calendars: [$shown, $hidden], slug: 'start')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertTrue(condition: $shown->getContentArray()['showTitle']);
	}//end testAChosenTitleIsKept()

	/**
	 * A calendar on another dashboard keeps its title.
	 *
	 * @return void
	 */
	public function testAnotherDashboardIsLeftAlone(): void {
		$calendar = $this->calendar(id: 4, content: ['viewMode' => 'agenda']);

		$this->step(calendars: [$calendar], slug: 'team')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertArrayNotHasKey(key: 'showTitle', array: $calendar->getContentArray());
	}//end testAnotherDashboardIsLeftAlone()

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
		$step = new HideCalendarTitleOnStartPage(
			placements: $placements,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$step->run($output);
		$this->assertSame(expected: 'Show one Calendar title on the start page', actual: $step->getName());
	}//end testAFailureIsAWarning()

	/**
	 * The step over the given calendars on a dashboard with the given slug.
	 *
	 * @param array<int, WidgetPlacement> $calendars The calendar placements.
	 * @param string                      $slug      The dashboard's slug.
	 *
	 * @return HideCalendarTitleOnStartPage
	 */
	private function step(array $calendars, string $slug): HideCalendarTitleOnStartPage {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->with('calendar')->willReturn($calendars);
		$placements->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});

		$dashboard = new Dashboard();
		$dashboard->setSlug($slug);
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);

		return new HideCalendarTitleOnStartPage(
			placements: $placements,
			dashboards: $dashboards,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * A calendar placement with the given content.
	 *
	 * @param int                  $id      The placement id.
	 * @param array<string, mixed> $content The content.
	 *
	 * @return WidgetPlacement
	 */
	private function calendar(int $id, array $content): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId(9);
		$placement->setWidgetId('calendar');
		$placement->setContentArray(content: $content);

		return $placement;
	}//end calendar()
}//end class
