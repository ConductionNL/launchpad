<?php

/**
 * UnpackMyAppsWell test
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

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Repair\UnpackMyAppsWell;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A seeded "My apps" well becomes single App or link tiles at its place.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
#[CoversClass(\OCA\LaunchPad\Repair\UnpackMyAppsWell::class)]
#[CoversClass(\OCA\LaunchPad\Service\MyAppsTiles::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class UnpackMyAppsWellTest extends TestCase {

	/**
	 * The placements the step updated.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $updated = [];

	/**
	 * The placements the step inserted.
	 *
	 * @var array<int, WidgetPlacement>
	 */
	private array $inserted = [];

	/**
	 * The start page's well becomes one row of tiles: the well's own row is
	 * the first tile (same id, same place), the rest follow on its row, only
	 * enabled apps, the pinned app first, and a tile someone added is kept.
	 *
	 * @return void
	 */
	public function testTheSeededWellBecomesSingleTilesAndKeepsWhatWasAdded(): void {
		$added = [
			'type' => 'tile', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 1, 'gridHeight' => 2, 'uuid' => 'mine',
			'content' => ['mode' => 'link', 'url' => 'https://example.org', 'title' => 'Intranet'],
		];
		$well = $this->well(id: 42, content: [
			'placements' => [$added],
			'appList' => ['pinned' => ['notes'], 'exclude' => ['launchpad'], 'mostUsedLimit' => 6, 'showFilter' => false],
		]);

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('1 My apps well(s) became single app tiles.');
		$this->step(wells: [$well], enabled: ['files', 'mail', 'calendar', 'deck', 'notes'])->run($output);

		$this->assertCount(expectedCount: 1, haystack: $this->updated);
		$this->assertSame(expected: 42, actual: $this->updated[0]->getId());
		$all = array_merge($this->updated, $this->inserted);
		$types = array_map(static fn (WidgetPlacement $p): string => $p->getWidgetId(), $all);
		$this->assertSame(expected: ['tile', 'tile', 'tile', 'tile', 'tile', 'tile'], actual: $types);
		$this->assertSame(
			expected: ['notes', 'files', 'mail', 'calendar', 'deck', null],
			actual: array_map(static fn (WidgetPlacement $p): ?string => $p->getContentArray()['appId'] ?? null, $all)
		);
		$this->assertSame(expected: 'https://example.org', actual: $all[5]->getContentArray()['url']);
		$this->assertSame(expected: [0, 1, 2, 3, 4, 5], actual: array_map(static fn (WidgetPlacement $p): int => $p->getGridX(), $all));
		foreach ($all as $placement) {
			$this->assertSame(expected: 20, actual: $placement->getGridY());
			$this->assertSame(expected: [1, 2], actual: [$placement->getGridWidth(), $placement->getGridHeight()]);
			$this->assertSame(expected: 7, actual: $placement->getDashboardId());
		}
	}//end testTheSeededWellBecomesSingleTilesAndKeepsWhatWasAdded()

	/**
	 * Tiles that do not fit the well's width continue on the next row.
	 *
	 * @return void
	 */
	public function testTilesBeyondTheWellsWidthWrap(): void {
		$content = ['placements' => [], 'appList' => ['pinned' => [], 'exclude' => ['launchpad'], 'mostUsedLimit' => 4]];
		$well = $this->well(id: 5, content: $content, width: 2);
		$this->step(wells: [$well], enabled: ['files', 'mail', 'calendar', 'spreed'])->run($this->createMock(originalClassName: IOutput::class));

		$all = array_merge($this->updated, $this->inserted);
		$cells = array_map(static fn (WidgetPlacement $p): array => [$p->getGridX(), $p->getGridY()], $all);
		$this->assertSame(expected: [[0, 20], [1, 20], [0, 22], [1, 22]], actual: $cells);
	}//end testTilesBeyondTheWellsWidthWrap()

	/**
	 * A well someone titled, a well without the seed's app list and a well
	 * that does not leave LaunchPad out are not the seeded "My apps" well.
	 *
	 * @return void
	 */
	public function testOtherWellsAreLeftAlone(): void {
		$wells = [
			$this->well(id: 1, content: ['title' => 'Apps', 'placements' => [], 'appList' => ['exclude' => ['launchpad'], 'mostUsedLimit' => 4]]),
			$this->well(id: 2, content: ['placements' => [['type' => 'tile', 'content' => ['mode' => 'app', 'appId' => 'files']]]]),
			$this->well(id: 3, content: ['placements' => [], 'appList' => ['exclude' => [], 'mostUsedLimit' => 4]]),
		];

		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 My apps well(s) became single app tiles.');
		$this->step(wells: $wells, enabled: ['files'])->run($output);

		$this->assertSame(expected: [], actual: $this->updated);
		$this->assertSame(expected: [], actual: $this->inserted);
	}//end testOtherWellsAreLeftAlone()

	/**
	 * Run twice, the second run finds no well left: the step is idempotent.
	 *
	 * @return void
	 */
	public function testASecondRunChangesNothing(): void {
		$well = $this->well(id: 9, content: ['placements' => [], 'appList' => ['pinned' => [], 'exclude' => ['launchpad'], 'mostUsedLimit' => 2]]);
		$this->step(wells: [$well], enabled: ['files', 'mail'])->run($this->createMock(originalClassName: IOutput::class));

		$this->assertSame(expected: 'tile', actual: $well->getWidgetId());
		$this->updated = [];
		$this->inserted = [];
		$this->step(wells: [], enabled: ['files', 'mail'])->run($this->createMock(originalClassName: IOutput::class));
		$this->assertSame(expected: [], actual: array_merge($this->updated, $this->inserted));
	}//end testASecondRunChangesNothing()

	/**
	 * A database failure is a warning, never a failed upgrade.
	 *
	 * @return void
	 */
	public function testAFailureIsAWarning(): void {
		$mapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$mapper->method('findByWidgetId')->willThrowException(new RuntimeException('db down'));
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');

		(new UnpackMyAppsWell(
			placements: $mapper,
			apps: $this->createMock(originalClassName: IAppManager::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		))->run($output);
	}//end testAFailureIsAWarning()

	/**
	 * A seeded well with no enabled app and nothing added stays an empty well.
	 *
	 * @return void
	 */
	public function testASeededWellWithNothingToShowStaysAWell(): void {
		$well = $this->well(id: 11, content: ['placements' => [], 'appList' => ['pinned' => [], 'exclude' => ['launchpad'], 'mostUsedLimit' => 4]]);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('info')->with('0 My apps well(s) became single app tiles.');

		$step = $this->step(wells: [$well], enabled: []);
		$step->run($output);

		$this->assertSame(expected: 'container', actual: $well->getWidgetId());
		$this->assertSame(expected: [], actual: array_merge($this->updated, $this->inserted));
		$this->assertSame(expected: 'Show the seeded My apps well as single app tiles', actual: $step->getName());
	}//end testASeededWellWithNothingToShowStaysAWell()

	/**
	 * A stored well on dashboard 7 at column 0, row 20.
	 *
	 * @param int                  $id      The placement id.
	 * @param array<string, mixed> $content The well's content.
	 * @param int                  $width   The well's width.
	 *
	 * @return WidgetPlacement
	 */
	private function well(int $id, array $content, int $width=6): WidgetPlacement {
		$well = new WidgetPlacement();
		$well->setId($id);
		$well->setDashboardId(7);
		$well->setWidgetId('container');
		$well->setGridX(0);
		$well->setGridY(20);
		$well->setGridWidth($width);
		$well->setGridHeight(4);
		$well->setSortOrder(12);
		$well->setContentArray(content: $content);

		return $well;
	}//end well()

	/**
	 * The step over these wells, with these apps enabled.
	 *
	 * @param array<int, WidgetPlacement> $wells   The stored wells.
	 * @param array<int, string>          $enabled The enabled apps.
	 *
	 * @return UnpackMyAppsWell
	 */
	private function step(array $wells, array $enabled): UnpackMyAppsWell {
		$mapper = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$mapper->method('findByWidgetId')->with('container')->willReturn($wells);
		$mapper->method('update')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->updated[] = $p;
			return $p;
		});
		$mapper->method('insert')->willReturnCallback(function (WidgetPlacement $p): WidgetPlacement {
			$this->inserted[] = $p;
			return $p;
		});

		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $id): bool => in_array($id, $enabled, true));

		return new UnpackMyAppsWell(placements: $mapper, apps: $apps, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end step()
}//end class
