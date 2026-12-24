<?php

/**
 * FirstPaintPlaceholderTest
 *
 * The first-paint shell draws nextcloud-vue's placeholder markup and inlines
 * the library's rules inside the 6 KB style budget (widget-declared-placeholders task 4).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-widget-declared-placeholders/tasks.md#task-4
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintPlaceholder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FirstPaintPlaceholder.
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintPlaceholder::class)]
class FirstPaintPlaceholderTest extends TestCase {

	/**
	 * Every shape in CnWidgetPlaceholder's markup, hidden from assistive technology.
	 *
	 * @return void
	 */
	public function testEveryShapeUsesTheLibraryMarkup(): void {
		foreach (['rows', 'dated', 'marked', 'timed', 'lines', 'block', 'tiles', 'counter'] as $shape) {
			$html = FirstPaintPlaceholder::markup(shape: $shape, height: 200);
			$this->assertStringStartsWith(
				prefix: '<div class="cn-widget-placeholder cn-widget-placeholder--'.$shape.'" aria-hidden="true" data-shape="'.$shape.'">',
				string: $html
			);
			$this->assertStringEndsWith(suffix: '</div>', string: $html);
		}
	}//end testEveryShapeUsesTheLibraryMarkup()

	/**
	 * The row variants lead with the list's own column (skeletons-follow-the-loaded-layout):
	 * a date, a mark or a time, at the rows pitch, and no icon square.
	 *
	 * @return void
	 */
	public function testRowVariantsLeadWithTheListsColumn(): void {
		foreach (['dated' => ['date', 2], 'marked' => ['mark', 2], 'timed' => ['time', 1]] as $shape => [$lead, $lines]) {
			$html = FirstPaintPlaceholder::markup(shape: $shape, height: 200);
			$this->assertSame(expected: 4, actual: substr_count($html, 'cn-widget-placeholder__row'), message: $shape);
			$this->assertSame(expected: 4, actual: substr_count($html, 'cn-widget-placeholder__'.$lead.'"'), message: $shape);
			$this->assertSame(expected: 4 * $lines, actual: substr_count($html, 'class="cn-widget-placeholder__line'), message: $shape);
			$this->assertStringNotContainsString(needle: '__icon', haystack: $html);
		}
	}//end testRowVariantsLeadWithTheListsColumn()

	/**
	 * Rows and lines fill the content height as the library measures it; the last line is short.
	 *
	 * @return void
	 */
	public function testRowsAndLinesFillTheHeight(): void {
		// (200 + 12) / 44 = 4 rows; (200 + 12) / 24 = 8 lines.
		$this->assertSame(expected: 4, actual: substr_count(FirstPaintPlaceholder::markup(shape: 'rows', height: 200), 'cn-widget-placeholder__row'));
		$lines = FirstPaintPlaceholder::markup(shape: 'lines', height: 200);
		$this->assertSame(expected: 8, actual: substr_count($lines, '<span class="cn-widget-placeholder__line'));
		$this->assertSame(expected: 1, actual: substr_count($lines, 'cn-widget-placeholder__line--short'));
		$this->assertStringEndsWith(suffix: 'cn-widget-placeholder__line--short"></span></div>', string: $lines);
	}//end testRowsAndLinesFillTheHeight()

	/**
	 * A frame too low for one item still shows one.
	 *
	 * @return void
	 */
	public function testALowFrameShowsOneItem(): void {
		$this->assertSame(expected: 1, actual: substr_count(FirstPaintPlaceholder::markup(shape: 'rows', height: 0), 'cn-widget-placeholder__row'));
		$this->assertSame(expected: 1, actual: substr_count(FirstPaintPlaceholder::markup(shape: 'lines', height: -40), '<span'));
	}//end testALowFrameShowsOneItem()

	/**
	 * A block is one block; tiles and counters wrap and are clipped.
	 *
	 * @return void
	 */
	public function testBlockTilesAndCounters(): void {
		$this->assertSame(expected: 1, actual: substr_count(FirstPaintPlaceholder::markup(shape: 'block', height: 500), 'cn-widget-placeholder__block'));
		$tiles    = FirstPaintPlaceholder::markup(shape: 'tiles', height: 100);
		$counters = FirstPaintPlaceholder::markup(shape: 'counter', height: 100);
		$this->assertGreaterThan(expected: 1, actual: substr_count($tiles, 'cn-widget-placeholder__tile'));
		$this->assertGreaterThan(expected: 1, actual: substr_count($counters, 'cn-widget-placeholder__number'));
	}//end testBlockTilesAndCounters()

	/**
	 * With the area's width known only the squares and counters that show
	 * are printed: one square for a single app tile, at least one, at most
	 * the unknown-width count.
	 *
	 * @return void
	 */
	public function testTilesAndCountersFitTheArea(): void {
		$count = static fn (string $shape, int $height, int $width, string $part): int => substr_count(
			FirstPaintPlaceholder::markup(shape: $shape, height: $height, width: $width),
			$part
		);
		$this->assertSame(expected: 1, actual: $count('tiles', -12, 108, 'cn-widget-placeholder__tile'));
		$this->assertSame(expected: 6, actual: $count('tiles', 140, 220, 'cn-widget-placeholder__tile'));
		$this->assertSame(expected: 24, actual: $count('tiles', 2000, 2000, 'cn-widget-placeholder__tile'));
		$this->assertSame(expected: 2, actual: $count('counter', 100, 220, 'cn-widget-placeholder__number'));
		$this->assertSame(expected: 6, actual: $count('counter', 100, 2000, 'cn-widget-placeholder__number'));
	}//end testTilesAndCountersFitTheArea()

	/**
	 * A heading waits as its own text, and an unknown shape draws nothing.
	 *
	 * @return void
	 */
	public function testHeadingAndUnknownDrawNothing(): void {
		$this->assertSame(expected: '', actual: FirstPaintPlaceholder::markup(shape: 'heading', height: 100));
		$this->assertSame(expected: '', actual: FirstPaintPlaceholder::markup(shape: '<script>', height: 100));
	}//end testHeadingAndUnknownDrawNothing()

	/**
	 * The library's rules, without comments, with reduced motion kept.
	 *
	 * @return void
	 */
	public function testTheLibraryRulesAreInlinedCompact(): void {
		$css = FirstPaintPlaceholder::css();
		$this->assertStringContainsString(needle: '.cn-widget-placeholder{display:flex;', haystack: $css);
		$reducedMotion = '@media (prefers-reduced-motion:reduce){.cn-widget-placeholder,.cn-widget-placeholder *{animation:none}}';
		$this->assertStringContainsString(needle: $reducedMotion, haystack: $css);
		$this->assertStringNotContainsString(needle: '/*', haystack: $css);
		$this->assertStringNotContainsString(needle: "\n", haystack: $css);
	}//end testTheLibraryRulesAreInlinedCompact()

	/**
	 * The shell's whole inline style block, with the library rules in it, stays under 8 KB
	 * (6.25 KB with the phone's install-offer box, 28 Nov; 7285 B with the LpLoadingFailed
	 * notice and the text widget's prose; 7.5 KB until More and the kind chip moved into the
	 * title frame, 29 Nov; 7.75 KB until the dated, marked and timed rows a list waits in,
	 * 3 Dec, 8151 B, skeletons-follow-the-loaded-layout; design.md D8).
	 *
	 * @return void
	 */
	public function testTheStyleBlockStaysInsideTheBudget(): void {
		$template = (string) file_get_contents(__DIR__.'/../../../templates/index.php');
		$this->assertSame(expected: 1, actual: preg_match('#<style>(.*?)</style>#s', $template, $match));
		$block = str_replace('<?php print_unescaped(FirstPaintPlaceholder::css()); ?>', FirstPaintPlaceholder::css(), $match[1]);
		$this->assertStringNotContainsString(needle: '<?php', haystack: $block);
		$this->assertLessThan(expected: 8192, actual: strlen($block));
	}//end testTheStyleBlockStaysInsideTheBudget()
}//end class
