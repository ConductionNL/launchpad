<?php

/**
 * ShowHexWaveOnSeededToday test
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
use OCA\LaunchPad\Repair\ShowHexWaveOnSeededToday;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The seeded Today banner gets the hex wave; what a user set is kept.
 */
#[CoversClass(\OCA\LaunchPad\Repair\ShowHexWaveOnSeededToday::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class ShowHexWaveOnSeededTodayTest extends TestCase {

	/**
	 * The placements the step updated.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * A banner on the seeded board without the key gets the wave and the emblem.
	 *
	 * @return void
	 */
	public function testMissingKeyIsSet(): void {
		$banner = $this->banner(id: 1, content: ['showDate' => true]);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('1 Today banner(s) got the hex wave.');
		$this->step(found: [$banner], slug: ShowHexWaveOnSeededToday::SEED_SLUG)->run($output);

		$content = $banner->getContentArray();
		$this->assertTrue(condition: $content['hexWave']);
		$this->assertSame(expected: ShowHexWaveOnSeededToday::SEED_EMBLEM, actual: $content['hexWaveEmblem']);
		$this->assertTrue(condition: $content['showDate']);
		$this->assertSame(expected: [1], actual: array_keys($this->updated));
	}//end testMissingKeyIsSet()

	/**
	 * A template-installed board (no slug) is recognised by the seed's content.
	 *
	 * @return void
	 */
	public function testTemplateBoardIsRecognisedByContent(): void {
		$banner = $this->banner(id: 1, content: ['dateLineWeek' => true, 'summary' => ['text' => 'Je hebt {tasks} en {tickets}.']]);
		$this->step(found: [$banner], slug: null)->run($this->createMock(originalClassName: IOutput::class));

		$this->assertTrue(condition: $banner->getContentArray()['hexWave']);
	}//end testTemplateBoardIsRecognisedByContent()

	/**
	 * An explicit false stays false.
	 *
	 * @return void
	 */
	public function testExplicitFalseIsKept(): void {
		$banner = $this->banner(id: 1, content: ['hexWave' => false]);
		$this->step(found: [$banner], slug: ShowHexWaveOnSeededToday::SEED_SLUG)->run($this->createMock(originalClassName: IOutput::class));

		$this->assertFalse(condition: $banner->getContentArray()['hexWave']);
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testExplicitFalseIsKept()

	/**
	 * A banner on another board that is not the seed's is untouched.
	 *
	 * @return void
	 */
	public function testOtherBoardIsUntouched(): void {
		$banner = $this->banner(id: 1, content: ['showDate' => true]);
		$this->step(found: [$banner], slug: 'my-board')->run($this->createMock(originalClassName: IOutput::class));

		$this->assertArrayNotHasKey(key: 'hexWave', array: $banner->getContentArray());
		$this->assertSame(expected: [], actual: $this->updated);
	}//end testOtherBoardIsUntouched()

	/**
	 * Other widgets are never looked at: the step only asks for today-first.
	 *
	 * @return void
	 */
	public function testOnlyTodayFirstIsQueried(): void {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->expects($this->once())->method('findByWidgetId')->with('today-first')->willReturn([]);
		$placements->expects($this->never())->method('update');
		(new ShowHexWaveOnSeededToday(
			placements: $placements,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		))->run($this->createMock(originalClassName: IOutput::class));
	}//end testOnlyTodayFirstIsQueried()

	/**
	 * A second run changes nothing.
	 *
	 * @return void
	 */
	public function testSecondRunIsNoOp(): void {
		$banner = $this->banner(id: 1, content: ['showDate' => true]);
		$step   = $this->step(found: [$banner], slug: ShowHexWaveOnSeededToday::SEED_SLUG);
		$step->run($this->createMock(originalClassName: IOutput::class));
		$this->updated = [];
		$step->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: [], actual: $this->updated);
	}//end testSecondRunIsNoOp()

	/**
	 * A failure is a warning, not an exception.
	 *
	 * @return void
	 */
	public function testFailureIsAWarning(): void {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->willThrowException(new RuntimeException('db down'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		(new ShowHexWaveOnSeededToday(
			placements: $placements,
			dashboards: $this->createMock(originalClassName: DashboardMapper::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		))->run($output);
	}//end testFailureIsAWarning()

	/**
	 * Build the step over the given today-first placements and board slug.
	 *
	 * @param array<int, WidgetPlacement> $found The today-first placements.
	 * @param string|null                 $slug  The slug of their dashboard.
	 *
	 * @return ShowHexWaveOnSeededToday
	 */
	private function step(array $found, ?string $slug): ShowHexWaveOnSeededToday {
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->method('findByWidgetId')->with('today-first')->willReturn($found);
		$placements->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[$p->getId()] = $p;
			return $p;
		});

		$dashboard = new Dashboard();
		$dashboard->setSlug($slug);
		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('find')->willReturn($dashboard);

		return new ShowHexWaveOnSeededToday(
			placements: $placements,
			dashboards: $dashboards,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end step()

	/**
	 * A today-first placement.
	 *
	 * @param int                  $id      The placement id.
	 * @param array<string, mixed> $content The content.
	 *
	 * @return WidgetPlacement
	 */
	private function banner(int $id, array $content): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setWidgetId('today-first');
		$placement->setDashboardId(1);
		$placement->setContentArray(content: $content);

		return $placement;
	}//end banner()
}//end class
