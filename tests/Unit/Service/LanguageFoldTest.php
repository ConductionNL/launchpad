<?php

/**
 * LanguageFoldTest
 *
 * The per-language widget tree copies fold into the one tree without losing a
 * text, and a second run changes nothing (widget-texts-per-language task 4).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/widget-texts-per-language/tasks.md#task-4
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslation;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\LanguageFold;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Tests for LanguageFold.
 *
 * @covers \OCA\LaunchPad\Service\LanguageFold
 * @covers \OCA\LaunchPad\Support\WidgetTexts
 * @uses \OCA\LaunchPad\Db\ContainerChildKeys
 * @uses \OCA\LaunchPad\Db\Dashboard
 * @uses \OCA\LaunchPad\Db\DashboardTranslation
 * @uses \OCA\LaunchPad\Db\WidgetPlacement
 * @uses \OCA\LaunchPad\Support\FoldTexts
 */
class LanguageFoldTest extends TestCase {

	/**
	 * The live placements of the dashboard.
	 *
	 * @var list<WidgetPlacement>
	 */
	private array $live = [];

	/**
	 * A language row.
	 *
	 * @param string      $language The language.
	 * @param bool        $primary  Whether it is the primary.
	 * @param string|null $tree     Its widget tree copy.
	 *
	 * @return DashboardTranslation
	 */
	private static function row(string $language, bool $primary, ?string $tree): DashboardTranslation {
		$row = new DashboardTranslation();
		$row->setDashboardUuid('d-1');
		$row->setLanguageCode($language);
		$row->setIsPrimary((int)$primary);
		$row->setWidgetTreeJson($tree);
		return $row;
	}//end row()

	/**
	 * A live header placement with the given id and title.
	 *
	 * @param int    $id    The id.
	 * @param string $title The Dutch title.
	 *
	 * @return WidgetPlacement
	 */
	private static function header(int $id, string $title): WidgetPlacement {
		$placement = new WidgetPlacement();
		$placement->setId($id);
		$placement->setDashboardId(7);
		$placement->setWidgetId('header');
		$placement->setGridY(0);
		$placement->setGridHeight(2);
		$placement->setContentArray(content: ['title' => $title, 'backgroundImageUrl' => 'https://example.org/a.png']);
		return $placement;
	}//end header()

	/**
	 * The fold over a dashboard with the given copy in English.
	 *
	 * @param string $copy The English row's tree copy.
	 * @param bool   $gone Whether the dashboard no longer exists.
	 *
	 * @return LanguageFold
	 */
	private function fold(string $copy, bool $gone=false): LanguageFold {
		$translations = $this->createMock(DashboardTranslationMapper::class);
		$translations->method('findWithWidgetTree')->willReturn([self::row(language: 'nl', primary: true, tree: '[]'), self::row(language: 'en', primary: false, tree: $copy)]);
		$translations->method('findPrimaryByDashboardUuid')->willReturn(self::row(language: 'nl', primary: true, tree: null));
		$dashboard = new Dashboard();
		$dashboard->setId(7);
		$dashboards = $this->createMock(DashboardMapper::class);
		if ($gone === true) {
			$dashboards->method('findByUuid')->willThrowException(new DoesNotExistException('gone'));
		} else {
			$dashboards->method('findByUuid')->willReturn($dashboard);
		}

		$placements = $this->createMock(WidgetPlacementMapper::class);
		$placements->method('findByDashboardId')->willReturnCallback(fn (): array => $this->live);
		$placements->method('insert')->willReturnCallback(function (WidgetPlacement $placement): WidgetPlacement {
			$placement->setId(100 + count($this->live));
			$this->live[] = $placement;
			return $placement;
		});
		return new LanguageFold(translations: $translations, dashboards: $dashboards, placements: $placements);
	}//end fold()

	/**
	 * A text that differs becomes the language's value; a second run changes nothing.
	 *
	 * @return void
	 */
	public function testDifferingTextsFoldOnce(): void {
		$this->live = [self::header(id: 1, title: 'Welkom')];
		$fold       = $this->fold(copy: (string)json_encode([['id' => 1, 'widgetId' => 'header', 'customTitle' => 'Top', 'content' => ['title' => 'Welcome', 'backgroundImageUrl' => 'https://example.org/b.png']]]));

		$report = $fold->foldAll();
		$this->assertSame(2, $report[0]['folded']);
		$this->assertSame(['nl' => 'Welkom', 'en' => 'Welcome'], $this->live[0]->getContentArray()['title']);
		$this->assertSame('https://example.org/a.png', $this->live[0]->getContentArray()['backgroundImageUrl']);
		$this->assertSame(['en' => 'Top'], $this->live[0]->columnText(field: 'customTitle'));

		$again = $fold->foldAll();
		$this->assertSame(0, $again[0]['folded']);
		$this->assertSame(0, $again[0]['appended']);
	}//end testDifferingTextsFoldOnce()

	/**
	 * Identical texts add nothing.
	 *
	 * @return void
	 */
	public function testIdenticalTextsAddNothing(): void {
		$this->live = [self::header(id: 1, title: 'Welkom')];
		$report     = $this->fold(copy: (string)json_encode(['placements' => [['id' => 1, 'widgetId' => 'header', 'content' => ['title' => 'Welkom']]]]))->foldAll();

		$this->assertSame(0, $report[0]['folded']);
		$this->assertSame('Welkom', $this->live[0]->getContentArray()['title']);
	}//end testIdenticalTextsAddNothing()

