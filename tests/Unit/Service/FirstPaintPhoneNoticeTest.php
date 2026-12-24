<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\FirstPaintPhoneNotice;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The hidden-widgets notice of the first-paint shell, as phoneHiddenWidgets.js words it.
 *
 *
 * @spec openspec/changes/archive/2026-12-12-first-paint-phone-notices-in-title/specs/first-paint-shell/spec.md
 */
#[CoversClass(\OCA\LaunchPad\Service\FirstPaintPhoneNotice::class)]
class FirstPaintPhoneNoticeTest extends TestCase {

	/**
	 * Dutch, from l10n/nl.json.
	 */
	private const NL = [
		'{list} and {last}' => '{list} en {last}',
		'{list} and {count} more' => '{list} en nog {count}',
		'One widget does not work on a phone and is hidden: {names}.' => '1 widget werkt niet op een telefoon en is verborgen: {names}.',
		'{count} widgets do not work on a phone and are hidden: {names}.' => '{count} widgets werken niet op een telefoon en zijn verborgen: {names}.',
	];

	/**
	 * Translations as Nextcloud's IL10N gives them: `{names}` is not filled in by t().
	 *
	 * @param array<string, string> $words The translations.
	 *
	 * @return IL10N
	 */
	private function l10n(array $words=[]): IL10N {
		$l = $this->createMock(originalClassName: IL10N::class);
		$l->method('t')->willReturnCallback(
			callback: static fn (string $text): string => ($words[$text] ?? $text)
		);

		return $l;
	}//end l10n()

	/**
	 * Nothing hidden, no sentence; one, two to three, and more than three names.
	 *
	 * @return void
	 */
	public function testTheSentenceNamesUpToThreeWidgets(): void {
		$l = $this->l10n();
		$this->assertSame(expected: '', actual: FirstPaintPhoneNotice::sentence(l: $l, titles: []));
		$this->assertSame(
			expected: 'One widget does not work on a phone and is hidden: Chart.',
			actual: FirstPaintPhoneNotice::sentence(l: $l, titles: ['Chart'])
		);
		$this->assertSame(
			expected: '3 widgets do not work on a phone and are hidden: Chart, Map and Table.',
			actual: FirstPaintPhoneNotice::sentence(l: $l, titles: ['Chart', 'Map', 'Table'])
		);
		$this->assertSame(
			expected: '5 widgets do not work on a phone and are hidden: Chart, Map, Table and 2 more.',
			actual: FirstPaintPhoneNotice::sentence(l: $l, titles: ['Chart', 'Map', 'Table', 'Kanban', 'Feed'])
		);
	}//end testTheSentenceNamesUpToThreeWidgets()

	/**
	 * The Dutch sentence, from the strings the page uses.
	 *
	 * @return void
	 */
	public function testTheSentenceIsTranslated(): void {
		$this->assertSame(
			expected: '2 widgets werken niet op een telefoon en zijn verborgen: Snelstart en Assistent.',
			actual: FirstPaintPhoneNotice::sentence(l: $this->l10n(words: self::NL), titles: ['Snelstart', 'Assistent'])
		);
	}//end testTheSentenceIsTranslated()

	/**
	 * A hidden widget's name: its own title, its content's title, its type's name, its type.
	 *
	 * @return void
	 */
	public function testTheTitleFollowsThePage(): void {
		$chart  = ['title' => 'Chart'];
		$notice = new FirstPaintPhoneNotice();
		$this->assertSame(expected: 'Mine', actual: $notice->title(placement: ['customTitle' => ' Mine '], entry: $chart));
		$this->assertSame(expected: 'Sales', actual: $notice->title(placement: ['content' => ['title' => 'Sales']], entry: $chart));
		$this->assertSame(expected: 'Chart', actual: $notice->title(placement: ['customTitle' => '', 'widgetId' => 'chart'], entry: $chart));
		$this->assertSame(expected: 'chart', actual: $notice->title(placement: ['widgetId' => 'chart'], entry: []));
	}//end testTheTitleFollowsThePage()
}//end class
