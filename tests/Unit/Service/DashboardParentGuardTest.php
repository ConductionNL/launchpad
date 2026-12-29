<?php

/**
 * DashboardParentGuardTest
 *
 * The cycle and depth checks of a dashboard move (REQ-DASH-028).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Service\DashboardParentGuard;
use OCA\LaunchPad\Service\DashboardTreeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DashboardParentGuard.
 */
#[CoversClass(\OCA\LaunchPad\Service\DashboardParentGuard::class)]
#[UsesClass(Dashboard::class)]
class DashboardParentGuardTest extends TestCase {

	/**
	 * The mapper double.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private DashboardMapper $mapper;

	/**
	 * The guard under test.
	 *
	 * @var DashboardParentGuard
	 */
	private DashboardParentGuard $guard;

	/**
	 * Build the guard on a mapper double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(DashboardMapper::class);
		$this->guard  = new DashboardParentGuard(dashboardMapper: $this->mapper);
	}//end setUp()

	/**
	 * A dashboard with a UUID.
	 *
	 * @param string $uuid The UUID.
	 *
	 * @return Dashboard
	 */
	private function dashboard(string $uuid): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setUuid($uuid);

		return $dashboard;
	}//end dashboard()

	/**
	 * A parent that is an ancestor-chain member of the moving dashboard is refused.
	 *
	 * @return void
	 */
	public function testAParentWhoseAncestorIsTheMovingDashboardIsACycle(): void {
		$this->mapper->expects($this->once())->method('findAncestors')->with('parent')->willReturn([$this->dashboard(uuid: 'moving')]);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: DashboardTreeService::ERR_CYCLE_DETECTED);

		$this->guard->assertNotDescendant(movingUuid: 'moving', parent: $this->dashboard(uuid: 'parent'));
	}//end testAParentWhoseAncestorIsTheMovingDashboardIsACycle()

	/**
	 * A parent that is a descendant of the moving dashboard is refused.
	 *
	 * @return void
	 */
	public function testAParentThatIsADescendantOfTheMovingDashboardIsACycle(): void {
		$this->mapper->method('findAncestors')->willReturn([]);
		$this->mapper->expects($this->once())->method('findDescendants')->with('moving')->willReturn([$this->dashboard(uuid: 'parent')]);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: DashboardTreeService::ERR_CYCLE_DETECTED);

		$this->guard->assertNotDescendant(movingUuid: 'moving', parent: $this->dashboard(uuid: 'parent'));
	}//end testAParentThatIsADescendantOfTheMovingDashboardIsACycle()

	/**
	 * An unrelated parent passes, and a new dashboard (no moving UUID) is not walked.
	 *
	 * @return void
	 */
	public function testAnUnrelatedParentPassesAndANewDashboardIsNotWalked(): void {
		$this->mapper->expects($this->once())->method('findAncestors')->willReturn([$this->dashboard(uuid: 'other')]);
		$this->mapper->expects($this->once())->method('findDescendants')->willReturn([$this->dashboard(uuid: 'child')]);

		$this->guard->assertNotDescendant(movingUuid: 'moving', parent: $this->dashboard(uuid: 'parent'));
		$this->guard->assertNotDescendant(movingUuid: null, parent: $this->dashboard(uuid: 'parent'));
		$this->guard->assertNotDescendant(movingUuid: '', parent: $this->dashboard(uuid: 'parent'));
	}//end testAnUnrelatedParentPassesAndANewDashboardIsNotWalked()

	/**
	 * The depth after the move counts the parent chain, the moved row and its own subtree.
	 *
	 * @return void
	 */
	public function testAMoveBeyondTheDepthCapIsRefused(): void {
		// The parent sits at depth MAX_DEPTH - 1; the moved dashboard has one level below it.
		$ancestors = array_fill(0, (Dashboard::MAX_DEPTH - 2), $this->dashboard(uuid: 'a'));
		$this->mapper->method('findAncestors')->willReturn($ancestors);
		$kid = $this->dashboard(uuid: 'kid');
		$this->mapper->method('findByParent')->willReturnMap(
			[
				['moving', [$kid]],
				['kid', []],
			]
		);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: DashboardTreeService::ERR_MAX_DEPTH);

		$this->guard->assertDepthWithinCap(movingUuid: 'moving', parent: $this->dashboard(uuid: 'parent'));
	}//end testAMoveBeyondTheDepthCapIsRefused()

	/**
	 * A move that lands exactly on the cap passes, and a new leaf adds one level.
	 *
	 * @return void
	 */
	public function testAMoveOntoTheCapPasses(): void {
		$ancestors = array_fill(0, (Dashboard::MAX_DEPTH - 2), $this->dashboard(uuid: 'a'));
		$this->mapper->method('findAncestors')->willReturn($ancestors);
		$this->mapper->method('findByParent')->willReturn([]);

		$this->guard->assertDepthWithinCap(movingUuid: 'moving', parent: $this->dashboard(uuid: 'parent'));
		$this->guard->assertDepthWithinCap(movingUuid: null, parent: $this->dashboard(uuid: 'parent'));

		$this->addToAssertionCount(count: 1);
	}//end testAMoveOntoTheCapPasses()

	/**
	 * A parent without a UUID cannot be measured and is left alone.
	 *
	 * @return void
	 */
	public function testAParentWithoutAUuidIsNotMeasured(): void {
		$this->mapper->expects($this->never())->method('findAncestors');

		$this->guard->assertDepthWithinCap(movingUuid: 'moving', parent: new Dashboard());
		$this->guard->assertNotDescendant(movingUuid: 'moving', parent: new Dashboard());

		$this->addToAssertionCount(count: 1);
	}//end testAParentWithoutAUuidIsNotMeasured()
}//end class
