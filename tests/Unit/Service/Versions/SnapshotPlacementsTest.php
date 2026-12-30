<?php

/**
 * SnapshotPlacementsTest
 *
 * The placements half of a dashboard snapshot: reading them in, and writing
 * them back on a restore.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-versioning/spec.md
 */

declare(strict_types=1);

namespace Unit\Service\Versions;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\Versions\SnapshotPlacements;
use OCA\LaunchPad\Service\VersionStores;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for SnapshotPlacements.
 */
#[CoversClass(SnapshotPlacements::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementSnapshotFields::class)]
#[UsesClass(\OCA\LaunchPad\Service\VersionStores::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class SnapshotPlacementsTest extends TestCase {

	/**
	 * @var WidgetPlacementMapper&MockObject
	 */
	private WidgetPlacementMapper $mapper;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	private SnapshotPlacements $placements;

	/**
	 * Build the placements around a mocked mapper and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(WidgetPlacementMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$stores = new VersionStores(
			versionMapper: $this->createMock(DashboardVersionMapper::class),
			dashboardMapper: $this->createMock(DashboardMapper::class),
			placementMapper: $this->mapper
		);
		$this->placements = new SnapshotPlacements(stores: $stores, logger: $this->logger);
	}//end setUp()

	/**
	 * A dashboard that has no id has no placements to read.
	 *
	 * @return void
	 */
	public function testCurrentIsEmptyForADashboardWithoutAnId(): void {
		$this->mapper->expects($this->never())->method('findByDashboardId');

		$this->assertSame([], $this->placements->current(dashboard: new Dashboard()));
	}//end testCurrentIsEmptyForADashboardWithoutAnId()

	/**
	 * The stored placements come back serialised, in the order the mapper gave them.
	 *
	 * @return void
	 */
	public function testCurrentSerialisesTheStoredPlacements(): void {
		$first = new WidgetPlacement();
		$first->setWidgetId('news');
		$second = new WidgetPlacement();
		$second->setWidgetId('files');
		$this->mapper->method('findByDashboardId')->with(dashboardId: 4)->willReturn([$first, $second]);

		$dashboard = new Dashboard();
		$dashboard->setId(4);
		$result = $this->placements->current(dashboard: $dashboard);

		$this->assertCount(2, $result);
		$this->assertSame('news', $result[0]['widgetId']);
		$this->assertSame('files', $result[1]['widgetId']);
	}//end testCurrentSerialisesTheStoredPlacements()

	/**
	 * A mapper failure is logged and the snapshot carries no placements, not an error.
	 *
	 * @return void
	 */
	public function testCurrentIsEmptyAndLogsWhenTheMapperFails(): void {
		$this->mapper->method('findByDashboardId')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('debug');

		$dashboard = new Dashboard();
		$dashboard->setId(4);

		$this->assertSame([], $this->placements->current(dashboard: $dashboard));
	}//end testCurrentIsEmptyAndLogsWhenTheMapperFails()

	/**
	 * A restore replaces the placements: the old ones go, the snapshot's come in on this dashboard.
	 *
	 * @return void
	 */
	public function testRestoreReplacesThePlacementsAndSkipsWhatCannotBeInserted(): void {
		$this->mapper->expects($this->once())->method('deleteByDashboardId')->with(dashboardId: 9);
		$inserted = [];
		$this->mapper->method('insert')->willReturnCallback(
			function (WidgetPlacement $entity) use (&$inserted) {
				$inserted[] = $entity;
				return $entity;
			}
		);
		$this->logger->expects($this->once())->method('warning');

		$dashboard = new Dashboard();
		$dashboard->setId(9);
		$this->placements->restore(dashboard: $dashboard, payload: ['placements' => [
			['id' => 55, 'dashboardId' => 77, 'widgetId' => 'news'],
			['widgetId' => ''],
			'not-a-placement',
			['widgetId' => 'files'],
		]]);

		$this->assertCount(2, $inserted);
		$this->assertSame('news', $inserted[0]->getWidgetId());
		$this->assertSame(9, $inserted[0]->getDashboardId(), 'the snapshot cannot move a placement to another dashboard');
		$this->assertNull($inserted[0]->getId(), 'the old primary key is not reused');
		$this->assertSame('files', $inserted[1]->getWidgetId());
	}//end testRestoreReplacesThePlacementsAndSkipsWhatCannotBeInserted()

	/**
	 * A snapshot whose placements are not a list restores to an empty dashboard.
	 *
	 * @return void
	 */
	public function testRestoreTreatsNonListPlacementsAsEmpty(): void {
		$this->mapper->expects($this->once())->method('deleteByDashboardId')->with(dashboardId: 2);
		$this->mapper->expects($this->never())->method('insert');

		$dashboard = new Dashboard();
		$dashboard->setId(2);
		$this->placements->restore(dashboard: $dashboard, payload: ['placements' => 'broken']);
	}//end testRestoreTreatsNonListPlacementsAsEmpty()

	/**
	 * A dashboard without an id is left alone.
	 *
	 * @return void
	 */
	public function testRestoreDoesNothingWithoutADashboardId(): void {
		$this->mapper->expects($this->never())->method('deleteByDashboardId');

		$this->placements->restore(dashboard: new Dashboard(), payload: ['placements' => [['widgetId' => 'x']]]);
	}//end testRestoreDoesNothingWithoutADashboardId()

	/**
	 * A failing mapper is logged and re-thrown, so the restore does not report success.
	 *
	 * @return void
	 */
	public function testRestoreLogsAndRethrowsAMapperFailure(): void {
		$this->mapper->method('deleteByDashboardId')->willThrowException(new \RuntimeException('locked'));
		$this->logger->expects($this->once())->method('error')->with(
			message: 'launchpad: applySnapshotPayload failed for dashboard 7',
			context: $this->anything()
		);

		$dashboard = new Dashboard();
		$dashboard->setId(7);

		$this->expectException(\RuntimeException::class);
		$this->placements->restore(dashboard: $dashboard, payload: ['placements' => []]);
	}//end testRestoreLogsAndRethrowsAMapperFailure()

	/**
	 * An entry without a widget id is not hydrated.
	 *
	 * @return void
	 */
	public function testHydrateRefusesAnEntryWithoutAWidgetId(): void {
		$this->assertNull($this->placements->hydrate(placementData: ['customTitle' => 'x'], dashboardId: 1));
	}//end testHydrateRefusesAnEntryWithoutAWidgetId()

	/**
	 * The default snapshot carries the dashboard, its placements and its translations as JSON.
	 *
	 * @return void
	 */
	public function testSnapshotJsonCarriesTheDashboardAndItsPlacements(): void {
		$row = new WidgetPlacement();
		$row->setWidgetId('news');
		$this->mapper->method('findByDashboardId')->willReturn([$row]);

		$dashboard = new Dashboard();
		$dashboard->setId(4);
		$decoded = json_decode($this->placements->snapshotJson(dashboard: $dashboard), associative: true);

		$this->assertSame(['dashboard', 'placements', 'translations'], array_keys($decoded));
		$this->assertSame('news', $decoded['placements'][0]['widgetId']);
	}//end testSnapshotJsonCarriesTheDashboardAndItsPlacements()

	/**
	 * A restore that succeeds returns its snapshot.
	 *
	 * @return void
	 */
	public function testInTransactionReturnsTheRestoredSnapshot(): void {
		$this->assertSame('{"ok":1}', $this->placements->inTransaction(restore: fn (): string => '{"ok":1}'));
	}//end testInTransactionReturnsTheRestoredSnapshot()

	/**
	 * A restore that fails is logged and re-thrown.
	 *
	 * @return void
	 */
	public function testInTransactionLogsAndRethrowsAFailure(): void {
		$this->logger->expects($this->once())->method('error');

		$this->expectException(\RuntimeException::class);
		$this->placements->inTransaction(restore: function (): string {
			throw new \RuntimeException('boom');
		});
	}//end testInTransactionLogsAndRethrowsAFailure()
}//end class
