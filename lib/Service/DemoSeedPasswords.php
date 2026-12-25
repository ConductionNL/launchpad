<?php

/**
 * DemoSeedPasswords
 *
 * Brings the existing users of a demo seed to one password. An example set
 * that runs the seed with a run password asks for this (seed option
 * `followPassword`), so a changed demo password reaches the seed's own users
 * too, not only the ones the run creates. A user whose password already
 * matches is left alone; users the seed does not name are never touched.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\IUserManager;

/**
 * Sets the password of a seed's existing users when it differs.
 *
 * @spec openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
 */
class DemoSeedPasswords {
	/**
	 * Constructor.
	 *
	 * @param IUserManager $users Reads, checks and updates the accounts.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserManager $users,
	) {
	}//end __construct()

	/**
	 * Give every existing user the seed names this password, where it differs.
	 *
	 * @param array<string, mixed> $seed     The seed definition, with its `users`.
	 * @param string               $password The password; '' changes nothing.
	 *
	 * @return list<string> The ids of the users whose password changed.
	 *
	 * @spec openspec/changes/demo-seed-hook/specs/demo-data-showcases/spec.md#requirement-an-example-set-loads-a-demo-seed-through-the-seed-hook
	 */
	public function follow(array $seed, string $password): array {
		if ($password === '') {
			return [];
		}

		$changed = [];
		foreach ((array)($seed['users'] ?? []) as $definition) {
			$userId = (string)($definition['id'] ?? '');
			if ($this->update(userId: $userId, password: $password) === true) {
				$changed[] = $userId;
			}
		}

		return $changed;
	}//end follow()

	/**
	 * Set one existing user's password when it differs.
	 *
	 * @param string $userId   The user id.
	 * @param string $password The password.
	 *
	 * @return bool Whether the password changed.
	 */
	private function update(string $userId, string $password): bool {
		$user = $this->users->get(uid: $userId);
		if ($user === null || $this->users->checkPassword(loginName: $userId, password: $password) !== false) {
			return false;
		}

		return $user->setPassword(password: $password);
	}//end update()
}//end class
