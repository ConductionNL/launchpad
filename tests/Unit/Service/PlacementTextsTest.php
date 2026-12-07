<?php

/**
 * PlacementTextsTest
 *
 * Dashboard-wide rewrites of the widget texts: a promotion pins plain strings
 * to the old primary (REQ-WTL-002), removing a language drops its values and
 * the completeness count (REQ-WTL-006).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\PlacementTexts;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PlacementTexts.
 *
 * @covers \OCA\LaunchPad\Service\PlacementTexts
 * @uses \OCA\LaunchPad\Db\ContainerChildKeys
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 * @uses \OCA\LaunchPad\Support\WidgetTexts
 */
class PlacementTextsTest extends TestCase {

	/**
	 * A header titled "Welkom" with an English title in its chrome.
	 *
	 * @return WidgetPlacement
	 */
	private static function header(): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setWidgetId('header');
		$placement->setContentArray(content: ['title' => 'Welkom', 'subtitle' => '', 'backgroundImageUrl' => 'https://example.org/a.png']);
		$placement->setColumnText(field: 'customTitle', value: ['nl' => 'Kop', 'en' => 'Heading'], primary: 'nl');
		return $placement;
	}//end header()

	/**
	 * The service over a mapper that holds the given placements.
	 *
	 * @param list<WidgetPlacement> $placements The placements.
	 *
	 * @return array{0: PlacementTexts, 1: WidgetPlacementMapper&\PHPUnit\Framework\MockObject\MockObject}
	 */
	private function service(array $placements): array {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->method('findByDashboardId')->willReturn($placements);
		return [new PlacementTexts(placementMapper: $mapper), $mapper];
	}//end service()

	/**
	 * Promotion keeps every text in its language.
	 *
	 * @return void
	 */
	public function testPinPlainTexts(): void {
		$placement = self::header();
		[$service, $mapper] = $this->service(placements: [$placement]);
		$mapper->expects($this->once())->method('update');

		$this->assertSame(1, $service->pinPlainTexts(dashboardId: 1, oldPrimary: 'nl', newPrimary: 'en'));
		$this->assertSame(['nl' => 'Welkom'], $placement->getContentArray()['title']);
		$this->assertSame('', $placement->getContentArray()['subtitle']);
		$this->assertSame('https://example.org/a.png', $placement->getContentArray()['backgroundImageUrl']);
		$this->assertSame('Heading', $placement->getCustomTitle());
		$this->assertSame(['nl' => 'Kop', 'en' => 'Heading'], $placement->columnText(field: 'customTitle'));
	}//end testPinPlainTexts()

	/**
	 * A second pin changes nothing.
	 *
	 * @return void
	 */
	public function testPinIsIdempotent(): void {
		$placement = self::header();
		[$service] = $this->service(placements: [$placement]);
		$service->pinPlainTexts(dashboardId: 1, oldPrimary: 'nl', newPrimary: 'en');

		$this->assertSame(0, $service->pinPlainTexts(dashboardId: 1, oldPrimary: 'nl', newPrimary: 'en'));
	}//end testPinIsIdempotent()

	/**
	 * Removing English leaves no English value.
	 *
	 * @return void
	 */
	public function testRemoveLanguage(): void {
		$placement = self::header();
		$placement->setContentArray(content: ['title' => ['nl' => 'Welkom', 'en' => 'Welcome']]);
		[$service] = $this->service(placements: [$placement]);

		$this->assertSame(1, $service->removeLanguage(dashboardId: 1, language: 'en', primary: 'nl'));
		$this->assertSame('Welkom', $placement->getContentArray()['title']);
		$this->assertSame('Kop', $placement->columnText(field: 'customTitle'));
		$this->assertNull($placement->getTextTranslations());
	}//end testRemoveLanguage()

	/**
	 * The count covers content and column texts with a primary value.
	 *
	 * @return void
	 */
	public function testCount(): void {
		$placement = self::header();
		[$service] = $this->service(placements: [$placement]);

		$this->assertSame(['filled' => 1, 'total' => 2], $service->count(dashboardId: 1, language: 'en', primary: 'nl'));
		$this->assertSame(['filled' => 2, 'total' => 2], $service->count(dashboardId: 1, language: 'nl', primary: 'nl'));
	}//end testCount()
}//end class
