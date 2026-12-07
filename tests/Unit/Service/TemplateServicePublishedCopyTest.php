<?php

/**
 * TemplateServicePublishedCopyTest
 *
 * A dashboard made from a template starts from the template's published
 * version: its name, description, grid and widgets (REQ-PUB-003).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\PlacementReader;
use OCA\LaunchPad\Service\TemplateService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests for a template copy taking the published version.
 *
 * @covers \OCA\LaunchPad\Service\TemplateService
 * @uses \OCA\LaunchPad\Db\Dashboard
 * @uses \OCA\LaunchPad\Service\UuidV4
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 * @uses \OCA\LaunchPad\Service\PlacementLayout
 */
class TemplateServicePublishedCopyTest extends TestCase {

	/**
	 * A copy takes the published name, grid and widgets, not the template's working copy.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function testACopyStartsFromThePublishedVersion(): void {
		$template = new Dashboard();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(4);
		$template->setUuid('tpl');
		$template->setName('Intranet (draft)');
		$template->setGridColumns(6);
		$template->setPermissionLevel(Dashboard::PERMISSION_ADD_ONLY);
		$published = new WidgetPlacement();
		$published->setId(13);
		$published->setWidgetId('news');
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$dashboards = $this->createMock(originalClassName: DashboardMapper::class);
		$dashboards->method('insert')->willReturnCallback(
			static function (Dashboard $dashboard): Dashboard {
				// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
				$dashboard->setId(12);
				return $dashboard;
			}
		);
		$placements = $this->createMock(originalClassName: WidgetPlacementMapper::class);
		$placements->expects($this->never())->method('findByDashboardId');
		$inserted = [];
		$placements->method('insert')->willReturnCallback(
			static function (WidgetPlacement $placement) use (&$inserted): WidgetPlacement {
				$inserted[] = $placement;
				return $placement;
			}
		);
		$reader = $this->createMock(originalClassName: PlacementReader::class);
		$reader->method('forTemplateCopy')->willReturn([$published]);
		$reader->method('dashboardFieldsForViewer')->willReturn(['name' => 'Intranet', 'gridColumns' => 12]);

		$service = new TemplateService(
			dashboardMapper: $dashboards,
			placementMapper: $placements,
			adminTemplateService: $this->createMock(originalClassName: AdminTemplateService::class),
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			reader: $reader,
		);

		$copy = $service->createDashboardFromTemplate(userId: 'alice', template: $template);

		$this->assertSame(expected: 'Intranet', actual: $copy->getName());
		$this->assertSame(expected: 12, actual: $copy->getGridColumns());
		$this->assertCount(expectedCount: 1, haystack: $inserted);
		$this->assertSame(expected: 'news', actual: $inserted[0]->getWidgetId());
		$this->assertSame(expected: 12, actual: $inserted[0]->getDashboardId());
	}//end testACopyStartsFromThePublishedVersion()
}//end class
