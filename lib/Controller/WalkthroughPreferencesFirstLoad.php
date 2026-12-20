<?php

/**
 * WalkthroughPreferencesFirstLoad
 *
 * The walkthrough preferences the workspace page carries for the app shell.
 *
 * @category  Controller
 * @package   OCA\LaunchPad\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

use OCA\LaunchPad\AppInfo\Application;
use OCA\LaunchPad\Service\PreferenceKey;
use OCP\IConfig;

/**
 * `{seen, progress}`: what `GET /api/preferences/{key}` answers for the
 * walkthrough's completion key and its `-progress` twin, for the page's
 * `walkthrough_preferences` key (REQ-INIT-010).
 *
 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
 */
class WalkthroughPreferencesFirstLoad {
	/**
	 * The walkthrough's completion key (`manifest.walkthrough.completionConfigKey`).
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'walkthrough_completed_version';

	/**
	 * Constructor.
	 *
	 * @param IConfig       $config The caller's stored preferences.
	 * @param PreferenceKey $keys   The user value a preference key is stored under.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly PreferenceKey $keys,
	) {
	}//end __construct()

	/**
	 * Both preferences as stored (null when unset); null without a user.
	 *
	 * @param string $userId The caller's uid.
	 *
	 * @return array{seen: string|null, progress: string|null}|null The preferences, or null.
	 *
	 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
	 */
	public function firstLoad(string $userId): ?array {
		if ($userId === '') {
			return null;
		}

		return [
			'seen'     => $this->stored(userId: $userId, key: self::CONFIG_KEY),
			'progress' => $this->stored(userId: $userId, key: self::CONFIG_KEY.'-progress'),
		];
	}//end firstLoad()

	/**
	 * Every preference the caller stored, as nextcloud-vue reads them from the page; null without a user.
	 *
	 * `{values: {<stored key>: <value>}}`, each key as `GET /api/preferences/{key}`
	 * stores it (`pref_` stripped); a key never set is absent and `values` is
	 * always a JSON object, so the saved-view menu and list-column reads need
	 * no request (REQ-INIT-015).
	 *
	 * @param string $userId The caller's uid.
	 *
	 * @return array{values: object}|null The carried preferences, or null.
	 *
	 * @spec openspec/specs/initial-state-contract/spec.md#REQ-INIT-015
	 */
	public function everyPreference(string $userId): ?array {
		if ($userId === '') {
			return null;
		}

		return ['values' => (object)$this->storedValues(userId: $userId)];
	}//end everyPreference()

	/**
	 * The caller's non-empty `pref_` values, keyed without `pref_`.
	 *
	 * @param string $userId The caller's uid.
	 *
	 * @return array<string, string> Stored key to stored value.
	 *
	 * @spec openspec/specs/initial-state-contract/spec.md#REQ-INIT-015
	 */
	private function storedValues(string $userId): array {
		$values = [];
		foreach ($this->config->getUserKeys(userId: $userId, appName: Application::APP_ID) as $stored) {
			$value = $this->config->getUserValue(userId: $userId, appName: Application::APP_ID, key: $stored, default: '');
			if (str_starts_with($stored, 'pref_') === true && $value !== '') {
				$values[substr($stored, 5)] = $value;
			}
		}

		return $values;
	}//end storedValues()

	/**
	 * One preference as `GET /api/preferences/{key}` reads it.
	 *
	 * @param string $userId The caller's uid.
	 * @param string $key    The preference key as the browser names it.
	 *
	 * @return string|null The stored value, or null when unset.
	 *
	 * @spec openspec/changes/shell-boot-reads-from-initial-state/tasks.md#task-1
	 */
	private function stored(string $userId, string $key): ?string {
		$value = $this->config->getUserValue(
			userId: $userId,
			appName: Application::APP_ID,
			key: $this->keys->stored(key: $key),
			default: ''
		);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end stored()
}//end class
