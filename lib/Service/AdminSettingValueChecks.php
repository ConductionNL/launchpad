<?php

/**
 * AdminSettingValueChecks
 *
 * Checks and normalises the values an administrator saves as admin settings.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;

/**
 * Checks and normalises the values an administrator saves as admin settings.
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
 *
 * @SuppressWarnings(PHPMD.StaticAccess) AdminSettingInput and QueryUrlTemplate are pure validators of their arguments.
 */
class AdminSettingValueChecks {
	/**
	 * Reads the settings back from their stored shape.
	 *
	 * @var StoredAdminSettings
	 */
	private readonly StoredAdminSettings $stored;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->stored = new StoredAdminSettings();
	}//end __construct()

	/**
	 * The most conversations that can be pinned.
	 *
	 * @var int
	 */
	public const PINNED_COMMUNITIES_MAX = StoredAdminSettings::PINNED_COMMUNITIES_MAX;

	/**
	 * The shape of a Talk conversation token.
	 *
	 * @var string
	 */
	public const COMMUNITY_TOKEN_PATTERN = StoredAdminSettings::COMMUNITY_TOKEN_PATTERN;

	/**
	 * Valid org-wide share permission levels (dashboard-sharing spec). Mirrors
	 * the per-dashboard permission levels on {@see Dashboard}.
	 *
	 * @var list<string>
	 */
	public const SHARE_PERMISSION_LEVELS = [
		Dashboard::PERMISSION_VIEW_ONLY,
		Dashboard::PERMISSION_ADD_ONLY,
		Dashboard::PERMISSION_FULL,
	];

	/**
	 * Reads a stored or submitted leaver handover back in its checked shape.
	 *
	 * @param mixed $value The handover as stored or submitted.
	 *
	 * @return mixed The checked handover.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function leaverHandover(mixed $value): mixed {
		return $this->stored->leaverHandover(value: $value);
	}//end leaverHandover()

	/**
	 * Validate the pinned communities an administrator saves: a list of at most
	 * {@see self::PINNED_COMMUNITIES_MAX} Talk conversation tokens. Surrounding
	 * blanks are trimmed, empty entries and duplicates are dropped.
	 *
	 * @param array $tokens The tokens as submitted.
	 *
	 * @return array<int, string> The tokens to store, in the order given.
	 *
	 * @throws InvalidArgumentException When an entry is not a token, or there are too many.
	 *
	 * @spec openspec/changes/archive/2026-11-17-engagement-communities/specs/communities-widget/spec.md#requirement-administrators-pin-official-communities-req-comm-003
	 */
	public function normalisePinnedCommunities(array $tokens): array {
		$clean = [];
		foreach ($tokens as $token) {
			$token = $this->checkedCommunityToken(token: $token);
			if ($token === '') {
				continue;
			}

			$clean[$token] = $token;
		}

		if (count($clean) > self::PINNED_COMMUNITIES_MAX) {
			throw new InvalidArgumentException(
				message: 'Invalid value for pinnedCommunities: at most ' . self::PINNED_COMMUNITIES_MAX . ' conversations can be pinned.'
			);
		}

		return array_values($clean);
	}//end normalisePinnedCommunities()

	/**
	 * One submitted community token, trimmed: empty when it is blank, the
	 * token when it is a Talk conversation token.
	 *
	 * @param mixed $token The entry as submitted.
	 *
	 * @return string The token, or '' for a blank entry.
	 *
	 * @throws InvalidArgumentException When the entry is not a token.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdminSettingInput is a stateless helper of pure functions.
	 */
	private function checkedCommunityToken(mixed $token): string {
		if (is_string($token) === true) {
			$token = trim($token);
		}

		if ($token === '') {
			return '';
		}

		if ($this->stored->isCommunityToken(token: $token) === false) {
			throw new InvalidArgumentException(
				message: "Invalid value for pinnedCommunities: '" . AdminSettingInput::shownValue(value: $token) . "' is not a Talk conversation token "
					. '(4 to 30 lowercase letters and digits).'
			);
		}

		return $token;
	}//end checkedCommunityToken()

	/**
	 * Clamp an admin-supplied quota value into `[QUOTA_MIN, QUOTA_MAX]`
	 * (dashboard-quota-limits REQ-QUOTA-001 / REQ-ASET-014).
	 *
	 * Non-integer / non-numeric input collapses to `0` (unlimited) so a
	 * malformed body can never disable an instance by persisting garbage,
	 * and a negative value clamps up to `0` rather than being rejected —
	 * matching the lenient clamp contract the other numeric settings use.
	 *
	 * @param mixed $value The raw value (from the request body or a stored row).
	 *
	 * @return int The clamped non-negative integer.
	 *
	 * @spec openspec/changes/archive/2026-06-14-dashboard-quota-limits/specs/dashboard-quota-limits/spec.md#requirement-req-quota-001-quota-admin-settings
	 */
	public function clampQuota(mixed $value): int {
		if (is_int($value) === false && is_numeric($value) === false) {
			return AdminSettingsService::QUOTA_MIN;
		}

		$int = (int)$value;
		if ($int < AdminSettingsService::QUOTA_MIN) {
			return AdminSettingsService::QUOTA_MIN;
		}

		if ($int > AdminSettingsService::QUOTA_MAX) {
			return AdminSettingsService::QUOTA_MAX;
		}

		return $int;
	}//end clampQuota()

	/**
	 * Validate a `quicksearch_fallback_target` value (REQ-QSEARCH-004
	 * "Fallback template validation" scenario). Valid values are the two
	 * literal targets, or an `https` URL template containing the
	 * `{query}` placeholder.
	 *
	 * @param string|null $value the candidate value.
	 *
	 * @return bool true when `$value` is a valid fallback target.
	 *
	 * @spec openspec/specs/tile-quick-search/spec.md
	 */
	public function isValidQuicksearchFallbackTarget(?string $value): bool {
		if ($value === null) {
			return false;
		}

		if ($value === AdminSettingsService::QUICKSEARCH_FALLBACK_NONE || $value === AdminSettingsService::QUICKSEARCH_FALLBACK_UNIFIED_SEARCH) {
			return true;
		}

		return $this->isValidQuicksearchFallbackUrlTemplate(value: $value);
	}//end isValidQuicksearchFallbackTarget()

	/**
	 * Validate the `https` + `{query}`-placeholder shape of a web-search
	 * fallback URL template (REQ-QSEARCH-004). Substitutes a harmless
	 * probe string for `{query}` before validating so a template like
	 * `https://example.org/search?q={query}` — not a valid URL as
	 * written — validates correctly.
	 *
	 * @param string $value the candidate URL template.
	 *
	 * @return bool true when `$value` is a valid `https` URL template
	 *              containing `{query}`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) QueryUrlTemplate is a stateless helper of pure functions.
	 */
	private function isValidQuicksearchFallbackUrlTemplate(string $value): bool {
		return (new QueryUrlTemplate())->isValid(value: $value);
	}//end isValidQuicksearchFallbackUrlTemplate()

	/**
	 * Normalise an admin-supplied extension allow-list.
	 *
	 * Lowercases each entry, strips leading dots, drops anything that
	 * is not a bare alphanumeric token, de-duplicates, and falls back
	 * to the default allow-list when the input collapses to empty —
	 * the admin cannot brick the feature by saving an empty list.
	 *
	 * @param array $input Raw admin input.
	 *
	 * @return array<int, string> The normalised allow-list.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdminSettingInput is a stateless helper of pure functions.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function normaliseExtensions(array $input): array {
		$normalised = [];
		foreach ($input as $value) {
			$token = AdminSettingInput::extensionToken(value: $value);
			if ($token !== null) {
				$normalised[$token] = $token;
			}
		}

		if (count($normalised) === 0) {
			return AdminSettingsService::DEFAULT_LINK_CREATE_FILE_EXTENSIONS;
		}

		return array_values(array: $normalised);
	}//end normaliseExtensions()

	/**
	 * Whether a value is one of the sharing modes: everyone, groups or none (REQ-SHARE-015).
	 *
	 * @param mixed $value The submitted mode.
	 *
	 * @return bool True for a known mode.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function isSharingMode(mixed $value): bool {
		return in_array(needle: $value, haystack: SharingLimits::ALLOWED_MODES, strict: true);
	}//end isSharingMode()

	/**
	 * Whether a value is one of the recipient scopes: everyone or shared-groups (REQ-SHARE-014).
	 *
	 * @param mixed $value The submitted scope.
	 *
	 * @return bool True for a known scope.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function isRecipientScope(mixed $value): bool {
		return in_array(needle: $value, haystack: SharingLimits::SCOPES, strict: true);
	}//end isRecipientScope()
}//end class
