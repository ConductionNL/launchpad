<?php

/**
 * DemoSeedUserSettings
 *
 * Gives the accounts a demo seed creates the same Nextcloud settings the
 * example set gives its cast: the first-run wizard stays closed, the weather
 * widget has a location, and each app's first-visit support dialog is marked
 * seen. Only a short list of Nextcloud's own settings is accepted, and every
 * write is recorded so removing the seed puts the old value back.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/changes/seed-accounts-share-cast-settings/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCP\IConfig;

/**
 * Write and restore the listed user settings of a seed's accounts.
 *
 * @spec openspec/changes/seed-accounts-share-cast-settings/specs/demo-data-showcases/spec.md
 */
class DemoSeedUserSettings {

	/**
	 * Nextcloud's own user settings a seed may write, by app.
	 *
	 * @var array<string, list<string>>
	 */
	private const LISTED = [
		'firstrunwizard' => ['show'],
		'weather_status' => ['mode', 'address', 'lat', 'lon', 'altitude'],
	];

	/**
	 * The first-visit support dialog flag, for any app (apps keep it with or without the `pref_` prefix).
	 *
	 * @var list<string>
	 */
	private const SUPPORT_KEYS = ['support-dialog-seen', 'pref_support-dialog-seen'];

	/**
	 * What a read of an unset setting returns here.
	 */
	private const UNSET = "\0unset";

	/**
	 * Constructor.
	 *
	 * @param IConfig $config The user settings.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Whether a seed may write this setting.
	 *
	 * @param string $app The app that owns the setting.
	 * @param string $key The setting.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/seed-accounts-share-cast-settings/specs/demo-data-showcases/spec.md
	 */
	public static function isListed(string $app, string $key): bool {
		if (in_array(needle: $key, haystack: self::SUPPORT_KEYS, strict: true) === true) {
			return $app !== '';
		}

		return in_array(needle: $key, haystack: (self::LISTED[$app] ?? []), strict: true);
	}//end isListed()

	/**
	 * Write the settings for every account, only where the value differs.
	 *
	 * @param list<string>                     $users    The accounts the seed made.
	 * @param array<int, array<string, mixed>> $settings Each `app`, `key`, `value`.
	 *
	 * @return list<array<string, mixed>> One entry per write: `user`, `app`, `key`, `new`, `old` (null when unset).
	 *
	 * @throws InvalidArgumentException When a setting is not on the list; nothing is written then.
	 *
	 * @spec openspec/changes/seed-accounts-share-cast-settings/specs/demo-data-showcases/spec.md
	 */
	public function apply(array $users, array $settings): array {
		$this->assertListed(settings: $settings);
		$record = [];
		foreach ($users as $user) {
			foreach ($settings as $setting) {
				$record[] = $this->writeOne(user: $user, setting: $setting);
			}
		}

		return array_values(array_filter(array: $record));
	}//end apply()

	/**
	 * Refuse the whole list when one setting is not on it.
	 *
	 * @param array<int, array<string, mixed>> $settings Each `app`, `key`, `value`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a setting is not on the list.
	 */
	private function assertListed(array $settings): void {
		foreach ($settings as $setting) {
			$name = (string)($setting['app'] ?? '').' '.(string)($setting['key'] ?? '');
			if (self::isListed(app: (string)($setting['app'] ?? ''), key: (string)($setting['key'] ?? '')) === false) {
				throw new InvalidArgumentException(message: 'The seed may not write the setting '.$name);
			}
		}
	}//end assertListed()

	/**
	 * Put the old values back, leaving a value that changed after the seed wrote it.
	 *
	 * @param array<int, array<string, mixed>> $record What apply() returned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/seed-accounts-share-cast-settings/specs/demo-data-showcases/spec.md
	 */
	public function restore(array $record): void {
		foreach ($record as $entry) {
			$user = (string)$entry['user'];
			$app  = (string)$entry['app'];
			$key  = (string)$entry['key'];
			if ($this->config->getUserValue(userId: $user, appName: $app, key: $key, default: '') !== (string)$entry['new']) {
				continue;
			}

			if ($entry['old'] === null) {
				$this->config->deleteUserValue(userId: $user, appName: $app, key: $key);
				continue;
			}

			$this->config->setUserValue(userId: $user, appName: $app, key: $key, value: (string)$entry['old']);
		}
	}//end restore()

	/**
	 * The old value for the record: null when the setting was unset.
	 *
	 * @param string $old What the read gave.
	 *
	 * @return string|null
	 */
	private function previous(string $old): ?string {
		if ($old === self::UNSET) {
			return null;
		}

		return $old;
	}//end previous()

	/**
	 * Write one setting for one account.
	 *
	 * @param string               $user    The account.
	 * @param array<string, mixed> $setting The `app`, `key` and `value`.
	 *
	 * @return array<string, mixed>|null The record entry, or null when the value was already right.
	 */
	private function writeOne(string $user, array $setting): ?array {
		$entry = [
			'user' => $user,
			'app'  => (string)$setting['app'],
			'key'  => (string)$setting['key'],
			'new'  => (string)($setting['value'] ?? ''),
		];
		$old   = $this->config->getUserValue(userId: $user, appName: $entry['app'], key: $entry['key'], default: self::UNSET);
		if ($old === $entry['new']) {
			return null;
		}

		$this->config->setUserValue(userId: $user, appName: $entry['app'], key: $entry['key'], value: $entry['new']);
		$entry['old'] = $this->previous(old: $old);
		return $entry;
	}//end writeOne()
}//end class
