<?php

/**
 * DemoSeedFirstRun
 *
 * Prepares the demo users' first visit. The first-run user loses its own
 * dashboards and saved choices on every run, so the empty state of a first
 * visit (board LpFirstTime) shows again; every other demo user has seen the
 * getting-started tour, so it does not cover the demo dashboards.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Event\DashboardDeletedEvent;
use OCP\IGroupManager;

/**
 * Reset the first-run user and mark the tour as seen for the others.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedFirstRun {

	/**
	 * The app manifest, whose `walkthrough.version` is the tour a reader sees
	 * until they have completed that version.
	 */
	public const MANIFEST_PATH = __DIR__.'/../../src/manifest.json';

	/**
	 * Constructor.
	 *
	 * @param ShowcaseStores      $stores      The dashboard and placement mappers.
	 * @param DemoSeedPreferences $preferences Dashboard choices and tour progress.
	 * @param ShowcasePlatform    $platform    Announces deleted dashboards so their rows are cleaned up.
	 * @param IGroupManager|null  $groups      Finds the members of the seed's groups, whose tour is marked seen too.
	 * @param string              $manifest    The app manifest the tour version is read from.
	 */
	public function __construct(
		private readonly ShowcaseStores $stores,
		private readonly DemoSeedPreferences $preferences,
		private readonly ShowcasePlatform $platform,
		private readonly ?IGroupManager $groups=null,
		private readonly string $manifest=self::MANIFEST_PATH,
	) {
	}//end __construct()

	/**
	 * Record that a user has seen the getting-started tour.
	 *
	 * @param string $userId  The user.
	 * @param string $version The tour version seen.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function markTourSeen(string $userId, string $version): void {
		$this->preferences->markTourSeen(userId: $userId, version: $version);
	}//end markTourSeen()

	/**
	 * Mark the tour seen for every demo user of a seed: the users it lists and
	 * every member of the groups it declares (the cast an example set adds to
	 * those groups is not listed), never a first-run user. The version is the
	 * newer of the seed's `walkthroughSeenVersion` and the manifest's
	 * `walkthrough.version`, so a seed written before a tour bump does not show
	 * the new tour to the cast; a user who saw a newer version keeps it.
	 *
	 * @param array<int, array<string, mixed>> $users       The seed users.
	 * @param array<int, mixed>                $groups      The seed groups (`{id}` entries or ids).
	 * @param string                           $seedVersion The seed's `walkthroughSeenVersion`, '' for none.
	 *
	 * @return array<int, string> The users marked, in order.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-a-demo-seed-marks-the-current-tour-seen-for-its-whole-cast
	 */
	public function markTourSeenForSeed(array $users, array $groups, string $seedVersion): array {
		$version = self::newestVersion(versions: [$seedVersion, $this->manifestTourVersion()]);
		if ($version === '') {
			return [];
		}

		$firstRun = [];
		$userIds  = [];
		foreach ($users as $user) {
			$userId = (string)($user['id'] ?? '');
			if ($userId === '') {
				continue;
			}

			if (($user['firstRun'] ?? false) === true) {
				$firstRun[$userId] = true;
				continue;
			}

			$userIds[$userId] = true;
		}

		foreach ($this->groupMembers(groups: $groups) as $userId) {
			if (isset($firstRun[$userId]) === false) {
				$userIds[$userId] = true;
			}
		}

		$marked = [];
		foreach (array_keys($userIds) as $userId) {
			$this->preferences->markTourSeenAtLeast(userId: (string)$userId, version: $version);
			$marked[] = (string)$userId;
		}

		return $marked;
	}//end markTourSeenForSeed()

	/**
	 * The tour version the manifest declares, '' when it declares none.
	 *
	 * @return string The version.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-a-demo-seed-marks-the-current-tour-seen-for-its-whole-cast
	 */
	public function manifestTourVersion(): string {
		if (is_file(filename: $this->manifest) === false) {
			return '';
		}

		$manifest = json_decode(json: (string)file_get_contents(filename: $this->manifest), associative: true);
		if (is_array(value: $manifest) === false) {
			return '';
		}

		$version = $manifest['walkthrough']['version'] ?? '';
		if (is_scalar(value: $version) === false) {
			return '';
		}

		return (string)$version;
	}//end manifestTourVersion()

	/**
	 * The newest of some tour versions, compared as numbers; '' when none is one.
	 *
	 * @param array<int, string> $versions The versions.
	 *
	 * @return string The newest.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md#requirement-a-demo-seed-marks-the-current-tour-seen-for-its-whole-cast
	 */
	public static function newestVersion(array $versions): string {
		$newest = '';
		foreach ($versions as $version) {
			if (is_numeric(value: $version) === false) {
				continue;
			}

			if ($newest === '' || (float)$version > (float)$newest) {
				$newest = (string)$version;
			}
		}

		return $newest;
	}//end newestVersion()

	/**
	 * The user ids of the members of the seed's groups.
	 *
	 * @param array<int, mixed> $groups The seed groups.
	 *
	 * @return array<int, string> The members.
	 */
	private function groupMembers(array $groups): array {
		if ($this->groups === null) {
			return [];
		}

		$members = [];
		foreach ($groups as $group) {
			$groupId = '';
			if (is_array(value: $group) === true) {
				$groupId = (string)($group['id'] ?? '');
			} else if (is_string(value: $group) === true) {
				$groupId = $group;
			}

			if ($groupId === '') {
				continue;
			}

			$found = $this->groups->get(gid: $groupId);
			if ($found === null) {
				continue;
			}

			foreach ($found->getUsers() as $user) {
				$members[] = $user->getUID();
			}
		}

		return $members;
	}//end groupMembers()

	/**
	 * Remove a user's own dashboards, dashboard choices and tour progress,
	 * and set the organisation-wide dashboards aside for them, so the next
	 * visit is a first visit.
	 *
	 * @param string $userId The user.
	 *
	 * @return integer The number of dashboards removed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function resetToFirstRun(string $userId): int {
		$removed = 0;
		foreach ($this->stores->dashboardMapper->findByUserId(userId: $userId) as $dashboard) {
			$dashboardId = (int)$dashboard->getId();
			$this->stores->placementMapper->deleteByDashboardId(dashboardId: $dashboardId);
			$this->stores->dashboardMapper->delete(entity: $dashboard);
			$this->platform->eventDispatcher?->dispatchTyped(
				new DashboardDeletedEvent(
					dashboardUuid: (string)$dashboard->getUuid(),
					ownerUserId: $userId,
					type: (string)$dashboard->getType(),
					deletedAt: new DateTimeImmutable(),
					dashboardId: $dashboardId
				)
			);
			$removed++;
		}

		$this->preferences->clear(userId: $userId);
		$this->preferences->hideDashboards(userId: $userId, uuids: $this->organisationWideUuids());

		return $removed;
	}//end resetToFirstRun()

	/**
	 * The UUIDs of the organisation-wide (`default` group) dashboards, such
	 * as the install default from the SeedDefaultDashboard repair step.
	 * The first-run user has them set aside instead of deleted, so an
	 * administrator's edits to them survive the seed (Ruben, 25 Nov 2026).
	 *
	 * @return array<int, string> The UUIDs.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	private function organisationWideUuids(): array {
		$uuids = [];
		foreach ($this->stores->dashboardMapper->findByGroup(groupId: Dashboard::DEFAULT_GROUP_ID) as $dashboard) {
			$uuid = (string)$dashboard->getUuid();
			if ($uuid !== '') {
				$uuids[] = $uuid;
			}
		}

		return $uuids;
	}//end organisationWideUuids()
}//end class
