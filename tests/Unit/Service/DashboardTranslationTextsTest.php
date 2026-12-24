<?php

/**
 * DashboardTranslationTextsTest
 *
 * The Languages tab's server side: each language says how complete its widget
 * texts are, and removing a language removes its widget texts in the same
 * transaction (widget-texts-per-language task 6).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-6
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardTranslationService;
use OCA\LaunchPad\Service\PlacementTexts;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the completeness and the removal of a language's widget texts.
 */
#[CoversClass(\OCA\LaunchPad\Service\DashboardTranslationService::class)]
#[CoversClass(\OCA\LaunchPad\Service\PlacementTexts::class)]
#[UsesClass(\OCA\LaunchPad\Db\ContainerChildKeys::class)]
#[UsesClass(\OCA\LaunchPad\Db\Dashboard::class)]
#[UsesClass(\OCA\LaunchPad\Db\DashboardTranslation::class)]
#[UsesClass(\OCA\LaunchPad\Db\WidgetPlacement::class)]
#[UsesClass(\OCA\LaunchPad\Support\WidgetTexts::class)]
class DashboardTranslationTextsTest extends TestCase {

	/**
	 * The live placement: a header with Dutch and English titles and a Dutch-only subtitle.
	 *
	 * @var WidgetPlacement
	 */
	private WidgetPlacement $header;

	/**
	 * A language row.
	 *
	 * @param string $language The language.
	 * @param bool   $primary  Whether it is the primary.
	 *
	 * @return DashboardTranslation
	 */
	private static function row(string $language, bool $primary): DashboardTranslation {
		$row = new DashboardTranslation();
		$row->setId($primary ? 1 : 2);
		$row->setDashboardUuid('d-1');
		$row->setLanguageCode($language);
		$row->setIsPrimary((int)$primary);
		return $row;
	}//end row()

	/**
	 * The service over a dashboard with Dutch (primary) and English.
	 *
	 * @param DashboardTranslationMapper|null $translations The language rows, a default mock when null.
	 *
	 * @return DashboardTranslationService
	 */
	private function service(?DashboardTranslationMapper $translations=null): DashboardTranslationService {
		$this->header = new WidgetPlacement();
		$this->header->setWidgetId('header');
		$this->header->setContentArray(content: ['title' => ['nl' => 'Welkom', 'en' => 'Welcome'], 'subtitle' => 'Vandaag']);
		$placements = $this->createMock(WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturnCallback(fn (): array => [$this->header]);
		$dashboard = new Dashboard();
		$dashboard->setId(7);
		$dashboards = $this->createMock(DashboardMapper::class);
		$dashboards->method('findByUuid')->willReturn($dashboard);
		if ($translations === null) {
			$translations = $this->createMock(DashboardTranslationMapper::class);
		}

		$translations->method('findByDashboardUuid')->willReturn([self::row(language: 'nl', primary: true), self::row(language: 'en', primary: false)]);
		$translations->method('findPrimaryByDashboardUuid')->willReturn(self::row(language: 'nl', primary: true));
		$translations->method('findByDashboardUuidAndLanguage')->willReturn(self::row(language: 'en', primary: false));
		$translations->method('countByDashboardUuid')->willReturn(2);
		return new DashboardTranslationService(
			translationMapper: $translations,
			db: $this->createMock(IDBConnection::class),
			config: $this->createMock(IConfig::class),
			placementTexts: new PlacementTexts(placementMapper: $placements, dashboardMapper: $dashboards)
		);
	}//end service()

	/**
	 * English has 1 of 2 widget texts; Dutch all of them.
	 *
	 * @return void
	 */
	public function testCompleteness(): void {
		$rows = $this->service()->listVariantsWithCompleteness(dashboardUuid: 'd-1');

		$this->assertSame([2, 2], [$rows[0]['textsFilled'], $rows[0]['textsTotal']]);
		$this->assertSame([1, 2], [$rows[1]['textsFilled'], $rows[1]['textsTotal']]);
	}//end testCompleteness()

	/**
	 * Removing English leaves no English widget text.
	 *
	 * @return void
	 */
	public function testRemovingALanguageRemovesItsTexts(): void {
		$translations = $this->createMock(DashboardTranslationMapper::class);
		$translations->expects($this->once())->method('delete');
		$this->service(translations: $translations)->deleteVariant(dashboardUuid: 'd-1', languageCode: 'en');

		$this->assertSame('Welkom', $this->header->getContentArray()['title']);
	}//end testRemovingALanguageRemovesItsTexts()

	/**
	 * Without the placement texts every language reports 0 of 0.
	 *
	 * @return void
	 */
	public function testCompletenessWithoutPlacementTexts(): void {
		$translations = $this->createMock(DashboardTranslationMapper::class);
		$translations->method('findByDashboardUuid')->willReturn([self::row(language: 'nl', primary: true), self::row(language: 'en', primary: false)]);
		$service = new DashboardTranslationService(translationMapper: $translations, db: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class));

		$rows = $service->listVariantsWithCompleteness(dashboardUuid: 'd-1');

		$this->assertSame([[0, 0], [0, 0]], [[$rows[0]['textsFilled'], $rows[0]['textsTotal']], [$rows[1]['textsFilled'], $rows[1]['textsTotal']]]);
		$this->assertSame('en', $rows[1]['languageCode']);
	}//end testCompletenessWithoutPlacementTexts()

	/**
	 * A failed delete rolls the transaction back and rethrows, never commits.
	 *
	 * @return void
	 */
	public function testAFailedDeleteRollsBack(): void {
		$translations = $this->createMock(DashboardTranslationMapper::class);
		$translations->method('findByDashboardUuidAndLanguage')->willReturn(self::row(language: 'en', primary: false));
		$translations->method('countByDashboardUuid')->willReturn(2);
		$translations->method('delete')->willThrowException(new \RuntimeException('db gone'));
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->once())->method('rollBack');
		$db->expects($this->never())->method('commit');
		$service = new DashboardTranslationService(translationMapper: $translations, db: $db, config: $this->createMock(IConfig::class));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('db gone');
		$service->deleteVariant(dashboardUuid: 'd-1', languageCode: 'en');
	}//end testAFailedDeleteRollsBack()

	/**
	 * A patch with a description and a widget tree sets both, and leaves the name alone.
	 *
	 * @return void
	 */
	public function testUpdateVariantSetsDescriptionAndWidgetTree(): void {
		$row = self::row(language: 'en', primary: false);
		$row->setName('Kept');
		$translations = $this->createMock(DashboardTranslationMapper::class);
		$translations->method('findByDashboardUuidAndLanguage')->willReturn($row);
		$translations->expects($this->once())->method('update')->with($row)->willReturnArgument(0);
		$service = new DashboardTranslationService(translationMapper: $translations, db: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class));

		$updated = $service->updateVariant(dashboardUuid: 'd-1', languageCode: 'en', patch: ['description' => 'Intro', 'widgetTreeJson' => '{"a":1}']);

		$this->assertSame('Kept', $updated->getName());
		$this->assertSame('Intro', $updated->getDescription());
		$this->assertSame('{"a":1}', $updated->getWidgetTreeJson());
	}//end testUpdateVariantSetsDescriptionAndWidgetTree()
}//end class
