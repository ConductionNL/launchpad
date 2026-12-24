<?php

/**
 * DashboardVersionTextsTest
 *
 * A version restores a widget text with a value per language through the
 * split of its column and its language map (widget-texts-per-language task 7).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-7
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\DashboardVersionService;
use OCA\LaunchPad\Service\VersionStores;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the per-language texts in DashboardVersionService::hydratePlacement().
 *
 * @covers \OCA\LaunchPad\Service\DashboardVersionService
 * @uses \OCA\LaunchPad\Db\ContainerChildKeys
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 * @uses \OCA\LaunchPad\Service\Versions\SnapshotChangeDescriber
 * @uses \OCA\LaunchPad\Service\Versions\SnapshotFields
 * @uses \OCA\LaunchPad\Support\WidgetTexts
 * @uses \OCA\LaunchPad\Service\PlacementSnapshotFields
 * @uses \OCA\LaunchPad\Service\Versions\SnapshotDebounce
 */
class DashboardVersionTextsTest extends TestCase {

	/**
	 * A snapshot placement with a title and content in two languages comes back with both.
	 *
	 * @return void
	 */
	public function testRestoreKeepsBothLanguages(): void {
		$service = new DashboardVersionService(
			stores: $this->createMock(VersionStores::class),
			groupManager: $this->createMock(IGroupManager::class),
			cacheFactory: $this->createMock(ICacheFactory::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$placement = $service->hydratePlacement(placementData: [
			'widgetId' => 'header',
			'customTitle' => ['nl' => 'Welkom', 'en' => 'Welcome'],
			'content' => ['title' => ['nl' => 'Hallo', 'en' => 'Hello']],
		], dashboardId: 3);

		$this->assertNotNull($placement);
		$this->assertSame('Welkom', $placement->getCustomTitle());
		$this->assertSame(['nl' => 'Welkom', 'en' => 'Welcome'], $placement->jsonSerialize()['customTitle']);
		$this->assertSame(['nl' => 'Hallo', 'en' => 'Hello'], $placement->getContentArray()['title']);
	}//end testRestoreKeepsBothLanguages()
}//end class
