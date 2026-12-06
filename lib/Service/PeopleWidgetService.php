<?php

/**
 * PeopleWidgetService
 *
 * Backend service for the People widget (capability `people-widget`).
 *
 * Resolves a paginated, group-filterable directory of Nextcloud users with
 * profile cards built from `OCP\Accounts\IAccountManager`. The service is
 * the single contact point between the {@see PeopleWidgetController} HTTP
 * layer and Nextcloud's user / group / account managers.
 *
 * Visibility model (REQ-PPL-004, REQ-PEX-004): a standard profile field
 * whose Nextcloud scope is private shows to its owner only; custom fields
 * follow their definition's audience. Empty / null values are omitted from
 * the response, never returned as `null` keys.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use OCA\LaunchPad\Exception\InvalidPeopleRequestException;
use OCP\Accounts\IAccount;
use OCP\Accounts\IAccountManager;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Service for the People widget user-directory listing (REQ-PPL-001..012).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   The widget aggregates
 *  user, account, group, and URL-generator dependencies — coupling matches
 *  the spec's response surface and is unavoidable.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The class encapsulates
 *  argument validation, candidate resolution, sorting, account-field
 *  projection, birthdate normalisation, and avatar URL construction in one
 *  cohesive unit — splitting would force the controller to weave the same
 *  state across multiple services.
 * @spec                                             openspec/specs/people-widget/spec.md
 */
class PeopleWidgetService {
	/**
	 * Hard ceiling on the `limit` query parameter (REQ-PPL-003).
	 *
	 * The shipping reference allows max 100 per page; we keep that.
	 *
	 * @var int
	 */
	public const MAX_LIMIT = 100;

	/**
	 * Default page size when the caller omits `limit`.
	 *
	 * @var int
	 */
	public const DEFAULT_LIMIT = 50;

	/**
	 * Avatar fetch resolution (REQ-PPL-007). Display size is layout-driven
	 * client-side; the URL we return always points at the 128 px endpoint
	 * so the same URL works for card / grid / list at retina densities.
	 *
	 * @var int
	 */
	public const AVATAR_SIZE_PX = 128;

	/**
	 * Standard `IAccountManager` properties projected into the response.
	 *
	 * Order is irrelevant — the response is a flat object — but the
	 * constant doubles as the iteration list inside
	 * {@see self::buildAccountFields()} so we keep it tightly scoped to
	 * properties the widget actually surfaces.
	 *
	 * @var string[]
	 */
	/**
	 * Most name and email matches one search reads (REQ-PEX-003).
	 *
	 * @var int
	 */
	public const SEARCH_CANDIDATE_CAP = 500;

	/**
	 * Shortest query that asks the server (REQ-PEX-003).
	 *
	 * @var int
	 */
	public const MIN_QUERY_LENGTH = 2;

	/**
	 * The sort that lists the people with a birthday, the next one first.
	 *
	 * @spec openspec/changes/archive/2026-12-06-people-birthday-sort/specs/people-widget/spec.md
	 */
	public const SORT_BIRTHDAY = 'birthday';

	/**
	 * The user the current listing is for; decides which fields they may
	 * see and match (REQ-PEX-004). Set at the start of every listUsers() call.
	 *
	 * @var string|null
	 */
	private ?string $viewerId = null;

