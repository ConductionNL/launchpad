<?php

/**
 * DemoSeedAccounts
 *
 * Creates the demo groups and users of a demo seed and brings their
 * display name, e-mail and group memberships to the seeded values. A user
 * that already exists keeps its password, so a demo account whose password
 * was changed stays reachable after a re-run.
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

use OCP\Accounts\IAccountManager;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;

/**
 * Seed demo groups and users.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class DemoSeedAccounts {
	/**
	 * The seed user's profile keys and the account properties they write.
	 */
	private const PROFILE_FIELDS = [
		'role'         => IAccountManager::PROPERTY_ROLE,
		'organisation' => IAccountManager::PROPERTY_ORGANISATION,
		'headline'     => IAccountManager::PROPERTY_HEADLINE,
	];

	/**
	 * Constructor.
	 *
	 * @param IUserManager         $userManager    Creates and finds users.
	 * @param IGroupManager        $groupManager   Creates groups and memberships.
	 * @param IAccountManager|null $accountManager Writes the seeded profile fields (role, organisation, headline).
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
		private readonly ?IAccountManager $accountManager=null,
	) {
	}//end __construct()

	/**
	 * The `accounts` value of a seed whose users and groups are made by
	 * another installer (an example set): the seed checks they exist and
	 * never creates or changes them.
	 *
	 * @var string
	 */
	public const ACCOUNTS_EXISTING = 'existing';

	/**
	 * Whether the seed stands on accounts another installer made
	 * (`"accounts": "existing"`), so the run must not create or change any.
	 *
	 * @param array<string, mixed> $seed The seed.
	 *
	 * @return bool True for a seed on existing accounts, all of which exist.
	 *
	 * @throws RuntimeException When such a seed names a user or group that does not exist.
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function usesExisting(array $seed): bool {
		if (($seed['accounts'] ?? '') !== self::ACCOUNTS_EXISTING) {
			return false;
		}

		$missing = $this->missing(seed: $seed);
		if ($missing !== []) {
			throw new RuntimeException(
				message: 'Demo seed ' . (string)($seed['seedId'] ?? '') . ' uses existing accounts; install them first. Missing: '
					. implode(separator: ', ', array: $missing)
			);
		}

		return true;
	}//end usesExisting()

	/**
	 * Ensure every seeded group exists with its display name.
	 *
	 * @param array<int, array<string, mixed>> $groups The seed groups, `{id, name}`.
	 *
	 * @return array<int, string> The ids of the groups created by this run.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function ensureGroups(array $groups): array {
		$created = [];
		foreach ($groups as $definition) {
			$groupId = (string)$definition['id'];
			$group   = $this->groupManager->get(gid: $groupId);
			if ($group === null) {
				$group = $this->groupManager->createGroup(gid: $groupId);
				$created[] = $groupId;
			}

			$name = (string)($definition['name'] ?? $groupId);
			if ($group !== null && $group->getDisplayName() !== $name) {
				$group->setDisplayName(displayName: $name);
			}
		}

		return $created;
	}//end ensureGroups()

	/**
	 * Ensure every seeded user exists with its display name, e-mail and
	 * exactly the seeded memberships of the seeded groups.
	 *
	 * Memberships of groups outside the seed are left alone, so an
	 * administrator's own grouping survives a re-run.
	 *
	 * The seed manages its own groups and `admin`.
	 *
	 * A user's `profile` (`role`, `organisation`, `headline`) is written to
	 * the account's profile fields, each a text or a map of texts by
	 * language.
	 *
	 * @param array<string, mixed> $seed     The seed, with its `users` and `groups`.
	 * @param string               $password The password for users this run creates.
	 * @param string               $language The language the run is in, '' for the seed's own.
	 *
	 * @return array<int, string> The ids of the users created by this run.
	 *
	 * @throws RuntimeException When a user cannot be created.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function ensureUsers(array $seed, string $password, string $language=''): array {
		$managed = [...array_column(array: (array)($seed['groups'] ?? []), column_key: 'id'), 'admin'];
		$created = [];
		foreach ((array)($seed['users'] ?? []) as $definition) {
			$userId = (string)$definition['id'];
			$user   = $this->userManager->get(uid: $userId);
			if ($user === null) {
				$user = $this->createUser(userId: $userId, password: $password);
				$created[] = $userId;
			}

			$this->applyProfile(user: $user, definition: $definition);
			$this->applyProfileFields(user: $user, fields: (array)($definition['profile'] ?? []), language: $language);
			$this->applyMemberships(user: $user, membership: ['wanted' => (array)($definition['groups'] ?? []), 'managed' => $managed]);
		}

		return $created;
	}//end ensureUsers()

	/**
	 * The users and groups a seed names that do not exist, for a seed that
	 * uses accounts made elsewhere (`"accounts": "existing"`) and so never
	 * creates or changes one.
	 *
	 * @param array<string, mixed> $seed The seed.
	 *
	 * @return array<int, string> The missing ids, users first, as `user:<id>` and `group:<id>`.
	 *
	 * @spec openspec/changes/demo-seed-from-data-folder/specs/demo-data-showcases/spec.md
	 */
	public function missing(array $seed): array {
		$missing = [];
		foreach ((array)($seed['users'] ?? []) as $definition) {
			if ($this->userManager->userExists(uid: (string)$definition['id']) === false) {
				$missing[] = 'user:' . (string)$definition['id'];
			}
		}

		foreach ((array)($seed['groups'] ?? []) as $definition) {
			if ($this->groupManager->groupExists(gid: (string)$definition['id']) === false) {
				$missing[] = 'group:' . (string)$definition['id'];
			}
		}

		return $missing;
	}//end missing()

	/**
	 * Create one demo user.
	 *
	 * @param string $userId   The user id.
	 * @param string $password The password.
	 *
	 * @return IUser The new user.
	 *
	 * @throws RuntimeException When Nextcloud refuses the user.
	 */
	private function createUser(string $userId, string $password): IUser {
		$user = $this->userManager->createUser(uid: $userId, password: $password);
		if ($user === false) {
			throw new RuntimeException(message: 'Could not create demo user ' . $userId);
		}

		return $user;
	}//end createUser()

	/**
	 * Bring a user's display name and e-mail to the seeded values.
	 *
	 * @param IUser                $user       The user.
	 * @param array<string, mixed> $definition The seed user.
	 *
	 * @return void
	 */
	private function applyProfile(IUser $user, array $definition): void {
		$displayName = (string)($definition['displayName'] ?? '');
		if ($displayName !== '' && $user->getDisplayName() !== $displayName) {
			$user->setDisplayName(displayName: $displayName);
		}

		$email = (string)($definition['email'] ?? '');
		if ($email !== '' && $user->getSystemEMailAddress() !== $email) {
			$user->setSystemEMailAddress(mailAddress: $email);
		}
	}//end applyProfile()

	/**
	 * Write a seed user's profile fields (`role`, `organisation`,
	 * `headline`) to their account, keeping each field's visibility. A
	 * field's value is a text, or a map of texts by language of which the
	 * run's language is taken, else English, else the first.
	 *
	 * @param IUser                $user     The user.
	 * @param array<string, mixed> $fields   The seed user's `profile`.
	 * @param string               $language The language the run is in, '' for the seed's own.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-demo-seed-user-profile/specs/demo-data-showcases/spec.md
	 */
	private function applyProfileFields(IUser $user, array $fields, string $language): void {
		if ($this->accountManager === null || $fields === []) {
			return;
		}

		$values = [];
		foreach (self::PROFILE_FIELDS as $key => $property) {
			$value = self::textIn(value: $fields[$key] ?? null, language: $language);
			if ($value !== null) {
				$values[$property] = $value;
			}
		}

		$this->writeProperties(user: $user, values: $values);
	}//end applyProfileFields()

	/**
	 * Write account properties, keeping each one's scope and verification,
	 * and update the account only when a value changed.
	 *
	 * @param IUser                 $user   The user.
	 * @param array<string, string> $values Each account property and its value.
	 *
	 * @return void
	 */
	private function writeProperties(IUser $user, array $values): void {
		if ($this->accountManager === null || $values === []) {
			return;
		}

		$account = $this->accountManager->getAccount(user: $user);
		$changed = false;
		foreach ($values as $property => $value) {
			$current = $account->getProperty(property: $property);
			if ($current->getValue() === $value) {
				continue;
			}

			$account->setProperty(
				property: $property,
				value: $value,
				scope: $current->getScope(),
				verified: $current->getVerified()
			);
			$changed = true;
		}

		if ($changed === true) {
			$this->accountManager->updateAccount(account: $account);
		}
	}//end writeProperties()

	/**
	 * Write each seeded birthday to the person's profile birthdate, as a
	 * number of days from the day the seed loads, so a birthdays list stays
	 * current: `{offsets: {uid: days}, year: 1985}`. The year (default
	 * 1985) only sets the age; a 29 February birthday takes 1984. A user
	 * that does not exist is skipped.
	 *
	 * @param array<string, mixed> $entry The seed's `birthdays`.
	 * @param string               $today Today, `YYYY-MM-DD`.
	 *
	 * @return array<string, string> The birthdate written per person.
	 *
	 * @spec openspec/changes/archive/2026-12-06-people-birthday-sort/specs/people-widget/spec.md
	 */
	public function seedBirthdays(array $entry, string $today): array {
		$offsets = (array)($entry['offsets'] ?? []);
		if ($this->accountManager === null || $offsets === []) {
			return [];
		}

		$year    = (int)($entry['year'] ?? 1985);
		$base    = (int)strtotime(datetime: $today.' 12:00:00 UTC');
		$written = [];
		foreach ($offsets as $userId => $days) {
			$user = $this->userManager->get(uid: (string)$userId);
			if ($user === null) {
				continue;
			}

			$monthDay = gmdate(format: 'm-d', timestamp: $base + ((int)$days * 86400));
			$born     = ($monthDay === '02-29' && checkdate(2, 29, $year) === false) ? 1984 : $year;
			$date     = sprintf('%04d-%s', $born, $monthDay);
			$this->writeProperties(user: $user, values: [IAccountManager::PROPERTY_BIRTHDATE => $date]);
			$written[(string)$userId] = $date;
		}

		return $written;
	}//end seedBirthdays()

	/**
	 * One text of a profile value: the text itself, or from a map by
	 * language the run's language, else English, else the first text.
	 *
	 * @param mixed  $value    A text or a map of texts by language.
	 * @param string $language The language the run is in, '' for the seed's own.
	 *
	 * @return string|null The text, null when there is none.
	 */
	private static function textIn(mixed $value, string $language): ?string {
		if (is_string(value: $value) === true) {
			return $value;
		}

		if (is_array(value: $value) === false || $value === []) {
			return null;
		}

		foreach ([$language, 'en'] as $wanted) {
			if ($wanted !== '' && is_string(value: ($value[$wanted] ?? null)) === true) {
				return $value[$wanted];
			}
		}

		$first = reset(array: $value);
		return is_string(value: $first) === true ? $first : null;
	}//end textIn()

	/**
	 * Add the user to its seeded groups and remove it from the other seed
	 * groups.
	 *
	 * @param IUser                               $user       The user.
	 * @param array<string, array<int, string>>   $membership `wanted`: the groups the seed gives the user;
	 *                                                        `managed`: the groups the seed manages.
	 *
	 * @return void
	 */
	private function applyMemberships(IUser $user, array $membership): void {
		$wanted = array_map(callback: 'strval', array: $membership['wanted']);
		foreach ($membership['managed'] as $groupId) {
			$group = $this->groupManager->get(gid: (string)$groupId);
			if ($group === null) {
				continue;
			}

			$isMember   = $group->inGroup(user: $user);
			$shouldJoin = in_array(needle: $groupId, haystack: $wanted, strict: true);
			if ($shouldJoin === true && $isMember === false) {
				$group->addUser(user: $user);
			} elseif ($shouldJoin === false && $isMember === true) {
				$group->removeUser(user: $user);
			}
		}
	}//end applyMemberships()
}//end class
