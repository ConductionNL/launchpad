<?php

/**
 * DashboardPublicationGuard test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Service\DashboardPublicationGuard;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Who may publish a dashboard named by id (REQ-PUB-005).
 */
#[CoversClass(\OCA\LaunchPad\Service\DashboardPublicationGuard::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class DashboardPublicationGuardTest extends TestCase {

	/**
	 * Without a mapper no dashboard id can be published.
	 *
	 * @return void
	 */
	public function testWithoutAMapperNothingIsPublishable(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$this->assertFalse(condition: (new DashboardPublicationGuard(groupManager: $groups))->mayPublishDashboard(dashboardId: 1, userId: 'admin'));
	}//end testWithoutAMapperNothingIsPublishable()

	/**
	 * An unknown id may not be published; a known one follows the owner
	 * and administrator rule.
	 *
	 * @return void
	 */
	public function testAKnownDashboardFollowsTheOwnerRuleAndAnUnknownOneIsRefused(): void {
		$dashboard = new Dashboard();
		$dashboard->setUserId('alice');
		$mapper = $this->createMock(DashboardMapper::class);
		$mapper->method('find')->willReturnCallback(
			static fn (int $id): Dashboard => $id === 5 ? $dashboard : throw new DoesNotExistException('gone')
		);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $userId): bool => $userId === 'admin');
		$guard = new DashboardPublicationGuard(groupManager: $groups, dashboards: $mapper);

		$this->assertTrue(condition: $guard->mayPublishDashboard(dashboardId: 5, userId: 'alice'));
		$this->assertTrue(condition: $guard->mayPublishDashboard(dashboardId: 5, userId: 'admin'));
		$this->assertFalse(condition: $guard->mayPublishDashboard(dashboardId: 5, userId: 'bob'));
		$this->assertFalse(condition: $guard->mayPublishDashboard(dashboardId: 9, userId: 'admin'));
	}//end testAKnownDashboardFollowsTheOwnerRuleAndAnUnknownOneIsRefused()
}//end class
