<?php

/**
 * UnavailableNcWidgetsTest
 *
 * #3439 (REQ-WDG-074): the first paint leaves out a Nextcloud widget the
 * reader's catalogue does not list, and its row closes up, the way
 * src/utils/unavailableNcWidgets.js does on the page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintShell;
use OCA\LaunchPad\Service\UnavailableNcWidgets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UnavailableNcWidgets.
 */
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintBanner::class)]
#[CoversClass(\OCA\LaunchPad\Service\UnavailableNcWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintShell::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintProse::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintAnnouncement::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintFill::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGridEngine::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintNotices::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintPhoneNotice::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintRowShare::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintContentRules::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintHeader::class)]
class UnavailableNcWidgetsTest extends TestCase {

	/**
	 * A placement in the start page's "At work today" row.
	 *
	 * @param int                  $id       The id.
	 * @param string               $widgetId The type.
	 * @param int                  $gridX    The column.
	 * @param int                  $width    The width.
	 * @param array<string, mixed> $content  The content.
	 *
	 * @return array<string, mixed>
	 */
	private static function place(int $id, string $widgetId, int $gridX, int $width, array $content=[]): array {
		return [
			'id'         => $id,
			'widgetId'   => $widgetId,
			'gridX'      => $gridX,
			'gridY'      => 7,
			'gridWidth'  => $width,
			'gridHeight' => 7,
			'content'    => $content,
		];
	}//end place()

	/**
	 * The start page's row: Unread mail, Calendar today, Pick up where you left off.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function startRow(): array {
		return [
			self::place(id: 2, widgetId: 'nc-widget', gridX: 0, width: 4, content: ['widgetId' => 'mail-unread']),
			self::place(id: 3, widgetId: 'calendar', gridX: 4, width: 4),
			self::place(id: 4, widgetId: 'recent-work', gridX: 8, width: 4),
		];
	}//end startRow()

	/**
	 * Without Mail, Unread mail is left out and its neighbours take 6 columns each.
	 *
	 * @return void
	 */
	public function testLeavesOutAMissingWidgetAndClosesTheRow(): void {
		$shown = UnavailableNcWidgets::without(placements: self::startRow(), catalogue: [['id' => 'recommendations']]);

		$this->assertSame(
			expected: [[3, 0, 6], [4, 6, 6]],
			actual: array_map(static fn (array $p): array => [$p['id'], $p['gridX'], $p['gridWidth']], $shown)
		);
	}//end testLeavesOutAMissingWidgetAndClosesTheRow()

	/**
	 * A widget the catalogue lists stays, and so does everything with an empty catalogue.
	 *
	 * @return void
	 */
	public function testKeepsListedWidgetsAndAllWithAnUnknownCatalogue(): void {
		$listed = UnavailableNcWidgets::without(placements: self::startRow(), catalogue: [['id' => 'mail-unread']]);
		$this->assertSame(expected: self::startRow(), actual: $listed);
		$this->assertSame(expected: self::startRow(), actual: UnavailableNcWidgets::without(placements: self::startRow(), catalogue: []));
	}//end testKeepsListedWidgetsAndAllWithAnUnknownCatalogue()

	/**
	 * An odd width is shared out without a gap or overflow; a row with a gap keeps its widths.
	 *
	 * @return void
	 */
	public function testSharesOddWidthsAndLeavesAGappedRow(): void {
		$row = [
			self::place(id: 2, widgetId: 'nc-widget', gridX: 0, width: 3, content: ['widgetId' => 'gone']),
			self::place(id: 3, widgetId: 'a', gridX: 3, width: 3),
			self::place(id: 4, widgetId: 'b', gridX: 6, width: 3),
			self::place(id: 5, widgetId: 'c', gridX: 9, width: 3),
		];
		$shown = UnavailableNcWidgets::without(placements: $row, catalogue: [['id' => 'other']]);
		$this->assertSame(expected: [[0, 4], [4, 4], [8, 4]], actual: array_map(static fn (array $p): array => [$p['gridX'], $p['gridWidth']], $shown));

		$gapped = [
			self::place(id: 2, widgetId: 'nc-widget', gridX: 0, width: 4, content: ['widgetId' => 'gone']),
			self::place(id: 3, widgetId: 'calendar', gridX: 6, width: 4),
		];
		$shown  = UnavailableNcWidgets::without(placements: $gapped, catalogue: [['id' => 'other']]);
		$this->assertSame(expected: [[3, 6, 4]], actual: array_map(static fn (array $p): array => [$p['id'], $p['gridX'], $p['gridWidth']], $shown));
	}//end testSharesOddWidthsAndLeavesAGappedRow()

