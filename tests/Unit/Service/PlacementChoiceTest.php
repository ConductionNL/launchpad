<?php

/**
 * PlacementChoiceTest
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
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementChoice;
use OCA\LaunchPad\Service\UserDashboards;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Which placement of an announcement counts: the template's first, then the
 * user's own copy, then a shared one, and the first placement as the fallback.
 *
 * @covers \OCA\LaunchPad\Service\PlacementChoice
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */
class PlacementChoiceTest extends TestCase {

	/**
	 * The dashboard mapper double.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private DashboardMapper&MockObject $dashboardMapper;

	/**
	 * The shared and group dashboards double.
	 *
	 * @var UserDashboards&MockObject
	 */
	private UserDashboards&MockObject $userDashboards;

	/**
	 * The subject.
	 *
	 * @var PlacementChoice
	 */
	private PlacementChoice $subject;

	/**
	 * Build the subject over doubles, with dashboards 1 (template), 2 (ann's) and 3 (bea's).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->userDashboards  = $this->createMock(UserDashboards::class);
		$dashboards            = [
			1 => $this->dashboard(id: 1, type: Dashboard::TYPE_ADMIN_TEMPLATE, userId: null),
			2 => $this->dashboard(id: 2, type: Dashboard::TYPE_USER, userId: 'ann'),
			3 => $this->dashboard(id: 3, type: Dashboard::TYPE_USER, userId: 'bea'),
		];
		$this->dashboardMapper->method('find')->willReturnCallback(
			static fn (int $id): Dashboard => ($dashboards[$id] ?? throw new DoesNotExistException(msg: 'missing'))
		);
		$this->subject = new PlacementChoice(dashboardMapper: $this->dashboardMapper, userDashboards: $this->userDashboards);
	}//end setUp()

	/**
	 * A dashboard.
	 *
	 * @param int         $id     The id.
	 * @param string      $type   The type.
	 * @param string|null $userId The owner.
	 *
	 * @return Dashboard The dashboard.
	 */
	private function dashboard(int $id, string $type, ?string $userId): Dashboard {
		$dashboard = new Dashboard();
		$dashboard->setId($id);
		$dashboard->setType($type);
		$dashboard->setUserId($userId);

		return $dashboard;
	}//end dashboard()

	/**
	 * A placement on a dashboard.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return WidgetPlacement The placement.
	 */
	private function placement(int $dashboardId): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setDashboardId($dashboardId);

		return $placement;
	}//end placement()

	/**
	 * The placement on the admin template is the blueprint, wherever it sits in the list.
	 *
	 * @return void
	 */
	public function testTheTemplatePlacementIsTheBlueprint(): void {
		$placements = [$this->placement(dashboardId: 2), $this->placement(dashboardId: 1)];

		$this->assertSame(expected: $placements[1], actual: $this->subject->templatePlacement(placements: $placements));
		$this->assertSame(expected: $placements[1], actual: $this->subject->blueprint(placements: $placements));
	}//end testTheTemplatePlacementIsTheBlueprint()

	/**
	 * Without a template the first placement is the blueprint and no template placement exists.
	 *
	 * @return void
	 */
	public function testWithoutATemplateTheFirstPlacementIsTheBlueprint(): void {
		$placements = [$this->placement(dashboardId: 3), $this->placement(dashboardId: 2)];

		$this->assertNull(actual: $this->subject->templatePlacement(placements: $placements));
		$this->assertSame(expected: $placements[0], actual: $this->subject->blueprint(placements: $placements));
	}//end testWithoutATemplateTheFirstPlacementIsTheBlueprint()

	/**
	 * The own copy is the placement on a dashboard the user owns.
	 *
	 * @return void
	 */
	public function testTheOwnCopyIsOnTheUsersOwnDashboard(): void {
		$placements = [$this->placement(dashboardId: 2), $this->placement(dashboardId: 3)];

		$this->assertSame(expected: $placements[1], actual: $this->subject->ownCopy(placements: $placements, userId: 'bea'));
		$this->assertNull(actual: $this->subject->ownCopy(placements: $placements, userId: 'cas'));
	}//end testTheOwnCopyIsOnTheUsersOwnDashboard()

	/**
	 * The shared copy is the placement on a dashboard shared with the user.
	 *
	 * @return void
	 */
	public function testTheSharedCopyIsOnADashboardSharedWithTheUser(): void {
		$placements = [$this->placement(dashboardId: 2), $this->placement(dashboardId: 3)];
		$this->userDashboards->method('sharedWith')->willReturn([$this->dashboard(id: 3, type: Dashboard::TYPE_USER, userId: 'bea')]);

		$this->assertSame(expected: $placements[1], actual: $this->subject->sharedCopy(placements: $placements, userId: 'cas'));
	}//end testTheSharedCopyIsOnADashboardSharedWithTheUser()

	/**
	 * A dashboard row that has gone missing reads as null.
	 *
	 * @return void
	 */
	public function testAMissingDashboardIsNull(): void {
		$this->assertNull(actual: $this->subject->findDashboard(id: 99));
		$this->assertNull(actual: $this->subject->ownCopy(placements: [$this->placement(dashboardId: 99)], userId: 'ann'));
	}//end testAMissingDashboardIsNull()
}//end class
