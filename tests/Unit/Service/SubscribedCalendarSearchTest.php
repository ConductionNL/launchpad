<?php

/**
 * SubscribedCalendarSearch unit tests (calendar widget, REQ-CAL-024).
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

use OCA\LaunchPad\Service\SubscribedCalendarSearch;
use OCP\Calendar\ICalendar;
use OCP\Calendar\IManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The matches of the calendars the manager's own search skips.
 *
 * @spec openspec/specs/calendar-widget/spec.md#requirement-req-cal-024-only-the-calendars-a-placement-names-are-searched
 */
#[CoversClass(SubscribedCalendarSearch::class)]
class SubscribedCalendarSearchTest extends TestCase {

	/**
	 * A calendar answering its key, URI, name and matches.
	 *
	 * @param string      $key     The calendar key.
	 * @param string      $uri     The calendar URI.
	 * @param string      $name    The display name.
	 * @param list<array> $matches What a search returns.
	 *
	 * @return ICalendar
	 */
	private function calendar(string $key, string $uri, string $name, array $matches=[]): ICalendar {
		$calendar = $this->createMock(ICalendar::class);
		$calendar->method('getKey')->willReturn($key);
		$calendar->method('getUri')->willReturn($uri);
		$calendar->method('getDisplayName')->willReturn($name);
		$calendar->method('search')->willReturn($matches);

		return $calendar;
	}

	/**
	 * A search for a signed-in person.
	 *
	 * @param string|null $uid The person, or null when signed out.
	 *
	 * @return SubscribedCalendarSearch
	 */
	private function search(?string $uid='alice'): SubscribedCalendarSearch {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new SubscribedCalendarSearch($session);
	}

	public function testNobodySignedInFindsNothing(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('getCalendars');

		$this->assertSame([], $this->search(uid: null)->search(calendars: $manager, timerange: []));
	}

	public function testOnlyCalendarsTheManagerDidNotSearchAreSearchedAndTheirMatchesAreTagged(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('getCalendars')->willReturn([$this->calendar(key: 'own', uri: 'own', name: 'Own')]);
		$manager->expects($this->once())->method('getCalendarsForPrincipal')->with('principals/users/alice')->willReturn([
			$this->calendar(key: 'own', uri: 'own', name: 'Own', matches: [['id' => 'skipped']]),
			$this->calendar(key: 'sub', uri: 'holidays', name: 'Holidays', matches: [['id' => 'e1'], ['id' => 'e2']]),
		]);

		$matches = $this->search()->search(calendars: $manager, timerange: ['start' => 1]);

		$this->assertSame(
			[
				['id' => 'e1', 'calendar-key' => 'sub', 'calendar-uri' => 'holidays', 'calendar-name' => 'Holidays', 'calendar-color' => null],
				['id' => 'e2', 'calendar-key' => 'sub', 'calendar-uri' => 'holidays', 'calendar-name' => 'Holidays', 'calendar-color' => null],
			],
			$matches
		);
	}

	public function testThePrincipalsNarrowTheSearchByKeyUriOrName(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('getCalendars')->willReturn([]);
		$manager->method('getCalendarsForPrincipal')->willReturn([
			$this->calendar(key: 'k1', uri: 'u1', name: 'One', matches: [['id' => 'a']]),
			$this->calendar(key: 'k2', uri: 'u2', name: 'Two', matches: [['id' => 'b']]),
			$this->calendar(key: 'k3', uri: 'u3', name: 'Three', matches: [['id' => 'c']]),
		]);

		$ids = array_column($this->search()->search(calendars: $manager, timerange: [], principals: ['k1', 'u2']), 'id');

		$this->assertSame(['a', 'b'], $ids);
		$this->assertSame(['c'], array_column($this->search()->search(calendars: $manager, timerange: [], principals: ['Three']), 'id'));
		$this->assertSame([], $this->search()->search(calendars: $manager, timerange: [], principals: ['nothing']));
	}
}
