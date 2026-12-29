<?php

/**
 * UserDeletionMappersTest
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Listener;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Listener\UserDeletionMappers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands each mapper back under its own name, not another's.
 *
 * @spec openspec/specs/dashboard-cascade-events/spec.md
 */
#[CoversClass(UserDeletionMappers::class)]
class UserDeletionMappersTest extends TestCase {
	/**
	 * Each mapper comes back from the bundle under the property it was given for.
	 *
	 * @return void
	 */
	public function testEachMapperIsExposedUnderItsOwnName(): void {
		$shares     = $this->createMock(DashboardShareMapper::class);
		$dashboards = $this->createMock(DashboardMapper::class);
		$placements = $this->createMock(WidgetPlacementMapper::class);

		$mappers = new UserDeletionMappers(shares: $shares, dashboards: $dashboards, placements: $placements);

		$this->assertSame(expected: $shares, actual: $mappers->shares);
		$this->assertSame(expected: $dashboards, actual: $mappers->dashboards);
		$this->assertSame(expected: $placements, actual: $mappers->placements);
	}//end testEachMapperIsExposedUnderItsOwnName()
}//end class
