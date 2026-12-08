<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\LaunchPad\Service\FirstPaintGreeting;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The greeting line of the first-paint shell, as CnHeaderWidget words it.
 *
 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-2
 */
class FirstPaintGreetingTest extends TestCase {

	/**
	 * The Dutch words of the strings these tests use.
	 */
	private const NL = [
		'Good morning, {name}'   => 'Goedemorgen, {name}',
		'Good afternoon, {name}' => 'Goedemiddag, {name}',
		'Good evening, {name}'   => 'Goedenavond, {name}',
		'Good afternoon'         => 'Goedemiddag',
		'Good evening'           => 'Goedenavond',
		'week {number}'          => 'week {number}',
	];

	/**
	 * Translations as Nextcloud's IL10N gives them: `{name}` is not filled in by t().
	 *
	 * @param string $language en or nl.
	 *
	 * @return IL10N
	 */
	private function l10n(string $language='en'): IL10N {
		$words = [];
		if ($language === 'nl') {
			$words = self::NL;
		}

		$l = $this->createMock(originalClassName: IL10N::class);
		$l->method('t')->willReturnCallback(
			callback: static fn (string $text, array $parameters=[]): string => vsprintf(
				format: ($words[$text] ?? $text),
				values: $parameters
			)
		);

		return $l;
	}//end l10n()

	/**
	 * A reader.
	 *
	 * @param string $name     The display name.
	 * @param string $timezone The zone.
	 * @param string $locale   The locale.
	 *
	 * @return array<string, string>
	 */
	private static function reader(string $name='Pieter Jansen', string $timezone='Europe/Amsterdam', string $locale='en_US'): array {
		return ['name' => $name, 'timezone' => $timezone, 'locale' => $locale];
	}//end reader()

	/**
	 * The board's line: greeting with the first name, long date, ISO week, in
	 * the reader's language and time zone (13:10 in Amsterdam is 11:10 UTC).
	 *
	 * @return void
	 */
	public function testTheVandaagLineInDutchAndEnglish(): void {
		$content = ['greeting' => true, 'showDate' => true, 'showWeek' => true];
		$now     = new DateTimeImmutable('2026-10-05T11:10:00Z');

		$this->assertSame(
			expected: 'Goedemiddag, Pieter · maandag 5 oktober 2026 · week 41',
			actual: FirstPaintGreeting::line(l: $this->l10n(language: 'nl'), input: self::reader(locale: 'nl_NL') + ['content' => $content, 'now' => $now])
		);
		$this->assertSame(
			expected: 'Good afternoon, Pieter · Monday, October 5, 2026 · week 41',
			actual: FirstPaintGreeting::line(l: $this->l10n(), input: self::reader() + ['content' => $content, 'now' => $now])
		);
	}//end testTheVandaagLineInDutchAndEnglish()

	/**
	 * The greeting heading of a role start page (content.heading 'greeting'): the date line with its context and
	 * week above the greeting with the first name, as TitleWidget's greetingHeading writes them; without showDate
	 * there is no date line, and a reader without a name is greeted without one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-paint-shell/spec.md#requirement-the-server-renders-the-page-header-as-text-req-fps-001
	 */
	public function testTheGreetingHeadingOfARoleStartPage(): void {
		$now = new DateTimeImmutable('2026-10-05T17:10:00Z');

		$this->assertSame(
			expected: ['date' => 'maandag 5 oktober 2026 · kantoor Utrecht · week 41', 'greeting' => 'Goedenavond, Sanne'],
			actual: FirstPaintGreeting::heading(
				l: $this->l10n(language: 'nl'),
				input: self::reader(name: 'Sanne Verhoeven', locale: 'nl_NL') + [
					'now'     => $now,
					'content' => ['showDate' => true, 'dateLineContext' => ' kantoor Utrecht ', 'dateLineWeek' => true],
				]
			)
		);
		$this->assertSame(
			expected: ['date' => 'Monday, October 5, 2026', 'greeting' => 'Good evening, Pieter'],
			actual: FirstPaintGreeting::heading(l: $this->l10n(), input: self::reader() + ['now' => $now, 'content' => []])
		);
		$this->assertSame(
			expected: ['date' => '', 'greeting' => 'Good evening'],
			actual: FirstPaintGreeting::heading(
				l: $this->l10n(),
				input: self::reader(name: '') + ['now' => $now, 'content' => ['showDate' => false, 'dateLineWeek' => true]]
			)
		);
	}//end testTheGreetingHeadingOfARoleStartPage()

