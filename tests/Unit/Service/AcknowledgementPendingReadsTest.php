<?php

/**
 * AcknowledgementPendingReadsTest
 *
 * The pending list every Workspace render carries reads its receipts,
 * placements, dashboards and shares once per kind, however many
 * announcements and copies there are.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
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

use OCA\LaunchPad\Activity\ActivityPublisher;
use OCA\LaunchPad\Db\Acknowledgement;
use OCA\LaunchPad\Db\AcknowledgementMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AcknowledgementService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\AcknowledgementService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Acknowledgement::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardShare::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\AddressedAnnouncements::class)]
#[UsesClass(\OCA\LaunchPad\Service\AcknowledgementReport::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementAudience::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementChoice::class)]
#[UsesClass(\OCA\LaunchPad\Service\UserDashboards::class)]
#[UsesClass(\OCA\LaunchPad\Service\AcknowledgementRequestDraft::class)]
class AcknowledgementPendingReadsTest extends TestCase {

	/**
	 * Alice owns dashboard 1 with three announcements that route to no group,
	 * so each audience is the 40 recipients holding a copy (dashboards 1-40);
	 * user-2 shares dashboard 2 with group g-team.
	 * Alice confirmed ak-done; ak-gone has no placement left. The list holds
	 * ak-a and ak-b, and every kind of row is read once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function testThePendingListReadsEachKindOfRowOnce(): void {
		$dashboards = [];
		$byKey = [];
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		for ($id = 1; $id <= 40; $id++) {
			$copy = new Dashboard();
			$copy->setId($id);
			$copy->setUuid('d-'.$id);
			$copy->setType(Dashboard::TYPE_USER);
			$copy->setUserId('user-'.$id);
			$dashboards[] = $copy;
		}

		$dashboards[0]->setUserId('alice');
		for ($id = 1; $id <= 40; $id++) {
			foreach (['ak-a', 'ak-b', 'ak-done'] as $key) {
				$byKey[$key][] = self::placement(key: $key, dashboardId: $id);
			}
		}

		$receipt = new Acknowledgement();
		$receipt->setAnnouncementKey('ak-done');
		$receipt->setContentVersion(1);
		$share = new DashboardShare();
		$share->setDashboardId(2);
		$share->setShareType(DashboardShare::SHARE_TYPE_GROUP);
		$share->setShareWith('g-team');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$own = [$byKey['ak-a'][0], $byKey['ak-b'][0], $byKey['ak-done'][0], self::placement(key: 'ak-gone', dashboardId: 1)];

		$acks = $this->createMock(AcknowledgementMapper::class);
		$acks->expects($this->once())->method('findByUserForAnnouncements')
			->with('alice', ['ak-a', 'ak-b', 'ak-done', 'ak-gone'])
			->willReturn([$receipt]);
		$acks->expects($this->never())->method('findByUserForAnnouncement');
		$acks->expects($this->never())->method('existsFor');

		$placements = $this->createMock(WidgetPlacementMapper::class);
		$placements->expects($this->once())->method('findAcknowledgeableByDashboardIds')->with([1])->willReturn($own);
		$placements->expects($this->once())->method('findByAnnouncementKeys')
			->with(['ak-a', 'ak-b', 'ak-gone'])
			->willReturn([...$byKey['ak-a'], ...$byKey['ak-b']]);
		$placements->expects($this->never())->method('findByAnnouncementKey');

		$dashboardMapper = $this->createMock(DashboardMapper::class);
		$dashboardMapper->method('findByUserId')->with('alice')->willReturn([$dashboards[0]]);
		$dashboardMapper->expects($this->once())->method('findByIds')->willReturn($dashboards);
		$dashboardMapper->expects($this->never())->method('find');

		$shares = $this->createMock(DashboardShareMapper::class);
		$shares->method('findForRecipient')->willReturn([]);
		$shares->expects($this->once())->method('findByDashboardIds')->with(range(1, 40))->willReturn([$share]);
		$shares->expects($this->never())->method('findByDashboardId');

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn(null);
		$templates = $this->createMock(AdminTemplateService::class);
		$templates->method('getUserGroupIdsFor')->willReturn([]);

		$service = new AcknowledgementService(
			ackMapper: $acks,
			placementMapper: $placements,
			dashboardMapper: $dashboardMapper,
			groupManager: $groups,
			activityPublisher: $this->createMock(ActivityPublisher::class),
			shareMapper: $shares,
			adminTemplateService: $templates,
		);

		$pending = $service->getPending(userId: 'alice');

		$this->assertSame(expected: 2, actual: $pending['count']);
		$this->assertSame(expected: ['ak-a', 'ak-b'], actual: array_column($pending['items'], 'announcementKey'));
		$this->assertSame(expected: ['d-1', 'd-1'], actual: array_column($pending['items'], 'dashboardUuid'));
	}//end testThePendingListReadsEachKindOfRowOnce()

	/**
	 * A share of the holding dashboard that names no one adds no one to the
	 * report's audience; the owner and the named user remain.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function testAShareWithoutARecipientAddsNoOneToTheReport(): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard = new Dashboard();
		$dashboard->setId(1);
		$dashboard->setType(Dashboard::TYPE_USER);
		$dashboard->setUserId('alice');
		$blank = new DashboardShare();
		$blank->setDashboardId(1);
		$blank->setShareType(DashboardShare::SHARE_TYPE_GROUP);
		$blank->setShareWith('');
		$bob = new DashboardShare();
		$bob->setDashboardId(1);
		$bob->setShareType(DashboardShare::SHARE_TYPE_USER);
		$bob->setShareWith('bob');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$acks = $this->createMock(AcknowledgementMapper::class);
		$acks->method('findByAnnouncement')->willReturn([]);
		$placements = $this->createMock(WidgetPlacementMapper::class);
		$placements->method('findByAnnouncementKey')->with('ak-a')->willReturn([self::placement(key: 'ak-a', dashboardId: 1)]);
		$dashboardMapper = $this->createMock(DashboardMapper::class);
		$dashboardMapper->method('find')->with(1)->willReturn($dashboard);
		$shares = $this->createMock(DashboardShareMapper::class);
		$shares->expects($this->once())->method('findByDashboardId')->with(1)->willReturn([$blank, $bob]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('get');

		$service = new AcknowledgementService(
			ackMapper: $acks,
			placementMapper: $placements,
			dashboardMapper: $dashboardMapper,
			groupManager: $groups,
			activityPublisher: $this->createMock(ActivityPublisher::class),
			shareMapper: $shares,
			adminTemplateService: $this->createMock(AdminTemplateService::class),
		);

		$report = $service->report(announcementKey: 'ak-a');

		$this->assertSame(expected: ['alice', 'bob'], actual: $report['pending']);
		$this->assertSame(expected: 2, actual: $report['pendingCount']);
	}//end testAShareWithoutARecipientAddsNoOneToTheReport()

	/**
	 * A mandatory placement of an announcement on a dashboard.
	 *
	 * @param string $key         The announcement key.
	 * @param int    $dashboardId The dashboard.
	 *
	 * @return WidgetPlacement The placement.
	 */
	private static function placement(string $key, int $dashboardId): WidgetPlacement {
		$placement = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setId(($dashboardId * 10) + (int)crc32($key) % 10);
		$placement->setDashboardId($dashboardId);
		$placement->setRequiresAcknowledgement(1);
		$placement->setAnnouncementKey($key);
		$placement->setAcknowledgementContentVersion(1);
		$placement->setReacknowledgeOnChange(0);
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		return $placement;
	}//end placement()
}//end class
