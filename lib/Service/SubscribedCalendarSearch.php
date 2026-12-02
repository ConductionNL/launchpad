<?php

/**
 * SubscribedCalendarSearch
 *
 * Searches the signed-in user's calendars that OCP\Calendar\IManager::search()
 * does not reach: their subscriptions (a timetable feed, a holiday calendar).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/calendar-widget-reads-subscriptions/specs/calendar-widget/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Calendar\IManager;
use OCP\IUserSession;

/**
 * The calendar widget's picker lists every calendar of the user
 * (getCalendarsForPrincipal), subscriptions included; IManager::search() only
 * searches the calendars registered for the request. This searches the rest,
 * each match tagged with its calendar's key, uri, name and colour.
 *
 * @spec openspec/changes/calendar-widget-reads-subscriptions/specs/calendar-widget/spec.md
 */
class SubscribedCalendarSearch {
	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession The signed-in user.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The matches in the time range of the user's calendars the manager does not search.
	 *
	 * @param IManager              $calendars The calendar manager.
	 * @param array<string, object> $timerange The `start`/`end` range.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/calendar-widget-reads-subscriptions/specs/calendar-widget/spec.md
	 */
	public function search(IManager $calendars, array $timerange): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return [];
		}

		$searched = [];
		foreach ($calendars->getCalendars() as $calendar) {
			$searched[(string)$calendar->getKey()] = true;
		}

		$matches = [];
		foreach ($calendars->getCalendarsForPrincipal(principalUri: 'principals/users/' . $user->getUID()) as $calendar) {
			$key = (string)$calendar->getKey();
			if (isset($searched[$key]) === true) {
				continue;
			}

			$tag = [
				'calendar-key'   => $key,
				'calendar-uri'   => (string)$calendar->getUri(),
				'calendar-name'  => (string)$calendar->getDisplayName(),
				'calendar-color' => null,
			];
			if (method_exists(object_or_class: $calendar, method: 'getDisplayColor') === true) {
				$tag['calendar-color'] = $calendar->getDisplayColor();
			}

			foreach ($calendar->search(pattern: '', searchProperties: [], options: ['timerange' => $timerange]) as $match) {
				$matches[] = array_merge((array)$match, $tag);
			}
		}

		return $matches;
	}//end search()
}//end class