	/**
	 * The hour decides the greeting, in the reader's zone, not the server's.
	 *
	 * @return void
	 */
	public function testTheHourIsTheReadersHour(): void {
		$l       = $this->l10n();
		$content = ['greeting' => true];
		$this->assertSame(
			expected: 'Good morning, Pieter',
			actual: FirstPaintGreeting::greeting(l: $l, input: ['content' => $content, 'name' => 'Pieter Jansen', 'hour' => 11])
		);
		$this->assertSame(
			expected: 'Good afternoon, Pieter',
			actual: FirstPaintGreeting::greeting(l: $l, input: ['content' => $content, 'name' => 'Pieter Jansen', 'hour' => 12])
		);
		$this->assertSame(
			expected: 'Good evening, Pieter',
			actual: FirstPaintGreeting::greeting(l: $l, input: ['content' => $content, 'name' => 'Pieter Jansen', 'hour' => 18])
		);

		// 23:30 UTC is 00:30 in Amsterdam (morning) and 19:30 in New York (evening).
		$late = new DateTimeImmutable('2026-10-05T23:30:00Z');
		$this->assertSame(
			expected: 'Good morning, Pieter',
			actual: FirstPaintGreeting::line(l: $l, input: self::reader() + ['content' => $content, 'now' => $late])
		);
		$this->assertSame(
			expected: 'Good evening, Pieter',
			actual: FirstPaintGreeting::line(l: $l, input: self::reader(timezone: 'America/New_York') + ['content' => $content, 'now' => $late])
		);
	}//end testTheHourIsTheReadersHour()

	/**
	 * The full name when asked, no name without one, nothing without a greeting,
	 * and the date alone when only the date is asked for.
	 *
	 * @return void
	 */
	public function testNameAndParts(): void {
		$l   = $this->l10n();
		$now = new DateTimeImmutable('2026-10-05T11:10:00Z');
		$this->assertSame(
			expected: 'Good afternoon, Pieter Jansen',
			actual: FirstPaintGreeting::greeting(l: $l, input: ['content' => ['greeting' => 'full'], 'name' => 'Pieter Jansen', 'hour' => 13])
		);
		$this->assertSame(
			expected: 'Good afternoon',
			actual: FirstPaintGreeting::greeting(l: $l, input: ['content' => ['greeting' => true], 'name' => '  ', 'hour' => 13])
		);
		$this->assertSame(expected: '', actual: FirstPaintGreeting::greeting(l: $l, input: ['content' => [], 'name' => 'Pieter', 'hour' => 13]));
		$this->assertSame(
			expected: 'Monday, October 5, 2026',
			actual: FirstPaintGreeting::line(l: $l, input: self::reader() + ['content' => ['showDate' => true], 'now' => $now])
		);
		$this->assertSame(
			expected: '',
			actual: FirstPaintGreeting::line(l: $l, input: self::reader(timezone: 'Nowhere/Unknown', locale: '') + ['content' => [], 'now' => $now])
		);
	}//end testNameAndParts()
	/**
	 * The shared fixture's cases, which the page's header test reads too.
	 *
	 * @return array<string, array{array<string, string>}>
	 */
	public static function sharedCases(): array {
		$fixture = self::sharedFixture();
		$cases   = [];
		foreach ($fixture['cases'] as $case) {
			$cases[(string) $case['name']] = [$case];
		}

		return $cases;
	}//end sharedCases()

	/**
	 * The greeting fixture both sides read.
	 *
	 * @return array<string, mixed>
	 */
	private static function sharedFixture(): array {
		return json_decode(json: (string) file_get_contents(filename: __DIR__.'/../../fixtures/first-paint-greeting.json'), associative: true);
	}//end sharedFixture()

	/**
	 * The shell prints the same greeting line as the page's header, in Dutch
	 * and in English, on the one shared fixture (first-paint-skeleton task 2).
	 *
	 * @param array<string, string> $case One fixture case.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-first-paint-skeleton/tasks.md#task-2
	 */
	#[DataProvider('sharedCases')]
	public function testTheLineMatchesThePageOnTheSharedFixture(array $case): void {
		$fixture = self::sharedFixture();
		$now     = new DateTimeImmutable(datetime: $case['at'], timezone: new DateTimeZone(timezone: $case['timezone']));
		$input   = self::reader(timezone: $case['timezone'], locale: $case['locale']) + ['content' => $fixture['content'], 'now' => $now];

		$this->assertSame(
			expected: $case['line'],
			actual: FirstPaintGreeting::line(l: $this->l10n(language: $case['language']), input: $input)
		);
	}//end testTheLineMatchesThePageOnTheSharedFixture()

	/**
	 * Without a moment the line is for now; without a locale the date is in US English.
	 *
	 * @return void
	 */
	public function testWithoutAMomentOrLocaleTheLineIsTodayInUsEnglish(): void {
		$formatter = new \IntlDateFormatter('en_US', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, new DateTimeZone('UTC'));
		$before    = $formatter->format(new DateTimeImmutable('now', new DateTimeZone('UTC')));

		$line = FirstPaintGreeting::line(l: $this->l10n(), input: ['timezone' => 'UTC', 'content' => ['showDate' => true]]);

		$after = $formatter->format(new DateTimeImmutable('now', new DateTimeZone('UTC')));
		$this->assertContains(needle: $line, haystack: [$before, $after]);
		$this->assertSame(expected: 'en_US', actual: FirstPaintGreeting::locale(input: []));
		$this->assertSame(expected: 'nl_NL', actual: FirstPaintGreeting::locale(input: ['locale' => 'nl_NL']));
	}//end testWithoutAMomentOrLocaleTheLineIsTodayInUsEnglish()
}//end class