	private const STANDARD_PROPERTIES = [
		IAccountManager::PROPERTY_PHONE,
		IAccountManager::PROPERTY_ADDRESS,
		IAccountManager::PROPERTY_WEBSITE,
		IAccountManager::PROPERTY_TWITTER,
		IAccountManager::PROPERTY_FEDIVERSE,
		IAccountManager::PROPERTY_ORGANISATION,
		IAccountManager::PROPERTY_ROLE,
		IAccountManager::PROPERTY_HEADLINE,
		IAccountManager::PROPERTY_BIOGRAPHY,
		IAccountManager::PROPERTY_PRONOUNS,
		IAccountManager::PROPERTY_BIRTHDATE,
	];

	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Nextcloud user manager.
	 * @param IGroupManager $groupManager Nextcloud group manager.
	 * @param IAccountManager $accountManager Nextcloud account / profile manager.
	 * @param IURLGenerator $urlGenerator Absolute-URL helper for avatars.
	 * @param AdminTemplateService $adminTemplateService Single-source-of-truth wrapper around
	 *                                                   `IGroupManager::getUserGroupIds`
	 *                                                   (REQ-TMPL-013 grep guard).
	 * @param ProfileFieldService $profileFields Custom profile fields and their visibility.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
		private readonly IAccountManager $accountManager,
		private readonly IURLGenerator $urlGenerator,
		private readonly AdminTemplateService $adminTemplateService,
		private readonly ProfileFieldService $profileFields,
	) {
	}//end __construct()

	/**
	 * List visible users matching the placement configuration.
	 *
	 * REQ-PPL-003: offset-based pagination, capped at {@see self::MAX_LIMIT}.
	 * REQ-PPL-006: `filters` array supports `{fieldName: 'group', operator:
	 * 'in', values: [...]}` to restrict the candidate pool to the union of
	 * the listed group memberships.
	 *
	 * Response shape: `{users: [...], total: int, hasMore: bool}`.
	 *
	 * @param PeopleQuery $request  Filters, sort, search text (2 or more
	 *                              characters search the whole directory by
	 *                              name, email and profile fields,
	 *                              REQ-PEX-003) and page window.
	 * @param string|null $viewerId The signed-in user the list is for; decides
	 *                              which fields show and match (REQ-PEX-004).
	 *
	 * @return array Pagination envelope with keys `users`, `total`, `hasMore`.
	 *
	 * @throws InvalidArgumentException When `limit` exceeds MAX_LIMIT, is
	 *                                  non-positive, or `offset` is negative;
	 *                                  when `sortBy` is `recent-activity`; or
	 *                                  when the query is shorter than 2 characters.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public function listUsers(PeopleQuery $request, ?string $viewerId=null): array {
		$this->viewerId = $viewerId;
		$this->assertListable(request: $request);

		$groupFilter = $this->extractGroupFilter(filters: $request->filters);

		if (trim(string: (string)$request->search) !== '') {
			return $this->listSearchMatches(request: $request, groupFilter: $groupFilter);
		}

		return $this->listBrowsePage(request: $request, groupFilter: $groupFilter);
	}//end listUsers()

	/**
	 * Refuse a page window outside 1..MAX_LIMIT or below offset 0, and the
	 * not-yet-implemented `recent-activity` sort, in that order.
	 *
	 * @param PeopleQuery $request The list request.
	 *
	 * @return void
	 *
	 * @throws InvalidPeopleRequestException When the window is out of range.
	 * @throws InvalidArgumentException       When the sort key is not implemented.
	 */
	private function assertListable(PeopleQuery $request): void {
		$limit = $request->page->limit;
		if ($limit < 1 || $limit > self::MAX_LIMIT) {
			throw new InvalidPeopleRequestException(message: 'limit must be between 1 and ' . self::MAX_LIMIT);
		}

		if ($request->page->offset < 0) {
			throw new InvalidPeopleRequestException(message: 'offset must be >= 0');
		}

		if ($request->sortBy === 'recent-activity') {
			throw new InvalidArgumentException(message: 'sortBy=recent-activity is not yet implemented');
		}
	}//end assertListable()

	/**
	 * List the directory-wide search matches of a request with search
	 * text, in display-name order.
	 *
	 * @param PeopleQuery $request     The list request.
	 * @param array|null  $groupFilter The group filter, if any.
	 *
	 * @return array Pagination envelope with keys `users`, `total`, `hasMore`.
	 *
	 * @throws InvalidPeopleRequestException When the query is shorter than MIN_QUERY_LENGTH.
	 */
	private function listSearchMatches(PeopleQuery $request, ?array $groupFilter): array {
		$query = trim(string: (string)$request->search);
		if (mb_strlen(string: $query) < self::MIN_QUERY_LENGTH) {
			throw new InvalidPeopleRequestException(message: 'q must be at least ' . self::MIN_QUERY_LENGTH . ' characters');
		}

		return $this->paginateCandidates(
			candidates: $this->searchCandidates(query: $query, groupFilter: $groupFilter),
			window: $request->page,
			sortBy: 'displayName'
		);
	}//end listSearchMatches()

	/**
	 * List one page of the directory or of the filtered groups, without
	 * search text.
	 *
	 * @param PeopleQuery $request     The list request.
	 * @param array|null  $groupFilter The group filter, if any.
	 *
	 * @return array Pagination envelope with keys `users`, `total`, `hasMore`.
	 */
	private function listBrowsePage(PeopleQuery $request, ?array $groupFilter): array {
		// No `group` filter AND the default `displayName` sort: page
		// directly from the backend in display-name order so we never
		// materialize more IUser objects than the requested window
		// (plus any disabled users skipped inside it). This avoids the
		// former full-directory `IUserManager::search('')` scan on every
		// People-widget render. REQ-PPL-003.
		if ($groupFilter === null && in_array(needle: $request->sortBy, haystack: ['group', self::SORT_BIRTHDAY], strict: true) === false) {
			return $this->listDirectoryPageByDisplayName(window: $request->page);
		}

		// Bounded candidate pool: either the union of the filtered group
		// memberships, or — only for the rare admin-selected `group` sort
		// with no group filter — the full directory, since ordering by
		// each user's primary-group membership is inherently a
		// full-directory read (see resolveCandidates()).
		return $this->paginateCandidates(
			candidates: $this->resolveCandidates(filters: $request->filters, groupFilter: $groupFilter),
			window: $request->page,
			sortBy: $request->sortBy
		);
	}//end listBrowsePage()

	/**
	 * Page the directory directly from the backend in display-name order,
	 * bounded to the requested window.
	 *
	 * `IUserManager::searchDisplayName('', limit, offset)` returns users
	 * already sorted by display name with backend-level pagination, so a
	 * bounded fetch is the correct global-order window (unlike
	 * `search('')`, which returns backend/UID order). Disabled users are
	 * skipped inside the streamed window when `excludeDisabled` is true;
	 * the exact `total` is derived from `countUsersTotal()` (minus
	 * `countDisabledUsers()`) so no full scan is needed to size it.
	 *
	 * @param PeoplePage $window Disabled users, birthdates, size (already
	 *                           validated 1..MAX_LIMIT) and offset (>= 0).
	 *
	 * @return array Pagination envelope with keys `users`, `total`, `hasMore`.
	 */
	private function listDirectoryPageByDisplayName(PeoplePage $window): array {
		$page = $this->collectDisplayNamePage(window: $window);
		$total = $this->countDirectory(excludeDisabled: $window->excludeDisabled);

		return [
			'users' => $this->attachCustomFields(
				users: $this->buildUserProfiles(page: $page, showBirthdays: $window->showBirthdays)
			),
			'total' => $total,
			'hasMore' => ($window->offset + count(value: $page)) < $total,
		];
	}//end listDirectoryPageByDisplayName()

	/**
	 * Stream `searchDisplayName` in bounded chunks, skipping disabled
	 * users (when requested) and the first `$offset` matches, until
	 * `$limit` users are collected or the backend is exhausted.
	 *
	 * Reads at most `offset + limit` matches (plus any disabled users
	 * interleaved in that window) — never the full user table.
	 *
	 * @param PeoplePage $window Whether disabled users are skipped, the
	 *                           number of users to collect and the number
	 *                           of matching users to skip first.
	 *
	 * @return IUser[] The requested page in display-name order.
	 */
	private function collectDisplayNamePage(PeoplePage $window): array {
		$collector = new DisplayNamePageCollector(window: $window);
		$chunkSize = max($window->limit, self::DEFAULT_LIMIT);
		$backendOffset = 0;

		while ($collector->isFull() === false) {
			$batch = $this->displayNameBatch(offset: $backendOffset, chunkSize: $chunkSize);
			$collector->takeFrom(users: $batch);
			$backendOffset += count(value: $batch);
			if (count(value: $batch) < $chunkSize) {
				// Backend exhausted — no more pages to stream.
				break;
			}
		}

		return $collector->page();
	}//end collectDisplayNamePage()

	/**
	 * One chunk of the directory in display-name order.
	 *
	 * @param int $offset    The backend offset.
	 * @param int $chunkSize The chunk size.
	 *
	 * @return IUser[] The users.
	 */
	private function displayNameBatch(int $offset, int $chunkSize): array {
		return $this->userManager->searchDisplayName(
			pattern: '',
			limit: $chunkSize,
			offset: $offset
		);
	}//end displayNameBatch()

	/**
	 * Exact directory size for the pagination envelope, computed from the
	 * backend counters rather than by materializing every user.
	 *
	 * @param bool $excludeDisabled When true, disabled users are excluded
	 *                              from the count.
	 *
	 * @return int The total candidate count.
	 */
	private function countDirectory(bool $excludeDisabled): int {
		$total = $this->userManager->countUsersTotal();
		if (is_int(value: $total) === false) {
			// Some backends cannot report a total (countUsersTotal()
			// returns false); fall back to zero so the envelope stays
			// finite and non-negative.
			$total = 0;
		}

		if ($excludeDisabled === true) {
			$total -= (int)$this->userManager->countDisabledUsers();
		}

		return max(0, $total);
	}//end countDirectory()

	/**
	 * Filter → sort → slice → project an in-memory candidate pool.
	 *
	 * Used for the group-filtered path (pool already bounded to group
	 * membership) and the rare no-filter `group` sort path.
	 *
	 * @param IUser[]    $candidates The resolved candidate pool.
	 * @param PeoplePage $window     Disabled users, birthdates, size and offset.
	 * @param string     $sortBy     Sort mode (`displayName` or `group`).
	 *
	 * @return array Pagination envelope with keys `users`, `total`, `hasMore`.
	 */
	private function paginateCandidates(
		array $candidates,
		PeoplePage $window,
		string $sortBy,
	): array {
		$candidates = $this->sortCandidates(
			users: $this->withoutDisabled(candidates: $candidates, window: $window),
			sortBy: $sortBy
		);

		$total = count(value: $candidates);
		$page = array_slice(
			array: $candidates,
			offset: $window->offset,
			length: $window->limit
		);

		return [
			'users' => $this->attachCustomFields(
				users: $this->buildUserProfiles(page: $page, showBirthdays: $window->showBirthdays)
			),
			'total' => $total,
			'hasMore' => ($window->offset + count(value: $page)) < $total,
		];
	}//end paginateCandidates()

	/**
	 * Drop disabled accounts from the candidate pool when the window asks for it.
	 *
	 * @param IUser[]    $candidates The resolved candidate pool.
	 * @param PeoplePage $window     The pagination window.
	 *
	 * @return IUser[] The candidates, without disabled accounts when excluded.
	 */
	private function withoutDisabled(array $candidates, PeoplePage $window): array {
		if ($window->excludeDisabled !== true) {
			return $candidates;
		}

		return array_values(
			array: array_filter(
				array: $candidates,
				callback: static fn (IUser $candidate): bool => $candidate->isEnabled() === true
			)
		);
	}//end withoutDisabled()

	/**
	 * Build the profile payload of every user on one page.
	 *
	 * @param IUser[] $page          The users on the page.
	 * @param bool    $showBirthdays Whether birthdates are included.
	 *
	 * @return array<int, array<string, mixed>> The user profiles, in page order.
	 */
	private function buildUserProfiles(array $page, bool $showBirthdays): array {
		$users = [];
		foreach ($page as $user) {
			$users[] = $this->buildUserProfile(
				user: $user,
				showBirthdays: $showBirthdays
			);
		}

		return $users;
	}//end buildUserProfiles()

	/**
	 * Name, email and profile-field matches for a search (REQ-PEX-003),
	 * bounded to the configured groups when the widget has a group filter.
	 *
	 * @param string $query The search text.
	 * @param array|null $groupFilter The widget's group filter, or null.
	 *
	 * @return IUser[] Matching users, unsorted.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	private function searchCandidates(string $query, ?array $groupFilter): array {
		$byUid = $this->directoryMatches(query: $query);
		if ($groupFilter === null) {
			return array_values(array: $byUid);
		}

		return $this->withinGroups(byUid: $byUid, groupFilter: $groupFilter);
	}//end searchCandidates()

	/**
	 * The users whose name or email matches, plus those whose profile
	 * fields the viewer may see match, keyed by UID in that order.
	 *
	 * @param string $query The search text.
	 *
	 * @return array<string, IUser> The matches.
	 */
	private function directoryMatches(string $query): array {
		$byUid = [];
		foreach ($this->userManager->search(pattern: $query, limit: self::SEARCH_CANDIDATE_CAP) as $user) {
			$byUid[$user->getUID()] = $user;
		}

		return $this->withFieldMatches(byUid: $byUid, query: $query);
	}//end directoryMatches()

	/**
	 * Add the users whose visible profile fields match and who are not
	 * matched already; UIDs that no longer resolve are left out.
	 *
	 * @param array<string, IUser> $byUid The name / email matches.
	 * @param string               $query The search text.
	 *
	 * @return array<string, IUser> The matches.
	 */
	private function withFieldMatches(array $byUid, string $query): array {
		foreach ($this->profileFields->findMatchingUserIds(viewerId: $this->viewerId, query: $query) as $uid) {
			if (isset($byUid[$uid]) === true) {
				continue;
			}

			$user = $this->userManager->get(uid: $uid);
			if ($user !== null) {
				$byUid[$uid] = $user;
			}
		}

		return $byUid;
	}//end withFieldMatches()

	/**
	 * The matches that are members of the filtered groups.
	 *
	 * @param array<string, IUser> $byUid       The matches.
	 * @param array                $groupFilter The group filter.
	 *
	 * @return IUser[] The matches inside the groups.
	 */
	private function withinGroups(array $byUid, array $groupFilter): array {
		$members = [];
		foreach ($this->collectGroupMembers(groupIds: (array)($groupFilter['values'] ?? [])) as $member) {
			$members[$member->getUID()] = true;
		}

		return array_values(array: array_intersect_key($byUid, $members));
	}//end withinGroups()

	/**
	 * Add the custom fields the viewer may see to every profile on the page (REQ-PEX-004).
	 *
	 * @param array $users Projected profiles.
	 *
	 * @return array The profiles with `customFields`.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	private function attachCustomFields(array $users): array {
		$uids = array_map(callback: static fn (array $user): string => $user['uid'], array: $users);
		$fields = $this->profileFields->visibleFieldsFor(viewerId: $this->viewerId, userIds: $uids);

		foreach ($users as $index => $user) {
			$users[$index]['customFields'] = $fields[$user['uid']] ?? [];
		}

		return $users;
	}//end attachCustomFields()

	/**
	 * Compute the number of days between today (UTC) and the user's next
	 * birthday. Returns `null` for invalid / missing input.
	 *
	 * Wraps to next year when the birthday already passed this year. Feb-29
	 * birthdays in non-leap years substitute Feb-28 to avoid throwing.
	 *
	 * @param string|null $birthdate ISO-8601 date string (e.g. "1990-06-10"),
	 *                               locale-formatted (e.g. "10-06-1990"), or
	 *                               null when the user has no birthdate.
	 *
	 * @return int|null Days until next birthday, or null when input is
	 *                  invalid.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	public static function computeDaysToBirthday(?string $birthdate): ?int {
		$birth = self::parseBirthdate(birthdate: $birthdate);
		if ($birth === null) {
			return null;
		}

		return self::daysUntilNext(monthDay: $birth->format(format: 'm-d'));
	}//end computeDaysToBirthday()

	/**
	 * Parse a stored birthdate, null when it is missing or not a date.
	 *
	 * @param string|null $birthdate The stored birthdate.
	 *
	 * @return DateTimeImmutable|null The date, or null.
	 */
	private static function parseBirthdate(?string $birthdate): ?DateTimeImmutable {
		$iso = self::normaliseToIsoDate(raw: $birthdate);
		if ($iso === null) {
			return null;
		}

		try {
			return new DateTimeImmutable(datetime: $iso);
		} catch (Exception $e) {
			return null;
		}
	}//end parseBirthdate()

	/**
	 * Days from today to the next occurrence of a month-day, today itself
	 * counting as zero.
	 *
	 * @param string $monthDay `MM-DD` slug.
	 *
	 * @return int Days until the next occurrence.
	 */
	private static function daysUntilNext(string $monthDay): int {
		$today = new DateTimeImmutable(datetime: 'today');

		// Feb-29 guard: in non-leap target years, fall back to Feb-28.
		$candidate = self::buildBirthdayInYear(
			year: (int)$today->format(format: 'Y'),
			monthDay: $monthDay
		);

		if ($candidate < $today) {
			$candidate = self::buildBirthdayInYear(
				year: ((int)$today->format(format: 'Y')) + 1,
				monthDay: $monthDay
			);
		}

		return (int)$today->diff(targetObject: $candidate)->days;
	}//end daysUntilNext()

	/**
	 * Extract the first `group` filter from the filter list, if present.
	 *
	 * @param array $filters Filter list (entries shaped like
	 *                       `{fieldName, operator, values}`).
	 *
	 * @return array|null The `group` filter entry, or null when absent.
	 */
	private function extractGroupFilter(array $filters): ?array {
		foreach ($filters as $filter) {
			if (($filter['fieldName'] ?? null) === 'group') {
				return $filter;
			}
		}

		return null;
	}//end extractGroupFilter()

	/**
	 * Resolve the candidate pool based on the configured filters.
	 *
	 * When a `group` filter is present we use
	 * `IGroupManager::get($gid)->getUsers()` to bound the pool to the
	 * union of the listed group memberships (deduplicated by UID via a
	 * `$seen` map) — never scanning the full user table.
	 *
	 * Without a group filter this method is reached ONLY for the rare
	 * admin-selected `group` sort mode; the common `displayName` path is
	 * served by the bounded backend pagination in
	 * {@see self::listDirectoryPageByDisplayName()} and never calls here.
	 * Ordering the whole directory by each user's primary-group
	 * membership is inherently a full-directory read, so this path falls
	 * back to `IUserManager::search('')` by design.
	 *
	 * @param array $filters Filter list (entries shaped like
	 *                       `{fieldName, operator, values}`).
	 * @param array|null $groupFilter The pre-extracted `group` filter, or
	 *                                null when none is configured.
	 *
	 * @return IUser[]
	 */
	private function resolveCandidates(array $filters, ?array $groupFilter = null): array {
		if ($groupFilter === null) {
			$groupFilter = $this->extractGroupFilter(filters: $filters);
		}

		if ($groupFilter === null) {
			return $this->userManager->search(pattern: '');
		}

		return $this->groupFilterMembers(groupFilter: $groupFilter);
	}//end resolveCandidates()

	/**
	 * The members of a group filter's groups; none when it lists no groups.
	 *
	 * @param array $groupFilter The group filter.
	 *
	 * @return IUser[] The members.
	 */
	private function groupFilterMembers(array $groupFilter): array {
		$values = $groupFilter['values'] ?? [];
		if (is_array(value: $values) === false || $values === []) {
			return [];
		}

		return $this->collectGroupMembers(groupIds: $values);
	}//end groupFilterMembers()

	/**
	 * Union of the members of every named group, deduplicated by UID.
	 *
	 * Non-string and empty group ids are skipped, and an id that does not
	 * resolve to a real group contributes zero users rather than raising —
	 * REQ-PPL-006 scenario "Unknown group name handled gracefully".
	 * Ordering follows the group list, then each group's own member order;
	 * a user in several groups keeps the position of its first appearance.
	 *
	 * @param array $groupIds Raw `values` entries from the `group` filter.
	 *
	 * @return IUser[] Deduplicated member list.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	private function collectGroupMembers(array $groupIds): array {
		$byUid = [];
		foreach ($groupIds as $groupId) {
			foreach ($this->groupUsers(groupId: $groupId) as $user) {
				// The first group a user is met in decides their place.
				$byUid[$user->getUID()] ??= $user;
			}
		}

		return array_values(array: $byUid);
	}//end collectGroupMembers()

	/**
	 * The users of one group; none for a malformed id or a missing group.
	 *
	 * @param mixed $groupId The group ID.
	 *
	 * @return IUser[] The users.
	 */
	private function groupUsers(mixed $groupId): array {
		if (is_string(value: $groupId) === false || $groupId === '') {
			return [];
		}

		$group = $this->groupManager->get(gid: $groupId);
		if ($group === null) {
			return [];
		}

		return $group->getUsers();
	}//end groupUsers()

	/**
	 * Stable ordering helper.
	 *
	 * @param IUser[] $users Candidate list.
	 * @param string $sortBy One of `displayName` (default), `group` or `birthday`.
	 *
	 * @return IUser[]
	 */
	private function sortCandidates(array $users, string $sortBy): array {
		if ($sortBy === self::SORT_BIRTHDAY) {
			return $this->byNextBirthday(users: $users);
		}

		if ($sortBy === 'group') {
			usort(
				array: $users,
				callback: function (IUser $left, IUser $right): int {
					$leftGroup = $this->primaryGroup(user: $left);
					$rightGroup = $this->primaryGroup(user: $right);
					if ($leftGroup === $rightGroup) {
						return strcasecmp(
							string1: $left->getDisplayName(),
							string2: $right->getDisplayName()
						);
					}

					return strcasecmp(string1: $leftGroup, string2: $rightGroup);
				}
			);

			return $users;
		}

		// Default: displayName, case-insensitive ASCII collation.
		usort(
			array: $users,
			callback: static fn (IUser $left, IUser $right): int => strcasecmp(
				string1: $left->getDisplayName(),
				string2: $right->getDisplayName()
			)
		);

		return $users;
	}//end sortCandidates()

	/**
	 * The people whose birthdate the viewer may see, the next birthday
	 * first (today is 0 days), equal days by display name. People without
	 * a visible birthdate are left out: a birthdays list names only
	 * birthdays.
	 *
	 * @param IUser[] $users Candidate list.
	 *
	 * @return IUser[] The people with a birthday, soonest first.
	 *
	 * @spec openspec/changes/archive/2026-12-06-people-birthday-sort/specs/people-widget/spec.md
	 */
	private function byNextBirthday(array $users): array {
		$ranked = [];
		foreach ($users as $user) {
			$days = $this->daysToVisibleBirthday(user: $user);
			if ($days !== null) {
				$ranked[] = ['user' => $user, 'days' => $days];
			}
		}

		usort(
			array: $ranked,
			callback: static fn (array $left, array $right): int => ($left['days'] <=> $right['days'])
				?: strcasecmp(string1: $left['user']->getDisplayName(), string2: $right['user']->getDisplayName())
		);

		return array_column(array: $ranked, column_key: 'user');
	}//end byNextBirthday()

	/**
	 * Days to a person's next birthday when the viewer may see their
	 * birthdate, else null.
	 *
	 * @param IUser $user The person.
	 *
	 * @return int|null Days until the next birthday, null when there is none to see.
	 */
	private function daysToVisibleBirthday(IUser $user): ?int {
		try {
			$account = $this->accountManager->getAccount(user: $user);
		} catch (Exception) {
			return null;
		}

		$value = $this->visibleValue(account: $account, property: IAccountManager::PROPERTY_BIRTHDATE, ownerId: $user->getUID(), viewerId: $this->viewerId);
		return self::computeDaysToBirthday(birthdate: $value);
	}//end daysToVisibleBirthday()

	/**
	 * First (alphabetical) group id the user belongs to, or empty string.
	 *
	 * @param IUser $user The user.
	 *
	 * @return string Lowercased group id used as the sort bucket.
	 */
	private function primaryGroup(IUser $user): string {
		$groups = $this->adminTemplateService->getUserGroupIdsFor(
			userId: $user->getUID()
		);
		if ($groups === []) {
			return '';
		}

		sort(array: $groups, flags: SORT_NATURAL | SORT_FLAG_CASE);
		return strtolower(string: $groups[0]);
	}//end primaryGroup()

	/**
	 * Project a single user to the response shape.
	 *
	 * @param IUser       $user          The user to project.
	 * @param bool        $showBirthdays When false, omits the birthdate field
	 *                                   unconditionally (REQ-PPL-005).
	 * @param string|null $viewerId      Who the profile is for; null: the current listing's viewer.
	 *
	 * @return array<string, mixed>
	 * @spec   openspec/changes/archive/2026-11-25-people-new-colleagues/specs/people-widget/spec.md#requirement-the-people-widget-can-list-new-colleagues-req-ppl-014
	 */
	public function buildUserProfile(IUser $user, bool $showBirthdays, ?string $viewerId=null): array {
		$uid = $user->getUID();

		$profile = [
			'uid' => $uid,
			'displayName' => $user->getDisplayName(),
			'avatarUrl' => $this->buildAvatarUrl(uid: $uid),
			'groups' => array_values(
				array: $this->adminTemplateService->getUserGroupIdsFor(userId: $uid)
			),
		];

		$email = $user->getEMailAddress();
		if (is_string(value: $email) === true && $email !== '') {
			$profile['email'] = $email;
		}

		$accountFields = $this->buildAccountFields(user: $user, showBirthdays: $showBirthdays, viewerId: $viewerId);

		return array_merge($profile, $accountFields);
	}//end buildUserProfile()

	/**
	 * Read the standard `IAccountManager` properties for a user, omitting
	 * empty values. Birthdate is normalised to ISO-8601.
	 *
	 * @param IUser       $user          The user.
	 * @param bool        $showBirthdays When false, the birthdate property is
	 *                                   skipped even if set.
	 * @param string|null $viewerId      Who the fields are for; null: the current listing's viewer.
	 *
	 * @return array<string, string>
	 */
	private function buildAccountFields(IUser $user, bool $showBirthdays, ?string $viewerId=null): array {
		try {
			$account = $this->accountManager->getAccount(user: $user);
		} catch (Exception $e) {
			return [];
		}

		$fields = [];
		foreach (self::shownProperties(showBirthdays: $showBirthdays) as $property) {
			$value = $this->visibleValue(account: $account, property: $property, ownerId: $user->getUID(), viewerId: $viewerId ?? $this->viewerId);
			$fields += self::accountField(property: $property, value: $value);
		}

		return $fields;
	}//end buildAccountFields()

	/**
	 * The standard properties to show, without the birthdate when
	 * birthdays are switched off.
	 *
	 * @param bool $showBirthdays Whether birthdates show.
	 *
	 * @return string[] The properties, in display order.
	 */
	private static function shownProperties(bool $showBirthdays): array {
		if ($showBirthdays === true) {
			return self::STANDARD_PROPERTIES;
		}

		return array_values(
			array: array_filter(
				array: self::STANDARD_PROPERTIES,
				callback: static fn (string $property): bool => $property !== IAccountManager::PROPERTY_BIRTHDATE
			)
		);
	}//end shownProperties()

	/**
	 * One account field for the profile: none for an empty value or an
	 * unparsable birthdate; the birthdate normalised to ISO.
	 *
	 * @param string      $property The account property.
	 * @param string|null $value    Its visible value, if any.
	 *
	 * @return array<string, string> The field, or `[]`.
	 */
	private static function accountField(string $property, ?string $value): array {
		if ($value === null || $value === '') {
			return [];
		}

		if ($property === IAccountManager::PROPERTY_BIRTHDATE) {
			return self::birthdateField(value: $value);
		}

		return [$property => $value];
	}//end accountField()

	/**
	 * The birthdate field, normalised to ISO; none when it cannot be parsed.
	 *
	 * @param string $value The stored birthdate.
	 *
	 * @return array<string, string> The field, or `[]`.
	 */
	private static function birthdateField(string $value): array {
		$iso = self::normaliseToIsoDate(raw: $value);
		if ($iso === null) {
			return [];
		}

		return ['birthdate' => $iso];
	}//end birthdateField()

	/**
	 * A standard property's value when the viewer may see it (REQ-PEX-004:
	 * a private field shows to its owner only), else null.
	 *
	 * @param IAccount $account The owner's account.
	 * @param string $property The property name.
	 * @param string $ownerId The owner's user id.
	 * @param string|null $viewerId Who the value is for.
	 *
	 * @return string|null The value, or null when unreadable or hidden.
	 *
	 * @spec openspec/specs/people-widget/spec.md
	 */
	private function visibleValue(IAccount $account, string $property, string $ownerId, ?string $viewerId): ?string {
		try {
			$prop = $account->getProperty(property: $property);
		} catch (Exception) {
			return null;
		}

		if ($this->profileFields->scopeAllows(scope: $prop->getScope(), viewerId: $viewerId, ownerId: $ownerId) === false) {
			return null;
		}

		return $prop->getValue();
	}//end visibleValue()

	/**
	 * Build an absolute avatar URL pointing at the standard NC route.
	 *
	 * @param string $uid The user id.
	 *
	 * @return string Absolute URL to the 128 px avatar endpoint.
	 */
	private function buildAvatarUrl(string $uid): string {
		return $this->urlGenerator->linkToRouteAbsolute(
			routeName: 'core.avatar.getAvatar',
			arguments: [
				'userId' => $uid,
				'size' => self::AVATAR_SIZE_PX,
			]
		);
	}//end buildAvatarUrl()

	/**
	 * Best-effort conversion of a stored birthdate string to ISO-8601
	 * (`YYYY-MM-DD`). Accepts common locale formats (`DD-MM-YYYY`,
	 * `DD/MM/YYYY`, `DD.MM.YYYY`, `YYYY-MM-DD`). Returns null on failure
	 * so callers can omit the field cleanly.
	 *
	 * @param string|null $raw Stored birthdate value.
	 *
	 * @return string|null ISO date string or null when the input cannot
	 *                     be parsed.
	 */
	private static function normaliseToIsoDate(?string $raw): ?string {
		$trimmed = trim(string: (string)$raw);
		if ($trimmed === '') {
			return null;
		}

		// Already ISO?
		if (preg_match(pattern: '/^\d{4}-\d{2}-\d{2}$/', subject: $trimmed) === 1) {
			return $trimmed;
		}

		return self::isoFromSeparatedDate(date: $trimmed);
	}//end normaliseToIsoDate()

	/**
	 * Try each of the `-`, `/` and `.` separators on a date string and
	 * answer the first split into three segments that forms a real date.
	 *
	 * @param string $date The trimmed stored date.
	 *
	 * @return string|null `YYYY-MM-DD`, or null when no separator fits.
	 */
	private static function isoFromSeparatedDate(string $date): ?string {
		foreach (['-', '/', '.'] as $sep) {
			$parts = explode(separator: $sep, string: $date);
			if (count(value: $parts) !== 3) {
				continue;
			}

			$iso = self::isoFromDateParts(parts: $parts);
			if ($iso !== null) {
				return $iso;
			}
		}

		return null;
	}//end isoFromSeparatedDate()

	/**
	 * Assemble an ISO-8601 date from three already-split date segments.
	 *
	 * Heuristic: the 4-digit segment is the year, and its position decides
	 * whether the input is DMY (`DD-MM-YYYY`) or YMD (`YYYY-MM-DD`). Any
	 * triple that carries no 4-digit year, holds a non-numeric segment, or
	 * does not denote a real calendar date yields null so the caller can
	 * try the next separator.
	 *
	 * @param array $parts Exactly three segments from a single `explode()`.
	 *
	 * @return string|null `YYYY-MM-DD`, or null when the triple is not a
	 *                     valid date.
	 */
	private static function isoFromDateParts(array $parts): ?string {
		$yearMonthDay = self::yearMonthDayOrder(parts: $parts);
		if ($yearMonthDay === null || self::allDigits(segments: $yearMonthDay) === false) {
			return null;
		}

		[$year, $month, $day] = $yearMonthDay;
		if (checkdate(month: (int)$month, day: (int)$day, year: (int)$year) === false) {
			return null;
		}

		return sprintf('%04d-%02d-%02d', (int)$year, (int)$month, (int)$day);
	}//end isoFromDateParts()

	/**
	 * The segments in year, month, day order: YMD when the first segment
	 * has four characters, else DMY when the last one has; null when
	 * neither does.
	 *
	 * @param array $parts Exactly three date segments.
	 *
	 * @return array<int,string>|null The year, month and day segments, or null.
	 */
	private static function yearMonthDayOrder(array $parts): ?array {
		if (strlen(string: $parts[0]) === 4) {
			return [$parts[0], $parts[1], $parts[2]];
		}

		if (strlen(string: $parts[2]) === 4) {
			return [$parts[2], $parts[1], $parts[0]];
		}

		return null;
	}//end yearMonthDayOrder()

	/**
	 * Whether every segment consists of digits only.
	 *
	 * @param array<int,string> $segments The date segments.
	 *
	 * @return bool True when all are digit strings.
	 */
	private static function allDigits(array $segments): bool {
		foreach ($segments as $segment) {
			if (ctype_digit(text: $segment) === false) {
				return false;
			}
		}

		return true;
	}//end allDigits()

	/**
	 * Construct a `DateTimeImmutable` for the given month-day in the
	 * supplied year, falling back to Feb-28 when the requested year is
	 * not a leap year and the input is Feb-29.
	 *
	 * @param int $year Target year.
	 * @param string $monthDay `MM-DD` slug (no validation; trusted caller).
	 *
	 * @return DateTimeImmutable
	 */
	private static function buildBirthdayInYear(
		int $year,
		string $monthDay,
	): DateTimeImmutable {
		[$month, $day] = explode(separator: '-', string: $monthDay);
		$monthInt = (int)$month;
		$dayInt = (int)$day;

		if ($monthInt === 2 && $dayInt === 29
			&& checkdate(month: 2, day: 29, year: $year) === false
		) {
			$dayInt = 28;
		}

		return new DateTimeImmutable(
			datetime: sprintf('%04d-%02d-%02d', $year, $monthInt, $dayInt)
		);
	}//end buildBirthdayInYear()
}//end class
