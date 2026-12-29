<?php

/**
 * SubscribedCalendarSearchTest
 *
 * The calendar widget searches the user's calendars that the calendar manager
 * does not search itself, tags each match with its calendar and keeps only the
 * calendars a placement names (REQ-CAL-024).
 *
 * @category  Test
 * @package   Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/calendar-widget/spec.md
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\SubscribedCalendarSearch;
use OCP\Calendar\IManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubscribedCalendarSearch::class)]
class SubscribedCalendarSearchTest extends TestCase {

	/**
	 * A calendar that answers a search with the given matches and, when given, has a colour.
	 *
	 * @param string       $key     The calendar key.
	 * @param string       $uri     The calendar URI.
	 * @param string       $name    The display name.
	 * @param array<mixed> $matches What its search returns.
	 * @param string|null  $color   Its display colour; null means it has no such method.
	 *
	 * @return object
	 */
	private function calendar(string $key, string $uri, string $name, array $matches, ?string $color=null): object {
		if ($color === null) {
			return new class($key, $uri, $name, $matches) {
				/**
				 * Constructor.
				 *
				 * @param string       $key     The key.
				 * @param string       $uri     The URI.
				 * @param string       $name    The name.
				 * @param array<mixed> $matches The matches.
				 *
				 * @return void
				 */
				public function __construct(private string $key, private string $uri, private string $name, private array $matches) {
				}

				/**
				 * The calendar key.
				 *
				 * @return string
				 */
				public function getKey(): string {
					return $this->key;
				}

				/**
				 * The calendar URI.
				 *
				 * @return string
				 */
				public function getUri(): string {
					return $this->uri;
				}

				/**
				 * The display name.
				 *
				 * @return string
				 */
				public function getDisplayName(): string {
					return $this->name;
				}

				/**
				 * The canned matches.
				 *
				 * @param string $pattern Ignored.
				 * @param array $searchProperties Ignored.
				 * @param array $options Ignored.
				 *
				 * @return array
				 */
				public function search(string $pattern, array $searchProperties, array $options): array {
					return $this->matches;
				}
			};
		}

		return new class($key, $uri, $name, $matches, $color) {
			/**
			 * Constructor.
			 *
			 * @param string       $key     The key.
			 * @param string       $uri     The URI.
			 * @param string       $name    The name.
			 * @param array<mixed> $matches The matches.
			 * @param string       $color   The colour.
			 *
			 * @return void
			 */
			public function __construct(private string $key, private string $uri, private string $name, private array $matches, private string $color) {
			}

			/**
			 * The calendar key.
			 *
			 * @return string
			 */
			public function getKey(): string {
				return $this->key;
			}

			/**
			 * The calendar URI.
			 *
			 * @return string
			 */
			public function getUri(): string {
				return $this->uri;
			}

			/**
			 * The display name.
			 *
			 * @return string
			 */
			public function getDisplayName(): string {
				return $this->name;
			}

			/**
			 * The display colour.
			 *
			 * @return string
			 */
			public function getDisplayColor(): string {
				return $this->color;
			}

			/**
			 * The canned matches.
			 *
			 * @param string $pattern Ignored.
			 * @param array $searchProperties Ignored.
			 * @param array $options Ignored.
			 *
			 * @return array
			 */
			public function search(string $pattern, array $searchProperties, array $options): array {
				return $this->matches;
			}
		};
	}

	/**
	 * A search service for a signed-in user, or for nobody.
	 *
	 * @param string|null $uid The user id; null for no signed-in user.
	 *
	 * @return SubscribedCalendarSearch
	 */
	private function service(?string $uid): SubscribedCalendarSearch {
		$session = $this->createMock(type: IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(type: IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new SubscribedCalendarSearch(userSession: $session);
	}

	/**
	 * A calendar manager that searches $registered itself and knows $owned for the user's principal.
	 *
	 * @param array<object> $registered The calendars the manager searches.
	 * @param array<object> $owned      The user's calendars.
	 *
	 * @return IManager
	 */
	private function manager(array $registered, array $owned): IManager {
		$manager = $this->createMock(type: IManager::class);
		$manager->method('getCalendars')->willReturn($registered);
		$manager->method('getCalendarsForPrincipal')
			->with('principals/users/anna')
			->willReturn($owned);

		return $manager;
	}

	/**
	 * Nobody signed in, nothing searched.
	 *
	 * @return void
	 */
	public function testWithoutAUserNothingIsSearched(): void {
		$manager = $this->createMock(type: IManager::class);
		$manager->expects($this->never())->method('getCalendarsForPrincipal');

		$this->assertSame(expected: [], actual: $this->service(uid: null)->search(calendars: $manager, timerange: []));
	}

	/**
	 * A calendar the manager already searches is skipped; the others are tagged with their key, URI, name and colour.
	 *
	 * @return void
	 */
	public function testOnlyCalendarsTheManagerDoesNotSearchAreSearchedAndTagged(): void {
		$registered = $this->calendar(key: 'k1', uri: 'u1', name: 'Own', matches: [['id' => 'own']]);
		$subscribed = $this->calendar(key: 'k2', uri: 'holidays', name: 'Holidays', matches: [['id' => 'h1']], color: '#ff0000');
		$plain      = $this->calendar(key: 'k3', uri: 'plain', name: 'Plain', matches: [['id' => 'p1']]);

		$matches = $this->service(uid: 'anna')->search(
			calendars: $this->manager(registered: [$registered], owned: [$registered, $subscribed, $plain]),
			timerange: ['start' => 1, 'end' => 2],
		);

		$this->assertSame(
			expected: [
				['id' => 'h1', 'calendar-key' => 'k2', 'calendar-uri' => 'holidays', 'calendar-name' => 'Holidays', 'calendar-color' => '#ff0000'],
				['id' => 'p1', 'calendar-key' => 'k3', 'calendar-uri' => 'plain', 'calendar-name' => 'Plain', 'calendar-color' => null],
			],
			actual: $matches
		);
	}

	/**
	 * With scope given, a calendar is searched when its key, URI or name is named; an empty scope means all.
	 *
	 * @return void
	 */
	public function testScopeMatchesOnKeyUriOrName(): void {
		$byKey  = $this->calendar(key: 'k1', uri: 'u1', name: 'One', matches: [['id' => 'a']]);
		$byUri  = $this->calendar(key: 'k2', uri: 'u2', name: 'Two', matches: [['id' => 'b']]);
		$byName = $this->calendar(key: 'k3', uri: 'u3', name: 'Three', matches: [['id' => 'c']]);
		$other  = $this->calendar(key: 'k4', uri: 'u4', name: 'Four', matches: [['id' => 'd']]);
		$owned  = [$byKey, $byUri, $byName, $other];

		$ids = static fn (array $matches): array => array_column($matches, 'id');
		$service = $this->service(uid: 'anna');

		$scoped = $service->search(calendars: $this->manager(registered: [], owned: $owned), timerange: [], principals: ['k1', 'u2', 'Three']);
		$this->assertSame(expected: ['a', 'b', 'c'], actual: $ids($scoped));

		$all = $service->search(calendars: $this->manager(registered: [], owned: $owned), timerange: []);
		$this->assertSame(expected: ['a', 'b', 'c', 'd'], actual: $ids($all));

		$none = $service->search(calendars: $this->manager(registered: [], owned: $owned), timerange: [], principals: ['unknown']);
		$this->assertSame(expected: [], actual: $none);
	}
}
