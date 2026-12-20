<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\DashboardWidgetRegistry;
use OCA\LaunchPad\Service\ShippedTemplatePlatform;
use OCP\Dashboard\IManager;
use OCP\Dashboard\IWidget;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * Which dashboard widgets the shipped templates find registered, read
 * without loading every widget's script into the page being rendered.
 *
 * @spec openspec/specs/admin-templates/spec.md
 */
class ShippedTemplatePlatformTest extends TestCase {
	/**
	 * A widget with an id.
	 *
	 * @param string $id The widget id.
	 *
	 * @return IWidget The widget.
	 */
	private function widget(string $id): IWidget {
		$widget = $this->createMock(IWidget::class);
		$widget->method('getId')->willReturn($id);

		return $widget;
	}//end widget()

	/**
	 * The registry lists the widgets, so IManager::getWidgets() (which runs
	 * load() on every widget and adds its script to the page) is never called.
	 *
	 * @return void
	 */
	public function testTheWidgetsAreReadWithoutLoadingThem(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('getWidgets');
		$registry = $this->createMock(DashboardWidgetRegistry::class);
		$registry->method('widgetsWithoutLoading')->willReturn([$this->widget('recommendations'), $this->widget('activity')]);

		$platform = new ShippedTemplatePlatform(dashboardMgr: $manager, groupManager: $this->createMock(IGroupManager::class), widgetRegistry: $registry);

		$this->assertSame(['recommendations' => true, 'activity' => true], $platform->registeredWidgetIds());
	}//end testTheWidgetsAreReadWithoutLoadingThem()

	/**
	 * A registry that cannot read the widgets without loading them answers
	 * null; then the manager is asked.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegistryFallsBackToTheManager(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->once())->method('getWidgets')->willReturn(['notes' => $this->widget('notes')]);
		$registry = $this->createMock(DashboardWidgetRegistry::class);
		$registry->method('widgetsWithoutLoading')->willReturn(null);

		$platform = new ShippedTemplatePlatform(dashboardMgr: $manager, groupManager: $this->createMock(IGroupManager::class), widgetRegistry: $registry);

		$this->assertSame(['notes' => true], $platform->registeredWidgetIds());
	}//end testAnUnreadableRegistryFallsBackToTheManager()
}//end class
