<?php

/**
 * CalendarScope unit tests (calendar widget, REQ-CAL-024).
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Service;

use OCA\LaunchPad\Service\CalendarScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Which calendars a placement names, and whether a search match belongs to them.
 *
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
 */
#[CoversClass(CalendarScope::class)]
class CalendarScopeTest extends TestCase {

	/**
	 * The person's calendars by key.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function calendars(): array {
		return [
			'cal-1' => ['calendar-uri' => 'imported', 'calendar-name' => 'Imported'],
			'cal-2' => ['calendar-uri' => 'work', 'calendar-name' => 'Work'],
		];
	}

	public function testANamedCalendarKeepsTheScopeExactlyWhetherNamedByKeyUriOrName(): void {
		$scope = new CalendarScope();

		$this->assertSame(['cal-2'], $scope->namedOrDefault(principals: ['cal-2'], calendars: $this->calendars()));
		$this->assertSame(['work', 'gone'], $scope->namedOrDefault(principals: ['work', 'gone'], calendars: $this->calendars()));
		$this->assertSame(['Imported'], $scope->namedOrDefault(principals: ['Imported'], calendars: $this->calendars()));
	}

	public function testWhenNoNamedCalendarExistsTheFirstCalendarIsTheDefault(): void {
		$scope = new CalendarScope();

		$this->assertSame(['cal-1'], $scope->namedOrDefault(principals: ['personal'], calendars: $this->calendars()));
	}

	public function testNoPrincipalsOrNoKnownCalendarsLeaveTheNamesAsTheyAre(): void {
		$scope = new CalendarScope();

		$this->assertSame([], $scope->namedOrDefault(principals: [], calendars: $this->calendars()));
		$this->assertSame(['personal'], $scope->namedOrDefault(principals: ['personal'], calendars: []));
	}

	public function testEveryMatchIsInScopeWhenNoPrincipalsAreGiven(): void {
		$this->assertTrue((new CalendarScope())->contains(match: ['calendar-key' => 'anything'], principals: []));
		$this->assertTrue((new CalendarScope())->contains(match: [], principals: []));
	}

	public function testAMatchIsInScopeByItsKeyUriOrNameInEitherSpelling(): void {
		$scope = new CalendarScope();

		$this->assertTrue($scope->contains(match: ['calendar-key' => 'cal-2'], principals: ['cal-2']));
		$this->assertTrue($scope->contains(match: ['calendar-uri' => 'personal'], principals: ['personal']));
		$this->assertTrue($scope->contains(match: ['calendarUri' => 'personal'], principals: ['personal']));
		$this->assertTrue($scope->contains(match: ['calendar-name' => 'Work'], principals: ['Work']));
		$this->assertTrue($scope->contains(match: ['calendarName' => 'Work'], principals: ['x', 'Work']));
	}

	public function testAMatchOutsideThePrincipalsOrWithoutIdentifiersIsOutOfScope(): void {
		$scope = new CalendarScope();

		$this->assertFalse($scope->contains(match: ['calendar-uri' => 'other'], principals: ['personal']));
		$this->assertFalse($scope->contains(match: [], principals: ['personal']));
		$this->assertFalse($scope->contains(match: ['calendar-key' => ''], principals: ['']));
	}
}
