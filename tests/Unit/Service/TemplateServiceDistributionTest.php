<?php

/**
 * TemplateServiceDistributionTest
 *
 * Proves the Then clauses of "First-time user receives default template"
 * (REQ-TMPL-005) and the independence of a copy from its template (REQ-TMPL-006).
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
 * @spec openspec/specs/admin-templates/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\TemplateService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A user's first copy of a template, built without a publication reader.
 */
#[CoversClass(\OCA\LaunchPad\Service\TemplateService::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Service\UuidV4::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\PlacementLayout::class)]
class TemplateServiceDistributionTest extends TestCase {
	/** @var DashboardMapper&MockObject */
	private $dashboards;

	/** @var WidgetPlacementMapper&MockObject */
	private $placements;

	/** @var list<WidgetPlacement> */
	private array $inserted = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->inserted   = [];
		$this->dashboards = $this->createMock(DashboardMapper::class);
		$this->placements = $this->createMock(WidgetPlacementMapper::class);

		$this->dashboards->method('insert')->willReturnCallback(
			static function (Dashboard $dashboard): Dashboard {
				// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
				$dashboard->setId(42);
				return $dashboard;
			}
		);
		$this->placements->method('insert')->willReturnCallback(
			function (WidgetPlacement $placement): WidgetPlacement {
				$this->inserted[] = $placement;
				return $placement;
			}
		);
	}//end setUp()

	/**
	 * Build the default template with its placements, and stub the placement lookup.
	 *
	 * @return Dashboard
	 */
	private function defaultTemplate(): Dashboard {
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$template = new Dashboard();
		$template->setId(1);
		$template->setUuid('company');
		$template->setName('Company Dashboard');
		$template->setType(Dashboard::TYPE_ADMIN_TEMPLATE);
		$template->setIsDefault(1);
		$template->setGridColumns(12);
		$template->setPermissionLevel(Dashboard::PERMISSION_VIEW_ONLY);

		$rows = [];
		foreach ([[10, 'news', 0, 0, 6, 3, 1], [11, 'files', 6, 0, 6, 3, 0], [12, 'calendar', 0, 3, 12, 4, 1]] as [$id, $widget, $x, $y, $w, $h, $compulsory]) {
			$row = new WidgetPlacement();
			$row->setId($id);
			$row->setWidgetId($widget);
			$row->setGridX($x);
			$row->setGridY($y);
			$row->setGridWidth($w);
			$row->setGridHeight($h);
			$row->setIsCompulsory($compulsory);
			$rows[] = $row;
		}
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		$this->placements->method('findByDashboardId')->with(1)->willReturn($rows);

		return $template;
	}//end defaultTemplate()

	/**
	 * Scenario: First-time user receives default template.
	 *
	 * @return void
	 */
	public function testFirstCopyIsAnActiveUserDashboardBasedOnTheTemplate(): void {
		$template = $this->defaultTemplate();
		$this->dashboards->expects($this->once())->method('deactivateAllForUser')->with('alice');

		$copy = (new TemplateService(dashboardMapper: $this->dashboards, placementMapper: $this->placements))
			->createDashboardFromTemplate(userId: 'alice', template: $template);

		$this->assertSame(expected: Dashboard::TYPE_USER, actual: $copy->getType());
		$this->assertSame(expected: 'alice', actual: $copy->getUserId());
		$this->assertSame(expected: 1, actual: $copy->getBasedOnTemplate());
		$this->assertSame(expected: Dashboard::PERMISSION_VIEW_ONLY, actual: $copy->getPermissionLevel());
		$this->assertSame(expected: 1, actual: $copy->getIsActive());
		$this->assertSame(expected: 'Company Dashboard', actual: $copy->getName());
		$this->assertNotSame(expected: $template->getUuid(), actual: $copy->getUuid());
	}//end testFirstCopyIsAnActiveUserDashboardBasedOnTheTemplate()

	/**
	 * Scenario: the copy includes every placement with position, size and compulsory flag.
	 *
	 * @return void
	 */
	public function testCopyKeepsEveryPlacementWithItsPositionSizeAndCompulsoryFlag(): void {
		$template = $this->defaultTemplate();

		(new TemplateService(dashboardMapper: $this->dashboards, placementMapper: $this->placements))
			->createDashboardFromTemplate(userId: 'alice', template: $template);

		$this->assertCount(expectedCount: 3, haystack: $this->inserted);
		$byWidget = [];
		foreach ($this->inserted as $placement) {
			$byWidget[$placement->getWidgetId()] = $placement;
			$this->assertSame(expected: 42, actual: $placement->getDashboardId());
		}

		$this->assertSame(expected: [0, 0, 6, 3, 1], actual: [$byWidget['news']->getGridX(), $byWidget['news']->getGridY(), $byWidget['news']->getGridWidth(), $byWidget['news']->getGridHeight(), $byWidget['news']->getIsCompulsory()]);
		$this->assertSame(expected: [6, 0, 6, 3, 0], actual: [$byWidget['files']->getGridX(), $byWidget['files']->getGridY(), $byWidget['files']->getGridWidth(), $byWidget['files']->getGridHeight(), $byWidget['files']->getIsCompulsory()]);
		$this->assertSame(expected: [0, 3, 12, 4, 1], actual: [$byWidget['calendar']->getGridX(), $byWidget['calendar']->getGridY(), $byWidget['calendar']->getGridWidth(), $byWidget['calendar']->getGridHeight(), $byWidget['calendar']->getIsCompulsory()]);
	}//end testCopyKeepsEveryPlacementWithItsPositionSizeAndCompulsoryFlag()

	/**
	 * Scenario: Admin updates template after distribution (the copy is independent).
	 *
	 * @return void
	 */
	public function testCopyPlacementsAreNewRowsNotTheTemplateRows(): void {
		$template = $this->defaultTemplate();

		(new TemplateService(dashboardMapper: $this->dashboards, placementMapper: $this->placements))
			->createDashboardFromTemplate(userId: 'alice', template: $template);

		$sourceIds = [];
		foreach ($this->inserted as $placement) {
			$this->assertNull(actual: $placement->getId(), message: 'a copied placement is a new row');
			$sourceIds[] = $placement->getTemplatePlacementId();
		}

		sort($sourceIds);
		$this->assertSame(expected: [10, 11, 12], actual: $sourceIds);
	}//end testCopyPlacementsAreNewRowsNotTheTemplateRows()
}//end class
