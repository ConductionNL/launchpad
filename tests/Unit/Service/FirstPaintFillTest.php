<?php

/**
 * FirstPaintFillTest
 *
 * A dashboard that fills the height below the top bar (LpToday) in the
 * first-paint shell (first-paint-skeleton D3): the row tracks equal
 * nextcloud-vue's fillRowTracks on the shared fixture, the shell marks the
 * dashboard as filling and carries each frame's own cell and fit-row flag.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/specs/first-paint-shell/spec.md#requirement-the-server-renders-every-widget-frame-in-place-req-fps-002
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintFill;
use OCA\LaunchPad\Service\FirstPaintShell;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the fill-height part of FirstPaintShell.
 */
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintBanner::class)]
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintFill::class)]
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintShell::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintLayout::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintGridEngine::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintAnnouncement::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintProse::class)]
#[UsesClass(\OCA\LaunchPad\Service\UnavailableNcWidgets::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintPhoneNotice::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintRowShare::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintContentRules::class)]
#[UsesClass(\OCA\LaunchPad\Service\FirstPaintHeader::class)]
class FirstPaintFillTest extends TestCase {

	/**
	 * The shared fixture's cases.
	 *
	 * @return array<string, array{0: list<list<int|bool>>, 1: list<string>}>
	 */
	public static function cases(): array {
		$fixture = json_decode((string) file_get_contents(__DIR__.'/../../fixtures/first-paint-fill-tracks.json'), true);
		$cases   = [];
		foreach ($fixture['cases'] as $case) {
			$cases[$case['name']] = [$case['cells'], $case['tracks']];
		}

		return $cases;
	}//end cases()

	/**
	 * The tracks equal the library's for every fixture case.
	 *
	 * @param list<list<int|bool>> $cells  The cells (x, y, w, h, fitRows).
	 * @param list<string>         $tracks The library's tracks.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTracksEqualTheLibrary(array $cells, array $tracks): void {
		$frames = array_map(
			static fn (array $cell): array => [
				'cell'    => ['x' => $cell[0], 'y' => $cell[1], 'w' => $cell[2], 'h' => $cell[3]],
				'fitRows' => $cell[4],
			],
			$cells
		);
		$this->assertSame(expected: $tracks, actual: (new FirstPaintFill())->tracks(frames: $frames));
	}//end testTracksEqualTheLibrary()

	/**
	 * A placement with `content.fillHeight` makes the shell fill; frames carry
	 * their own cell and fit-row flag; without it there are no tracks.
	 *
	 * @return void
	 */
	public function testTheShellFillsWhenAPlacementAsks(): void {
		$placements = [
			[
				'id'      => 1, 'widgetId' => 'header', 'gridX' => 0, 'gridY' => 0, 'gridWidth' => 12, 'gridHeight' => 3,
				'content' => ['ground' => true, 'fillHeight' => true, 'fitRows' => true],
			],
			['id' => 2, 'widgetId' => 'calendar', 'gridX' => 0, 'gridY' => 3, 'gridWidth' => 6, 'gridHeight' => 4],
		];
		$shell      = new FirstPaintShell();
		$model      = $shell->build(page: ['dashboard' => ['name' => 'Vandaag', 'gridColumns' => 12], 'placements' => $placements], catalogue: []);

		$this->assertTrue(condition: $model['fill']);
		$this->assertSame(
			expected: ['auto', 'auto', 'auto', 'minmax(0,1fr)', 'minmax(0,1fr)', 'minmax(0,1fr)', 'minmax(0,1fr)'],
			actual: $model['tracks']
		);
		$this->assertSame(expected: [true, false], actual: array_column($model['frames'], 'fitRows'));
		$this->assertSame(expected: ['x' => 0, 'y' => 3, 'w' => 6, 'h' => 4], actual: $model['frames'][1]['cell']);

		unset($placements[0]['content']['fillHeight']);
		$plain = $shell->build(page: ['dashboard' => ['name' => 'Vandaag', 'gridColumns' => 12], 'placements' => $placements], catalogue: []);
		$this->assertFalse(condition: $plain['fill']);
		$this->assertSame(expected: [], actual: $plain['tracks']);
	}//end testTheShellFillsWhenAPlacementAsks()

	/**
	 * An empty content blob arrives as `{}` (an object, WidgetPlacement::wireObject):
	 * the shell reads it as empty content, also on a header placement.
	 *
	 * @return void
	 */
	public function testAnEmptyContentObjectIsEmptyContent(): void {
		$placements = [
			['id' => 1, 'widgetId' => 'header', 'gridY' => 0, 'gridWidth' => 12, 'gridHeight' => 2, 'content' => new \stdClass()],
			['id' => 2, 'widgetId' => 'notes', 'gridY' => 2, 'gridWidth' => 6, 'gridHeight' => 2, 'content' => new \stdClass()],
		];
		$page       = ['dashboard' => ['name' => 'Team', 'gridColumns' => 12], 'placements' => $placements];
		$model      = (new FirstPaintShell())->build(page: $page, catalogue: []);

		$this->assertFalse(condition: $model['fill']);
		$this->assertSame(expected: 'page', actual: $model['header']['mode']);
		$this->assertSame(expected: ['1', '2'], actual: array_column($model['frames'], 'id'));
	}//end testAnEmptyContentObjectIsEmptyContent()
}//end class
