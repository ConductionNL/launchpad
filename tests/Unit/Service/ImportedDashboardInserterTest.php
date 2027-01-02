<?php

/**
 * ImportedDashboardInserter unit tests (REQ-EXIM-011).
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardImportChecks;
use OCA\LaunchPad\Service\DashboardImportRun;
use OCA\LaunchPad\Service\ImportedDashboardInserter;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCA\LaunchPad\Service\TitlePlacementService;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One imported dashboard and its placements are stored.
 */
#[CoversClass(ImportedDashboardInserter::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardHierarchies::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardImportChecks::class)]
#[UsesClass(\OCA\LaunchPad\Service\DashboardImportRun::class)]
#[UsesClass(\OCA\LaunchPad\Service\ImportOwnership::class)]
#[UsesClass(\OCA\LaunchPad\Service\ImportedDashboardBuilder::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementPayloadHydrator::class)]
#[UsesClass(\OCA\LaunchPad\Service\TileModeNode::class)]
class ImportedDashboardInserterTest extends TestCase {

	/**
	 * The placements the mapper was asked to insert.
	 *
	 * @var list<WidgetPlacement>
	 */
	private array $placements = [];

	/**
	 * An inserter over recording mappers.
	 *
	 * @param TitlePlacementService|null $titles The title widget service, when given.
	 *
	 * @return ImportedDashboardInserter
	 */
	private function inserter(?TitlePlacementService $titles=null): ImportedDashboardInserter {
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('insert')->willReturnCallback(
			static function (Dashboard $dashboard): Dashboard {
				$dashboard->setId(42);
				return $dashboard;
			}
		);
		$placements = $this->createMock(WidgetPlacementMapper::class);
		$placements->method('insert')->willReturnCallback(
			function (WidgetPlacement $placement): WidgetPlacement {
				$this->placements[] = $placement;
				return $placement;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);

		return new ImportedDashboardInserter(
			$dashboards,
			$placements,
			$logger,
			new DashboardImportChecks(null, $logger),
			$titles
		);
	}//end inserter()

	/**
	 * Each object widget becomes a placement of the new dashboard.
	 *
	 * @return void
	 */
	public function testEachWidgetBecomesAPlacementOfTheNewDashboard(): void {
		$run       = new DashboardImportRun(currentUserId: 'admin', preserveUuids: true);
		$dashboard = $this->inserter()->insert($run, [
			'uuid'    => 'u1',
			'name'    => 'Home',
			'widgets' => [['widgetId' => 'a'], ['widgetId' => 'b']],
		]);

		$this->assertSame(42, (int)$dashboard->getId());
		$this->assertCount(2, $this->placements);
		$this->assertSame(['a', 'b'], array_map(static fn (WidgetPlacement $p): string => (string)$p->getWidgetId(), $this->placements));
		$this->assertSame(42, (int)$this->placements[0]->getDashboardId());
	}//end testEachWidgetBecomesAPlacementOfTheNewDashboard()

	/**
	 * A widgets value that is not a list, and an entry that is not an object, are ignored.
	 *
	 * @return void
	 */
	public function testMalformedWidgetsAreIgnored(): void {
		$run = new DashboardImportRun(currentUserId: 'admin', preserveUuids: true);

		$this->inserter()->insert($run, ['uuid' => 'u1', 'name' => 'Home', 'widgets' => 'nope']);
		$this->assertSame([], $this->placements);

		$this->inserter()->insert($run, ['uuid' => 'u2', 'name' => 'Home', 'widgets' => ['text', ['widgetId' => 'a']]]);
		$this->assertCount(1, $this->placements);
	}//end testMalformedWidgetsAreIgnored()

	/**
	 * The title widget is ensured only when the service is given.
	 *
	 * @return void
	 */
	public function testTheTitleWidgetIsEnsuredWhenTheServiceIsGiven(): void {
		$titles = $this->createMock(TitlePlacementService::class);
		$titles->expects($this->once())->method('ensure')->with(42);
		$run = new DashboardImportRun(currentUserId: 'admin', preserveUuids: true);

		$this->inserter($titles)->insert($run, ['uuid' => 'u1', 'name' => 'Home', 'widgets' => []]);
	}//end testTheTitleWidgetIsEnsuredWhenTheServiceIsGiven()
}//end class
