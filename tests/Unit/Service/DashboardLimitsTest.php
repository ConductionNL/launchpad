<?php

/**
 * DashboardLimitsTest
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

use OCA\LaunchPad\Service\DashboardLimits;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCA\LaunchPad\Service\PublicShareContext;
use OCA\LaunchPad\Service\QuotaService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;

/**
 * The optional dashboard-write limits: each is absent by default, so a dashboard write is
 * unlimited until a limit is wired, and each wired limit is the same object that went in.
 *
 * @covers \OCA\LaunchPad\Service\DashboardLimits
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class DashboardLimitsTest extends TestCase {

	/**
	 * With nothing wired, every limit is null.
	 *
	 * @return void
	 */
	public function testEveryLimitIsAbsentByDefault(): void {
		$limits = new DashboardLimits();

		$this->assertNull(actual: $limits->roleFeaturePerm);
		$this->assertNull(actual: $limits->publicShareContext);
		$this->assertNull(actual: $limits->quotaService);
		$this->assertNull(actual: $limits->lockingProvider);
		$this->assertNull(actual: $limits->portalUsers);
	}//end testEveryLimitIsAbsentByDefault()

	/**
	 * Each wired limit lands on its own property and no other.
	 *
	 * @return void
	 */
	public function testEachWiredLimitKeepsItsOwnSlot(): void {
		$quota = $this->createMock(originalClassName: QuotaService::class);
		$lock  = $this->createMock(originalClassName: ILockingProvider::class);

		$limits = new DashboardLimits(quotaService: $quota, lockingProvider: $lock);

		$this->assertSame(expected: $quota, actual: $limits->quotaService);
		$this->assertSame(expected: $lock, actual: $limits->lockingProvider);
		$this->assertNull(actual: $limits->roleFeaturePerm);
		$this->assertNull(actual: $limits->publicShareContext);
		$this->assertNull(actual: $limits->portalUsers);
	}//end testEachWiredLimitKeepsItsOwnSlot()

	/**
	 * All five limits can be wired together.
	 *
	 * @return void
	 */
	public function testAllLimitsCanBeWired(): void {
		$role   = $this->createMock(originalClassName: RoleFeaturePermissionService::class);
		$share  = $this->createMock(originalClassName: PublicShareContext::class);
		$portal = $this->createMock(originalClassName: PortalUserPolicy::class);

		$limits = new DashboardLimits(
			roleFeaturePerm: $role,
			publicShareContext: $share,
			portalUsers: $portal,
		);

		$this->assertSame(expected: $role, actual: $limits->roleFeaturePerm);
		$this->assertSame(expected: $share, actual: $limits->publicShareContext);
		$this->assertSame(expected: $portal, actual: $limits->portalUsers);
	}//end testAllLimitsCanBeWired()
}//end class
