<?php

/**
 * InstanceNcWidgets Test
 *
 * A screen or public link leaves out a Nextcloud widget the instance does not
 * have and widens the rest of its row, as the dashboard page does.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\InstanceNcWidgets;
use OCP\Dashboard\IManager;
use OCP\Dashboard\IWidget;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for InstanceNcWidgets.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */
class InstanceNcWidgetsTest extends TestCase {
	/**
	 * The service over a registry holding the given widget ids.
	 *
	 * @param list<string> $ids The registered widget ids.
	 *
	 * @return InstanceNcWidgets The service.
	 */
	private function over(array $ids): InstanceNcWidgets {
		$widgets = [];
		foreach ($ids as $id) {
			$widgets[$id] = $this->createMock(originalClassName: IWidget::class);
		}

		$manager = $this->createMock(originalClassName: IManager::class);
		$manager->method('getWidgets')->willReturn($widgets);
		return new InstanceNcWidgets(dashboards: $manager);
	}//end over()

	/**
	 * A row of Unread mail, Calendar today and Pick up where you left off.
	 *
	 * @return list<array<string, mixed>> The serialised placements.
	 */
	private static function row(): array {
		return [
			['id' => 1, 'widgetId' => 'nc-widget', 'gridX' => 0, 'gridY' => 7, 'gridWidth' => 4, 'gridHeight' => 7, 'content' => ['widgetId' => 'mail-unread']],
			['id' => 2, 'widgetId' => 'calendar', 'gridX' => 4, 'gridY' => 7, 'gridWidth' => 4, 'gridHeight' => 7, 'content' => []],
			['id' => 3, 'widgetId' => 'nc-widget', 'gridX' => 8, 'gridY' => 7, 'gridWidth' => 4, 'gridHeight' => 7, 'content' => ['widgetId' => 'recommendations']],
		];
	}//end row()

	/**
	 * Without the Mail app Unread mail is left out and the row widens.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md#requirement-req-kiosk-009-a-widget-that-needs-a-login-shows-its-sign-in-state-on-a-screen
	 */
	public function testAWidgetTheInstanceDoesNotHaveIsLeftOutAndItsRowWidens(): void {
		$shown = $this->over(ids: ['activity', 'recommendations'])->without(placements: self::row());

		self::assertSame(
			expected: [[2, 0, 6], [3, 6, 6]],
			actual: array_map(static fn (array $p): array => [$p['id'], $p['gridX'], $p['gridWidth']], $shown)
		);
	}//end testAWidgetTheInstanceDoesNotHaveIsLeftOutAndItsRowWidens()

	/**
	 * Every widget the instance has stays, and an empty registry leaves
	 * nothing out.
	 *
	 * @return void
	 */
	public function testKnownWidgetsAndAnEmptyRegistryLeaveTheRowAsItIs(): void {
		self::assertSame(expected: self::row(), actual: $this->over(ids: ['mail-unread', 'recommendations'])->without(placements: self::row()));
		self::assertSame(expected: self::row(), actual: $this->over(ids: [])->without(placements: self::row()));
	}//end testKnownWidgetsAndAnEmptyRegistryLeaveTheRowAsItIs()
}//end class