	/**
	 * A widget only in the English copy is appended hidden, named, and only once.
	 *
	 * @return void
	 */
	public function testUnmatchedWidgetIsAppendedHidden(): void {
		$this->live = [self::header(id: 1, title: 'Welkom')];
		$fold       = $this->fold(copy: (string)json_encode([['id' => 55, 'widgetId' => 'text', 'customTitle' => 'Notice', 'content' => ['text' => 'Only in English']]]));

		$report = $fold->foldAll();
		$this->assertSame(1, $report[0]['appended']);
		$this->assertStringContainsString('en text Notice', LanguageFold::reportLine(line: $report[0]));
		$added = $this->live[1];
		$this->assertSame(0, $added->getIsVisible());
		$this->assertSame(['en' => 'Only in English'], $added->getContentArray()['text']);
		$this->assertSame(2, $added->getGridY());

		$again = $fold->foldAll();
		$this->assertSame(0, $again[0]['appended']);
		$this->assertCount(2, $this->live);
	}//end testUnmatchedWidgetIsAppendedHidden()

	/**
	 * A widget appended by a fold into another language is not this copy's:
	 * the English copy is appended beside it.
	 *
	 * @return void
	 */
	public function testAWidgetFoldedFromAnotherLanguageIsNotMatched(): void {
		$german = new WidgetPlacement();
		$german->setId(2);
		$german->setDashboardId(7);
		$german->setWidgetId('text');
		$german->setContentArray(content: ['text' => ['de' => 'Nur auf Deutsch'], LanguageFold::FOLDED_FROM => ['language' => 'de', 'id' => '55']]);
		$this->live = [self::header(id: 1, title: 'Welkom'), $german];
		$fold       = $this->fold(copy: (string)json_encode([['id' => 55, 'widgetId' => 'text', 'customTitle' => 'Notice', 'content' => ['text' => 'Only in English']]]));

		$this->assertSame(1, $fold->foldAll()[0]['appended']);
		$this->assertCount(3, $this->live);
	}//end testAWidgetFoldedFromAnotherLanguageIsNotMatched()

	/**
	 * A dry run writes nothing.
	 *
	 * @return void
	 */
	public function testDryRunWritesNothing(): void {
		$this->live = [self::header(id: 1, title: 'Welkom')];
		$report     = $this->fold(copy: (string)json_encode([['id' => 1, 'widgetId' => 'header', 'content' => ['title' => 'Welcome']]]))->foldAll(dryRun: true);

		$this->assertSame(1, $report[0]['folded']);
		$this->assertStringEndsWith('[dry run]', LanguageFold::reportLine(line: $report[0], dryRun: true));
	}//end testDryRunWritesNothing()
	/**
	 * A copy whose dashboard is gone is left out of the report and writes nothing.
	 *
	 * @return void
	 */
	public function testACopyOfAGoneDashboardIsSkipped(): void {
		$this->live = [self::header(id: 1, title: 'Welkom')];
		$report     = $this->fold(copy: (string)json_encode([['id' => 1, 'widgetId' => 'header', 'content' => ['title' => 'Welcome']]]), gone: true)->foldAll();

		$this->assertSame([], $report);
		$this->assertSame('Welkom', $this->live[0]->getContentArray()['title']);
	}//end testACopyOfAGoneDashboardIsSkipped()

	/**
	 * A copy without a matching id is matched by the live widget's content uuid.
	 *
	 * @return void
	 */
	public function testACopyIsMatchedByItsContentUuid(): void {
		$live = self::header(id: 1, title: 'Welkom');
		$live->setContentArray(content: ['uuid' => 'w-1', 'title' => 'Welkom']);
		$this->live = [$live];
		$report     = $this->fold(copy: (string)json_encode([['id' => 99, 'uuid' => 'w-1', 'widgetId' => 'header', 'content' => ['title' => 'Welcome']]]))->foldAll();

		$this->assertSame([1, 0], [$report[0]['folded'], $report[0]['appended']]);
		$this->assertSame(['nl' => 'Welkom', 'en' => 'Welcome'], $this->live[0]->getContentArray()['title']);
		$this->assertCount(1, $this->live);
	}//end testACopyIsMatchedByItsContentUuid()

	/**
	 * A text the live widget does not carry is not added to it.
	 *
	 * @return void
	 */
	public function testATextTheLiveWidgetLacksIsNotFolded(): void {
		$live = self::header(id: 1, title: 'Welkom');
		$live->setContentArray(content: ['backgroundImageUrl' => 'https://example.org/a.png']);
		$this->live = [$live];
		$report     = $this->fold(copy: (string)json_encode([['id' => 1, 'widgetId' => 'header', 'content' => ['title' => 'Welcome']]]))->foldAll();

		$this->assertSame(0, $report[0]['folded']);
		$this->assertArrayNotHasKey('title', $this->live[0]->getContentArray());
	}//end testATextTheLiveWidgetLacksIsNotFolded()

	/**
	 * An appended widget keeps an empty text as it is, not as a language value.
	 *
	 * @return void
	 */
	public function testAnAppendedWidgetKeepsAnEmptyText(): void {
		$this->live = [self::header(id: 1, title: 'Welkom')];
		$report     = $this->fold(copy: (string)json_encode([['id' => 55, 'widgetId' => 'text', 'content' => ['text' => '']]]))->foldAll();

		$this->assertSame(1, $report[0]['appended']);
		$this->assertSame('', $this->live[1]->getContentArray()['text']);
	}//end testAnAppendedWidgetKeepsAnEmptyText()
}//end class
