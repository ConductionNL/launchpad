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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardLanguages;
use OCA\LaunchPad\Service\PlacementTexts;
use OCA\LaunchPad\Service\ReaderTexts;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PlacementTexts.
 */
#[CoversClass(\OCA\LaunchPad\Service\PlacementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Service\ReaderTexts::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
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
	 * After English is made primary, the header titled by the plain string
	 * "Welkom" holds `{nl: 'Welkom'}`, and both an English reader (fallback)
	 * and a Dutch reader read "Welkom".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/widget-texts-per-language/spec.md
	 */
	public function testAfterPromotionEveryReaderStillReadsThePinnedText(): void {
		$placement = self::header();
		[$service] = $this->service(placements: [$placement]);
		$service->pinPlainTexts(dashboardId: 1, oldPrimary: 'nl', newPrimary: 'en');

		$readers = new ReaderTexts(languages: $this->createMock(DashboardLanguages::class));
		$serialised = $placement->jsonSerialize();

		$this->assertSame(['nl' => 'Welkom'], $serialised['content']['title']);
		$this->assertSame('Welkom', $readers->placement(placement: $serialised, language: 'en', primary: 'en')['content']['title']);
		$this->assertSame('Welkom', $readers->placement(placement: $serialised, language: 'nl', primary: 'en')['content']['title']);
	}//end testAfterPromotionEveryReaderStillReadsThePinnedText()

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

	/**
	 * Without an old primary language there is nothing to pin, and nothing is read.
	 *
	 * @return void
	 */
	public function testPinWithoutAnOldPrimaryChangesNothing(): void {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->expects($this->never())->method('findByDashboardId');

		$this->assertSame(0, (new PlacementTexts(placementMapper: $mapper))->pinPlainTexts(dashboardId: 1, oldPrimary: '', newPrimary: 'en'));
	}//end testPinWithoutAnOldPrimaryChangesNothing()

	/**
	 * Removing a language keeps a map of the others, and empties a text that had only that language.
	 *
	 * @return void
	 */
	public function testRemoveLanguageKeepsOtherLanguagesAndEmptiesALoneOne(): void {
		$placement = self::header();
		$placement->setContentArray(content: [
			'title' => ['nl' => 'Welkom', 'en' => 'Welcome', 'de' => 'Willkommen'],
			'subtitle' => ['en' => 'Only English'],
		]);
		[$service] = $this->service(placements: [$placement]);

		$this->assertSame(1, $service->removeLanguage(dashboardId: 1, language: 'en', primary: 'nl'));
		$this->assertSame(['nl' => 'Welkom', 'de' => 'Willkommen'], $placement->getContentArray()['title']);
		$this->assertSame('', $placement->getContentArray()['subtitle']);
	}//end testRemoveLanguageKeepsOtherLanguagesAndEmptiesALoneOne()

	/**
	 * The uuid variants resolve the dashboard id and act on its placements.
	 *
	 * @return void
	 */
	public function testTheUuidVariantsActOnTheFoundDashboard(): void {
		$placement = self::header();
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->expects($this->exactly(3))->method('findByDashboardId')->with(42)->willReturn([$placement]);
		$dashboard = new Dashboard();
		$dashboard->setId(42);
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->expects($this->exactly(3))->method('findByUuid')->with('d-42')->willReturn($dashboard);
		$service = new PlacementTexts(placementMapper: $mapper, dashboardMapper: $dashboards);

		$this->assertSame(['filled' => 1, 'total' => 2], $service->countForDashboard(dashboardUuid: 'd-42', language: 'en', primary: 'nl'));
		$service->pinForDashboard(dashboardUuid: 'd-42', oldPrimary: 'nl', newPrimary: 'en');
		$this->assertSame(['nl' => 'Welkom'], $placement->getContentArray()['title']);
		$service->removeForDashboard(dashboardUuid: 'd-42', language: 'nl', primary: 'en');
		$this->assertSame('', $placement->getContentArray()['title']);
	}//end testTheUuidVariantsActOnTheFoundDashboard()

	/**
	 * An unknown dashboard, or no dashboard mapper, means nothing is read and nothing counted.
	 *
	 * @return void
	 */
	public function testTheUuidVariantsDoNothingWithoutADashboard(): void {
		$mapper = $this->createMock(WidgetPlacementMapper::class);
		$mapper->expects($this->never())->method('findByDashboardId');
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));

		foreach ([new PlacementTexts(placementMapper: $mapper, dashboardMapper: $dashboards), new PlacementTexts(placementMapper: $mapper)] as $service) {
			$service->pinForDashboard(dashboardUuid: 'nope', oldPrimary: 'nl', newPrimary: 'en');
			$service->removeForDashboard(dashboardUuid: 'nope', language: 'en', primary: 'nl');
			$this->assertSame(['filled' => 0, 'total' => 0], $service->countForDashboard(dashboardUuid: 'nope', language: 'en', primary: 'nl'));
		}
	}//end testTheUuidVariantsDoNothingWithoutADashboard()
}//end class