	/**
	 * Columns that do not divide evenly go to the widget with the largest fraction, the leftmost on a tie.
	 *
	 * @return void
	 */
	public function testALeftOverColumnGoesToTheLargestFractionLeftmostOnATie(): void {
		$row = [
			self::place(id: 2, widgetId: 'nc-widget', gridX: 0, width: 4, content: ['widgetId' => 'gone']),
			self::place(id: 3, widgetId: 'a', gridX: 4, width: 3),
			self::place(id: 4, widgetId: 'b', gridX: 7, width: 3),
			self::place(id: 5, widgetId: 'c', gridX: 10, width: 2),
		];

		$shown = UnavailableNcWidgets::without(placements: $row, catalogue: [['id' => 'other']]);

		$this->assertSame(
			expected: [[3, 0, 5], [4, 5, 4], [5, 9, 3]],
			actual: array_map(static fn (array $p): array => [$p['id'], $p['gridX'], $p['gridWidth']], $shown)
		);
	}//end testALeftOverColumnGoesToTheLargestFractionLeftmostOnATie()

	/**
	 * A row that starts after column 0 closes up from where it started, and another row is left alone.
	 *
	 * @return void
	 */
	public function testARowClosesUpFromItsOwnStartAndLeavesOtherRowsAlone(): void {
		$otherRow = ['id' => 9, 'widgetId' => 'other', 'gridX' => 5, 'gridY' => 0, 'gridWidth' => 3, 'gridHeight' => 7, 'content' => []];
		$row      = [
			self::place(id: 2, widgetId: 'nc-widget', gridX: 4, width: 4, content: ['widgetId' => 'gone']),
			self::place(id: 3, widgetId: 'a', gridX: 8, width: 4),
			$otherRow,
		];
		$shown    = UnavailableNcWidgets::without(placements: $row, catalogue: [['id' => 'other']]);

		$this->assertSame(
			expected: [[3, 4, 8], [9, 5, 3]],
			actual: array_map(static fn (array $p): array => [$p['id'], $p['gridX'], $p['gridWidth']], $shown)
		);
	}//end testARowClosesUpFromItsOwnStartAndLeavesOtherRowsAlone()

	/**
	 * A missing or string grid value reads as gridY 0, gridHeight 1 and an
	 * integer, the same as src/utils/unavailableNcWidgets.js.
	 *
	 * @return void
	 */
	public function testReadsAMissingOrStringGridValueLikeThePage(): void {
		$row   = [
			['id' => 2, 'widgetId' => 'nc-widget', 'gridX' => 0, 'gridWidth' => 6, 'content' => ['widgetId' => 'gone']],
			['id' => 3, 'widgetId' => 'calendar', 'gridX' => '6', 'gridY' => 0, 'gridWidth' => '6', 'gridHeight' => 1, 'content' => []],
		];
		$shown = UnavailableNcWidgets::without(placements: $row, catalogue: [['id' => 'other']]);

		$this->assertSame(expected: [[3, 0, 12]], actual: array_map(static fn (array $p): array => [$p['id'], $p['gridX'], $p['gridWidth']], $shown));
	}//end testReadsAMissingOrStringGridValueLikeThePage()

	/**
	 * The first-paint shell draws no frame for Unread mail without Mail.
	 *
	 * @return void
	 */
	public function testTheShellDrawsNoFrameForAMissingWidget(): void {
		$model = (new FirstPaintShell())->build(
			page: ['dashboard' => ['name' => 'Start', 'gridColumns' => 12], 'placements' => self::startRow()],
			catalogue: [['id' => 'recommendations']]
		);

		$this->assertSame(expected: ['3', '4'], actual: array_map(static fn (array $f): string => (string) $f['id'], $model['frames']));
	}//end testTheShellDrawsNoFrameForAMissingWidget()
}//end class
