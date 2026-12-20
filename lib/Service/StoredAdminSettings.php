<?php

/**
 * StoredAdminSettings
 *
 * Reads admin settings back from their stored shape: every reader turns a
 * missing, hand-edited or outdated row into the safe default instead of
 * passing it on.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\AdminSettingKey;

/**
 * The read side of the admin settings: stored value in, safe value out.
 *
 * Kept apart from {@see AdminSettingsService}, which validates and writes,
 * so each reader can be tested on its own and the service stays small.
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
 */
class StoredAdminSettings {

	/**
	 * Most Talk conversations an administrator may pin (engagement-communities D3).
	 *
	 * @var int
	 */
	public const PINNED_COMMUNITIES_MAX = 20;

	/**
	 * The shape of a Talk conversation token (engagement-communities D3).
	 *
	 * @var string
	 */
	public const COMMUNITY_TOKEN_PATTERN = '/^[a-z0-9]{4,30}$/';

	/**
	 * Whether a value is a Talk conversation token.
	 *
	 * @param mixed $token The value.
	 *
	 * @return bool True for 4 to 30 lowercase letters and digits.
	 *
	 * @spec openspec/changes/archive/2026-11-17-engagement-communities/specs/communities-widget/spec.md#requirement-administrators-pin-official-communities-req-comm-003
	 */
	public function isCommunityToken(mixed $token): bool {
		return is_string($token) === true && preg_match(pattern: self::COMMUNITY_TOKEN_PATTERN, subject: $token) === 1;
	}//end isCommunityToken()

	/**
	 * The pinned communities as stored, keeping only the entries that are
	 * tokens, without duplicates, at most {@see self::PINNED_COMMUNITIES_MAX}.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return array<int, string> The pinned tokens, in the order pinned.
	 *
	 * @spec openspec/changes/archive/2026-11-17-engagement-communities/specs/communities-widget/spec.md#requirement-administrators-pin-official-communities-req-comm-003
	 */
	public function pinnedCommunities(mixed $stored): array {
		if (is_array($stored) === false) {
			return [];
		}

		$tokens = array_filter(
			array: array_values($stored),
			callback: fn (mixed $token): bool => $this->isCommunityToken(token: $token)
		);

		return array_slice(array: array_values(array_unique($tokens)), offset: 0, length: self::PINNED_COMMUNITIES_MAX);
	}//end pinnedCommunities()

	/**
	 * A stored list as it is read back: a list, empty when unset or not a list.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return list<mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-17-engagement-announcements/tasks.md#task-2
	 */
	public function plainList(mixed $stored): array {
		if (is_array($stored) === false) {
			return [];
		}

		return array_values($stored);
	}//end plainList()

	/**
	 * A stored group list as ids, empty for anything else.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return list<string> The group ids.
	 *
	 * @spec openspec/changes/archive/2026-11-17-record-parity-requirements/specs/dashboard-sharing/spec.md#requirement-administrators-decide-who-may-share-and-with-whom-req-share-014
	 */
	public function groupIds(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter(array_map('strval', $value), static fn (string $id): bool => $id !== ''));
	}//end groupIds()

	/**
	 * A stored recipient scope, `everyone` for anything unknown (today's behaviour).
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string One of SharingLimits::SCOPES.
	 *
	 * @spec openspec/changes/archive/2026-11-17-record-parity-requirements/specs/dashboard-sharing/spec.md#requirement-administrators-decide-who-may-share-and-with-whom-req-share-014
	 */
	public function recipientScope(mixed $value): string {
		if (in_array($value, SharingLimits::SCOPES, true) === false) {
			return SharingLimits::SCOPE_EVERYONE;
		}

		return $value;
	}//end recipientScope()

	/**
	 * The "Sharing allowed for" choice: Nobody when stored, otherwise `groups`
	 * when groups are set and `everyone` when not (REQ-SHARE-014).
	 *
	 * REQ-SHARE-015: Everyone, Only these groups or Nobody.
	 *
	 * @param array<string, mixed> $settings The stored settings by key.
	 *
	 * @return string One of SharingLimits::ALLOWED_MODES.
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 */
	public function allowedMode(array $settings): string {
		if (($settings[AdminSettingKey::SHARING_ALLOWED->value] ?? null) === SharingLimits::ALLOWED_NONE) {
			return SharingLimits::ALLOWED_NONE;
		}

		if ($this->groupIds(value: $settings[AdminSettingKey::SHARING_ALLOWED_GROUPS->value] ?? null) === []) {
			return SharingLimits::ALLOWED_EVERYONE;
		}

		return SharingLimits::ALLOWED_GROUPS;
	}//end allowedMode()

	/**
	 * A leaver handover in its stored shape; anything else reads as not set.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return array{manager: bool, fallbackUid: string}
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-choose-where-a-leavers-dashboards-go-req-share-016
	 */
	public function leaverHandover(mixed $value): array {
		if (is_array($value) === false) {
			$value = [];
		}

		$fallback = $value['fallbackUid'] ?? '';
		if (is_string($fallback) === false) {
			$fallback = '';
		}

		return [
			'manager'     => ($value['manager'] ?? false) === true,
			'fallbackUid' => trim(string: $fallback),
		];
	}//end leaverHandover()

	/**
	 * The stored office networks as a list of strings.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md
	 */
	public function officeNetworks(mixed $stored): array {
		if (is_array($stored) === false) {
			return [];
		}

		return array_values(array_filter($stored, 'is_string'));
	}//end officeNetworks()

	/**
	 * A stored boolean that is on unless it was explicitly switched off.
	 *
	 * @param array<string, mixed> $settings The stored settings by key.
	 * @param AdminSettingKey      $key      The setting.
	 *
	 * @return bool False only for a stored `false`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 */
	public function onUnlessOff(array $settings, AdminSettingKey $key): bool {
		return ($settings[$key->value] ?? true) !== false;
	}//end onUnlessOff()
}//end class
