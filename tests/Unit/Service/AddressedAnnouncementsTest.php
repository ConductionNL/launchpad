<?php

/**
 * Which announcement keys address a user, for many keys in one pass.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AddressedAnnouncements;
use OCA\LaunchPad\Service\PlacementAudience;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AddressedAnnouncementsTest extends TestCase {

	/**
	 * Placement mapper.
	 *
	 * @var mixed
	 */
	private WidgetPlacementMapper&MockObject $placements;

	/**
	 * Dashboard mapper.
	 *
	 * @var mixed
	 */
	private DashboardMapper&MockObject $dashboards;

	/**
	 * Share mapper.
	 *
	 * @var mixed
	 */
	private DashboardShareMapper&MockObject $shares;

	/**
	 * Audience resolver.
	 *
	 * @var mixed
	 */
	private PlacementAudience&MockObject $audience;

	protected function setUp(): void {
		$this->placements = $this->createMock(WidgetPlacementMapper::class);
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->shares     = $this->createMock(DashboardShareMapper::class);
		$this->audience   = $this->createMock(PlacementAudience::class);
	}

	private function addressed(): AddressedAnnouncements {
		return new AddressedAnnouncements($this->placements, $this->dashboards, $this->shares, $this->audience);
	}

	private function placement(string $key, int $dashboardId): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setAnnouncementKey($key);
		$placement->setDashboardId($dashboardId);

		return $placement;
	}

	public function testNoKeysReadsNothing(): void {
		$this->placements->expects($this->never())->method('findByAnnouncementKeys');

		$this->assertSame([], $this->addressed()->among([], 'alice'));
	}

	public function testAKeyIsAddressedWhenTheUserIsInItsAudience(): void {
		$dashboard = new Dashboard();
		$dashboard->setId(5);
		$dashboard->setType(Dashboard::TYPE_USER);
		$this->placements->method('findByAnnouncementKeys')->willReturn([$this->placement('fire-drill', 5)]);
		$this->dashboards->method('findByIds')->willReturn([$dashboard]);
		$this->shares->expects($this->once())->method('findByDashboardIds')->with([5])->willReturn([]);
		$this->audience->method('resolve')->willReturn(['alice', 'bob']);

		$result = $this->addressed()->among(['fire-drill'], 'alice');

		$this->assertSame(['fire-drill' => true], $result);
	}

	public function testAKeyWithoutPlacementsOrTheUserInItsAudienceIsNotAddressed(): void {
		$this->placements->method('findByAnnouncementKeys')->willReturn([$this->placement('fire-drill', 5)]);
		$this->dashboards->method('findByIds')->willReturn([]);
		$this->shares->method('findByDashboardIds')->willReturn([]);
		$this->audience->method('resolve')->willReturn(['bob']);

		$result = $this->addressed()->among(['fire-drill', 'ghost'], 'alice');

		$this->assertSame(['fire-drill' => false, 'ghost' => false], $result);
	}
}
