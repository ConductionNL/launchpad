<?php

/**
 * PlacedWidgetTest
 *
 * Unit tests for the PlacedWidget value object the placement-level
 * permission checks read.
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
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacedWidget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PlacedWidget.
 *
 * @spec openspec/specs/permissions/spec.md
 */
#[CoversClass(\OCA\LaunchPad\Service\PlacedWidget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
class PlacedWidgetTest extends TestCase {

	/**
	 * It exposes the placement and the dashboard it was built with, unchanged.
	 *
	 * @return void
	 */
	public function testExposesPlacementAndDashboard(): void {
		$placement = new WidgetPlacement();
		$dashboard = new Dashboard();

		$placed = new PlacedWidget(placement: $placement, dashboard: $dashboard);

		$this->assertSame(expected: $placement, actual: $placed->placement);
		$this->assertSame(expected: $dashboard, actual: $placed->dashboard);
	}//end testExposesPlacementAndDashboard()

	/**
	 * Its properties are read-only.
	 *
	 * @return void
	 */
	public function testPropertiesAreReadOnly(): void {
		$placed = new PlacedWidget(placement: new WidgetPlacement(), dashboard: new Dashboard());

		$this->expectException(exception: \Error::class);
		// @phpstan-ignore-next-line assign.readOnlyProperty
		$placed->placement = new WidgetPlacement();
	}//end testPropertiesAreReadOnly()
}//end class
