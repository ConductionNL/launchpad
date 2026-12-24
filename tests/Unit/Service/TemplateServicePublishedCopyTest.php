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
use OCA\LaunchPad\Service\PlacementReader;
use OCA\LaunchPad\Service\TemplateService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for a template copy taking the published version.
 */
#[CoversClass(\OCA\LaunchPad\Service\TemplateService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\UuidV4::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementLayout::class)]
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
			reader: $reader,
		);

		$copy = $service->createDashboardFromTemplate(userId: 'alice', template: $template);

		$this->assertSame(expected: 'Intranet', actual: $copy->getName());
		$this->assertSame(expected: 12, actual: $copy->getGridColumns());
		$this->assertCount(expectedCount: 1, haystack: $inserted);
		$this->assertSame(expected: 'news', actual: $inserted[0]->getWidgetId());
		$this->assertSame(expected: 12, actual: $inserted[0]->getDashboardId());
	}//end testACopyStartsFromThePublishedVersion()

	/**
	 * A copy carries the tile columns and the acknowledgement requirement of its template placement.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-template-rollout-choices/specs/admin-templates/spec.md#requirement-req-resync-007-merge-leaves-a-widget-where-the-person-put-it
	 */
	public function testACopyCarriesTileAndAcknowledgementFields(): void {
		$template = new Dashboard();
		$source = new WidgetPlacement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template->setId(4);
		$template->setUuid('tpl');
		$template->setName('Intranet');
		$template->setGridColumns(6);
		$template->setPermissionLevel(Dashboard::PERMISSION_ADD_ONLY);
		$source->setId(13);
		$source->setWidgetId('tile-a');
		$source->setTileType('link');
		$source->setTileTitle('Handbook');
		$source->setTileIcon('book');
		$source->setTileIconType('class');
		$source->setTileBackgroundColor('#112233');
		$source->setTileTextColor('#ffffff');
		$source->setTileLinkType('url');
		$source->setTileLinkValue('https://example.test/handbook');
		$source->setRequiresAcknowledgement(1);
		$source->setAcknowledgementPrompt('I have read this');
		$source->setAcknowledgementDeadline('2026-12-31');
		$source->setReacknowledgeOnChange(1);
		$source->setAcknowledgementContentVersion(3);
		$source->setAnnouncementKey('key-1');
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
		$placements->method('findByDashboardId')->willReturn([$source]);
		$inserted = [];
		$placements->method('insert')->willReturnCallback(
			static function (WidgetPlacement $placement) use (&$inserted): WidgetPlacement {
				$inserted[] = $placement;
				return $placement;
			}
		);

		$service = new TemplateService(dashboardMapper: $dashboards, placementMapper: $placements);
		$service->createDashboardFromTemplate(userId: 'alice', template: $template);

		$this->assertCount(expectedCount: 1, haystack: $inserted);
		$copy = $inserted[0];
		$this->assertSame(expected: 'link', actual: $copy->getTileType());
		$this->assertSame(expected: 'Handbook', actual: $copy->getTileTitle());
		$this->assertSame(expected: 'book', actual: $copy->getTileIcon());
		$this->assertSame(expected: 'class', actual: $copy->getTileIconType());
		$this->assertSame(expected: '#112233', actual: $copy->getTileBackgroundColor());
		$this->assertSame(expected: '#ffffff', actual: $copy->getTileTextColor());
		$this->assertSame(expected: 'url', actual: $copy->getTileLinkType());
		$this->assertSame(expected: 'https://example.test/handbook', actual: $copy->getTileLinkValue());
		$this->assertSame(expected: 1, actual: $copy->getRequiresAcknowledgement());
		$this->assertSame(expected: 'I have read this', actual: $copy->getAcknowledgementPrompt());
		$this->assertSame(expected: '2026-12-31', actual: $copy->getAcknowledgementDeadline());
		$this->assertSame(expected: 1, actual: $copy->getReacknowledgeOnChange());
		$this->assertSame(expected: 3, actual: $copy->getAcknowledgementContentVersion());
		$this->assertSame(expected: 'key-1', actual: $copy->getAnnouncementKey());
		$this->assertSame(expected: 13, actual: $copy->getTemplatePlacementId());
	}//end testACopyCarriesTileAndAcknowledgementFields()
}//end class
