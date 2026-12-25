<?php

/**
 * VersionStoresTest
 *
 * The versions pruning keeps (REQ-VERS-006): the published and the scheduled
 * one, and none for a dashboard that cannot be read.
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
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\VersionStores;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\LaunchPad\Service\VersionStores::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
class VersionStoresTest extends TestCase {

	/**
	 * The stores over a dashboard mapper.
	 *
	 * @param DashboardMapper $dashboards The dashboard mapper.
	 *
	 * @return VersionStores
	 */
	private function stores(DashboardMapper $dashboards): VersionStores {
		return new VersionStores(
			versionMapper: $this->createMock(DashboardVersionMapper::class),
			dashboardMapper: $dashboards,
			placementMapper: $this->createMock(WidgetPlacementMapper::class)
		);
	}//end stores()

	/**
	 * The published and the scheduled version are protected; an unset one is not.
	 *
	 * @return void
	 */
	public function testThePublishedAndScheduledVersionsAreProtected(): void {
		$dashboard = new Dashboard();
		$dashboard->setPublishedVersionId(4);
		$dashboard->setScheduledVersionId(0);
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->expects($this->once())->method('findByUuid')->with(uuid: 'd-1')->willReturn($dashboard);

		$this->assertSame([4], $this->stores(dashboards: $dashboards)->protectedVersionIds(uuid: 'd-1'));
	}//end testThePublishedAndScheduledVersionsAreProtected()

	/**
	 * A dashboard that cannot be read protects nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableDashboardProtectsNothing(): void {
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame([], $this->stores(dashboards: $dashboards)->protectedVersionIds(uuid: 'd-1'));
	}//end testAnUnreadableDashboardProtectsNothing()
}//end class
