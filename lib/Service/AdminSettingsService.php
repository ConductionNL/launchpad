<?php

/**
 * AdminSettingsService
 *
 * Service for managing admin settings.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\AdminSetting;
use OCA\LaunchPad\Db\AdminSettingKey;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCP\IAppConfig;

/**
 * Service for managing admin settings.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One accessor/validator pair
 *     per admin setting, and there are many settings. The complexity is the sum
 *     of many trivial members rather than any intricate logic, so splitting the
 *     class would scatter the settings surface without simplifying anything.
 * @spec                                             openspec/changes/groupfolder-storage-backend/tasks.md#task-7
 *
 */
class AdminSettingsService {
	/**
	 * Constructor
	 *
	 * @param AdminSettingMapper        $settingMapper  The admin setting mapper.
	 * @param TileLaunchSettings|null   $tileLaunch     Checks the program schemes and SSO launch templates; built when not injected.
	 * @param DefaultAppSetting|null    $defaultApp     Sets or gives back the instance default app (REQ-PSP-003); without it the toggle is only stored.
	 * @param OfficeNetworkService|null $officeNetworks Checks the office network ranges (REQ-TIA-001).
	 * @param IAppConfig|null           $appConfig      Reads the allowed websites mode (REQ-ASET-021).
	 */
	public function __construct(
		private readonly AdminSettingMapper $settingMapper,
		?TileLaunchSettings $tileLaunch = null,
		private readonly ?DefaultAppSetting $defaultApp = null,
		private readonly ?OfficeNetworkService $officeNetworks = null,
		private readonly ?IAppConfig $appConfig = null,
	) {
		$this->tileLaunch = ($tileLaunch ?? new TileLaunchSettings());
		$this->checks     = new AdminSettingValueChecks();
		$this->reader     = new AdminSettingsReader(
			tileLaunch: $this->tileLaunch,
			checks: $this->checks,
			officeNetworks: $officeNetworks,
			appConfig: $appConfig
		);
	}//end __construct()

	/**
	 * Checks and normalises the values an administrator saves.
	 *
	 * @var AdminSettingValueChecks
	 */
	private readonly AdminSettingValueChecks $checks;

	/**
	 * Builds the settings, with their defaults, from the stored rows.
	 *
	 * @var AdminSettingsReader
	 */
	private readonly AdminSettingsReader $reader;

	/**
	 * Checks the program schemes and SSO launch templates (launcher-tile-launch-types).
	 *
	 * @var TileLaunchSettings
	 */
	private readonly TileLaunchSettings $tileLaunch;

	/**
	 * Default link-button-widget createFile extension allow-list
	 * (REQ-LBN-004). Mirrored on
	 * {@see \OCA\LaunchPad\Service\FileService::DEFAULT_ALLOWED_EXTENSIONS}
	 * so the admin UI can render the default before
	 * {@see FileService::getAllowedExtensions()} is consulted.
	 *
	 * @var array<int, string>
	 */
	public const DEFAULT_LINK_CREATE_FILE_EXTENSIONS = [
		'txt',
		'md',
		'docx',
		'xlsx',
		'csv',
		'odt',
	];

	/**
	 * Get all admin settings with defaults.
	 *
	 * @return array The settings array.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function getSettings(): array {
		return $this->reader->settings(settings: $this->settingMapper->getAllAsArray());
	}//end getSettings()








	/**
	 * Validate the pinned communities an administrator saves.
	 *
	 * @param array $tokens The tokens as submitted.
	 *
	 * @return array<int, string> The tokens to store, in the order given.
	 *
	 * @throws InvalidArgumentException When an entry is not a token, or there are too many.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function normalisePinnedCommunities(array $tokens): array {
		return $this->checks->normalisePinnedCommunities(tokens: $tokens);
	}//end normalisePinnedCommunities()

	/**
	 * Clamp a quota to the range QUOTA_MIN to QUOTA_MAX; a non-number becomes QUOTA_MIN.
	 *
	 * @param mixed $value The quota as stored or submitted.
	 *
	 * @return int The clamped quota.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function clampQuota(mixed $value): int {
		return $this->checks->clampQuota(value: $value);
	}//end clampQuota()

	/**
	 * Whether a value is a valid quicksearch fallback target.
	 *
	 * @param string|null $value The target.
	 *
	 * @return bool True when the target is valid.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function isValidQuicksearchFallbackTarget(?string $value): bool {
		return $this->checks->isValidQuicksearchFallbackTarget(value: $value);
	}//end isValidQuicksearchFallbackTarget()

	/**
	 * Most Talk conversations an administrator may pin (engagement-communities D3).
	 *
	 * @var int
	 */
	public const PINNED_COMMUNITIES_MAX = AdminSettingValueChecks::PINNED_COMMUNITIES_MAX;

	/**
	 * The shape of a Talk conversation token (engagement-communities D3).
	 *
	 * @var string
	 */
	public const COMMUNITY_TOKEN_PATTERN = AdminSettingValueChecks::COMMUNITY_TOKEN_PATTERN;



	/**
	 * Lower bound for the numeric quota settings (dashboard-quota-limits
	 * REQ-QUOTA-001). `0` means unlimited.
	 *
	 * @var int
	 */
	public const QUOTA_MIN = 0;

	/**
	 * Upper bound for the numeric quota settings (dashboard-quota-limits
	 * REQ-QUOTA-001). Values above this are clamped down.
	 *
	 * @var int
	 */
	public const QUOTA_MAX = 10000;


	/**
	 * Tile-quick-search REQ-QSEARCH-004: no-match fallback disabled — Enter
	 * on a zero-match query takes no navigation action.
	 *
	 * @var string
	 */
	public const QUICKSEARCH_FALLBACK_NONE = 'none';

	/**
	 * Tile-quick-search REQ-QSEARCH-004: no-match fallback hands the query
	 * to Nextcloud unified search.
	 *
	 * @var string
	 */
	public const QUICKSEARCH_FALLBACK_UNIFIED_SEARCH = 'unified-search';

	/**
	 * Default `quicksearch_fallback_target` when no admin setting row
	 * exists — no navigation on no-match Enter (REQ-QSEARCH-004 "No
	 * fallback configured" scenario is the safe out-of-the-box default).
	 *
	 * @var string
	 */
	public const DEFAULT_QUICKSEARCH_FALLBACK_TARGET = self::QUICKSEARCH_FALLBACK_NONE;



	/**
	 * The settings updateSettings() writes as given, by input name.
	 *
	 * @var array<string, string>
	 */
	private const PLAIN_SETTINGS = [
		'defaultPermLevel' => AdminSetting::KEY_DEFAULT_PERMISSION_LEVEL,
		'allowUserDash'    => AdminSetting::KEY_ALLOW_USER_DASHBOARDS,
		'allowMultiDash'   => AdminSetting::KEY_ALLOW_MULTIPLE_DASHBOARDS,
		'defaultGridCols'  => AdminSetting::KEY_DEFAULT_GRID_COLUMNS,
	];

	/**
	 * Update admin settings. A setting that is absent or null is left as it is.
	 *
	 * @param array<string, mixed> $settings The settings to write, by name:
	 *                                       `defaultPermLevel` (default permission level),
	 *                                       `allowUserDash` and `allowMultiDash` (allow user and
	 *                                       multiple dashboards), `defaultGridCols` (default grid
	 *                                       columns), `linkCreateFileExts` (link-button-widget
	 *                                       createFile extension allow-list, REQ-LBN-004),
	 *                                       `defaultSharePermissionLevel` and `forcedShareGroups`
	 *                                       (org-wide default share permission level and the groups
	 *                                       every new dashboard is force-shared with,
	 *                                       dashboard-sharing spec), `legacyWidgetBridgeEnabled`
	 *                                       (legacy-widget-bridge spec), `maxDashboardsPerUser` and
	 *                                       `maxWidgetsPerDashboard` (quotas, `0` = unlimited,
	 *                                       clamped to `[0, 10000]`, REQ-QUOTA-001),
	 *                                       `quicksearchFallbackTarget` (`'none'`,
	 *                                       `'unified-search'` or an `https` URL template containing
	 *                                       `{query}`, REQ-QSEARCH-004) and
	 *                                       `pinnedCommunities` (Talk conversation tokens,
	 *                                       at most 20, REQ-COMM-003).
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When `defaultSharePermissionLevel` or
	 *                                   `quicksearchFallbackTarget` is not a valid value.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-2
	 */
	public function updateSettings(array $settings): void {
		(new AdminSettingsValidator())->assertValidCoreSettings(settings: $settings);
		foreach (self::PLAIN_SETTINGS as $name => $key) {
			$this->persistIfGiven(key: $key, value: $settings[$name] ?? null);
		}

		$extensions = $settings['linkCreateFileExts'] ?? null;
		if ($extensions !== null) {
			$this->settingMapper->setSetting(
				key: AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS,
				value: $this->checks->normaliseExtensions(input: $extensions)
			);
		}

		$this->persistQuotaAndQuicksearchSettings(settings: $settings);

		$this->persistSharingLimits(
			allowedGroups: $settings['sharingAllowedGroups'] ?? null,
			recipientScope: $settings['sharingRecipientScope'] ?? null
		);
		$this->persistSharingPolicy(settings: $settings);
		$this->persistLeaverHandover(handover: $settings['leaverHandover'] ?? null);

		$this->persistSharingAndBridgeSettings(
			sharePermission: $settings['defaultSharePermissionLevel'] ?? null,
			forcedShareGroups: $settings['forcedShareGroups'] ?? null,
			bridgeEnabled: $settings['legacyWidgetBridgeEnabled'] ?? null
		);

		$this->persistIfGiven(key: AdminSettingKey::FILTER_TELEMETRY_ENABLED->value, value: $settings['filterTelemetryEnabled'] ?? null);
		$this->persistTileLaunchSettings(settings: $settings);
		$this->persistAnnouncementEditorGroups(groups: $settings['announcementEditorGroups'] ?? null);

		$this->persistOfficeNetworks(ranges: $settings['officeNetworks'] ?? null);
		$this->persistDefaultApp(enabled: $settings['defaultAppEnabled'] ?? null);

		// Engagement-communities REQ-COMM-003: validated before it is stored.
		$pinned = $settings['pinnedCommunities'] ?? null;
		if (is_array($pinned) === true) {
			$this->settingMapper->setSetting(
				key: AdminSetting::KEY_PINNED_COMMUNITIES,
				value: $this->checks->normalisePinnedCommunities(tokens: $pinned)
			);
		}
	}//end updateSettings()

	/**
	 * Switch LaunchPad being the default app (REQ-PSP-003) when a value is given.
	 *
	 * Through {@see DefaultAppSetting} switching off gives the default app back
	 * and switching on sets it when none is chosen; without that service only
	 * the toggle is stored.
	 *
	 * @param mixed $enabled The new toggle value, or null to leave it as it is.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the value is not a boolean.
	 *
	 * @spec openspec/specs/dashboard-public-share/spec.md#requirement-the-start-page-offers-a-way-in-for-staff-req-psp-003
	 */
	private function persistDefaultApp(mixed $enabled): void {
		if ($enabled === null) {
			return;
		}

		if (is_bool($enabled) === false) {
			throw new InvalidArgumentException(message: 'defaultAppEnabled must be a boolean.');
		}

		if ($this->defaultApp !== null) {
			$this->defaultApp->setEnabled(enabled: $enabled);
			return;
		}

		$this->settingMapper->setSetting(key: AdminSettingKey::DEFAULT_APP_ENABLED->value, value: $enabled);
	}//end persistDefaultApp()

	/**
	 * Persist the announcement editor groups when given, normalised like the forced-share groups.
	 *
	 * @param mixed $groups The group ids, or null to leave the setting as it is.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the value is not a list.
	 *
	 * @spec openspec/changes/archive/2026-11-17-engagement-announcements/tasks.md#task-2
	 */
	private function persistAnnouncementEditorGroups(mixed $groups): void {
		if ($groups === null) {
			return;
		}

		if (is_array($groups) === false) {
			throw new InvalidArgumentException(message: 'announcementEditorGroups must be a list of group ids.');
		}

		$this->settingMapper->setSetting(
			key: AdminSetting::KEY_ANNOUNCEMENT_EDITOR_GROUPS,
			value: $this->normaliseGroupList(input: $groups)
		);
	}//end persistAnnouncementEditorGroups()

	/**
	 * Persist the program schemes and the SSO launch templates, each checked whole first.
	 *
	 * Both are checked before either is written, so a refused value leaves
	 * both as they were.
	 *
	 * @param array<string, mixed> $settings The settings: `tileAllowedSchemes` and `ssoLaunchTemplates`.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException Naming the scheme or template refused.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-launch-types/specs/tiles/spec.md#requirement-a-tile-can-start-a-program-on-the-users-computer-req-tlt-001
	 */
	private function persistTileLaunchSettings(array $settings): void {
		$writes = [];
		if (($settings['tileAllowedSchemes'] ?? null) !== null) {
			$writes[AdminSetting::KEY_TILE_ALLOWED_SCHEMES] = $this->tileLaunch->schemes(input: $settings['tileAllowedSchemes']);
		}

		if (($settings['ssoLaunchTemplates'] ?? null) !== null) {
			$writes[AdminSetting::KEY_SSO_LAUNCH_TEMPLATES] = $this->tileLaunch->templates(input: $settings['ssoLaunchTemplates']);
		}

		foreach ($writes as $key => $value) {
			$this->settingMapper->setSetting(key: $key, value: $value);
		}
	}//end persistTileLaunchSettings()

	/**
	 * Store the office networks when given, refusing the whole list when one range is malformed.
	 *
	 * @param array<mixed>|null $ranges The entered ranges, or null to leave them as they are.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a range is not a valid CIDR range; nothing is stored then.
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md#requirement-administrators-declare-the-office-networks-req-tia-001
	 */
	private function persistOfficeNetworks(?array $ranges): void {
		if ($ranges === null) {
			return;
		}

		if ($this->officeNetworks === null) {
			throw new InvalidArgumentException(message: 'Office networks cannot be checked here');
		}

		$this->settingMapper->setSetting(
			key: AdminSetting::KEY_OFFICE_NETWORKS,
			value: $this->officeNetworks->normaliseRanges(ranges: $ranges)
		);
	}//end persistOfficeNetworks()

	/**
	 * Write one setting when a value is given.
	 *
	 * @param string $key   The setting key.
	 * @param mixed  $value The value, or null to leave the setting as it is.
	 *
	 * @return void
	 */
	private function persistIfGiven(string $key, mixed $value): void {
		if ($value !== null) {
			$this->settingMapper->setSetting(key: $key, value: $value);
		}
	}//end persistIfGiven()

	/**
	 * Persist the per-user quota limits and the quick-search fallback target.
	 *
	 * Extracted from {@see self::updateSettings()} so the main entry point
	 * stays under the method-length threshold. Each value is only written
	 * when non-null (partial-patch contract).
	 *
	 * @param array<string, mixed> $settings The settings: `maxDashboardsPerUser` (per-user
	 *                                       dashboard quota), `maxWidgetsPerDashboard`
	 *                                       (per-dashboard widget quota) and
	 *                                       `quicksearchFallbackTarget` (no-match fallback target).
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the fallback target is invalid.
	 */
	private function persistQuotaAndQuicksearchSettings(array $settings): void {
		$this->persistQuotas(settings: $settings);

		$fallback = $settings['quicksearchFallbackTarget'] ?? null;
		if ($fallback !== null) {
			$this->persistQuicksearchFallbackTarget(target: $fallback);
		}
	}//end persistQuotaAndQuicksearchSettings()

	/**
	 * Persist the per-user dashboard quota and the per-dashboard widget quota
	 * that are given.
	 *
	 * Dashboard-quota-limits REQ-QUOTA-001 / REQ-ASET-014: the numeric quotas
	 * are clamped into `[0, 10000]` so a negative or out-of-range value is
	 * never stored.
	 *
	 * @param array<string, mixed> $settings The settings, with `maxDashboardsPerUser` and `maxWidgetsPerDashboard`.
	 *
	 * @return void
	 */
	private function persistQuotas(array $settings): void {
		$quotas = [
			AdminSetting::KEY_MAX_DASHBOARDS_PER_USER    => ($settings['maxDashboardsPerUser'] ?? null),
			AdminSetting::KEY_MAX_WIDGETS_PER_DASHBOARD => ($settings['maxWidgetsPerDashboard'] ?? null),
		];
		foreach ($quotas as $key => $value) {
			if ($value !== null) {
				$this->settingMapper->setSetting(key: $key, value: $this->checks->clampQuota(value: $value));
			}
		}
	}//end persistQuotas()

	/**
	 * Persist the quick-search fallback target.
	 *
	 * Tile-quick-search REQ-QSEARCH-004 "Fallback template validation"
	 * scenario: reject an invalid target at save time rather than silently
	 * storing something the frontend can't act on.
	 *
	 * @param mixed $target The target as submitted, not null.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the target is invalid.
	 */
	private function persistQuicksearchFallbackTarget(mixed $target): void {
		if ($this->checks->isValidQuicksearchFallbackTarget(value: $target) === false) {
			throw new InvalidArgumentException(
				message: "Invalid value for quicksearchFallbackTarget. Must be 'none', "
					. "'unified-search', or an https URL template containing '{query}'."
			);
		}

		$this->settingMapper->setSetting(
			key: AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET,
			value: $target
		);
	}//end persistQuicksearchFallbackTarget()

	/**
	 * Persist who may share and whether public and screen links may be made
	 * (REQ-SHARE-015, REQ-KIOSK-007). A null value is left as it is.
	 *
	 * @param array<string, mixed> $settings `sharingAllowed`, `publicLinksAllowed`, `screenLinksAllowed`.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the choice is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-2
	 */
	private function persistSharingPolicy(array $settings): void {
		$allowed = $settings['sharingAllowed'] ?? null;
		if ($allowed !== null) {
			if ($this->checks->isSharingMode(value: $allowed) === false) {
				throw new InvalidArgumentException(
					message: "Invalid value for sharingAllowed. Must be 'everyone', 'groups' or 'none'."
				);
			}

			$this->settingMapper->setSetting(key: AdminSettingKey::SHARING_ALLOWED->value, value: $allowed);
		}

		$this->persistIfGiven(key: AdminSettingKey::PUBLIC_LINKS_ALLOWED->value, value: $settings['publicLinksAllowed'] ?? null);
		$this->persistIfGiven(key: AdminSettingKey::KIOSK_SCREEN_LINKS_ALLOWED->value, value: $settings['screenLinksAllowed'] ?? null);
	}//end persistSharingPolicy()

	/**
	 * Persist where a leaver's dashboards go (REQ-SHARE-016), in its stored
	 * shape. A null value is left as it is.
	 *
	 * @param array|null $handover `{manager: bool, fallbackUid: string}`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-choose-where-a-leavers-dashboards-go-req-share-016
	 */
	private function persistLeaverHandover(?array $handover): void {
		if ($handover !== null) {
			$this->settingMapper->setSetting(
				key: AdminSettingKey::LEAVER_HANDOVER->value,
				value: $this->checks->leaverHandover(value: $handover)
			);
		}
	}//end persistLeaverHandover()

	/**
	 * Persist who may share and with whom (REQ-SHARE-014). A null value is left as it is.
	 *
	 * @param array|null  $allowedGroups  The groups whose members may share; empty means everyone.
	 * @param string|null $recipientScope `everyone` or `shared-groups`.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the recipient scope is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-17-record-parity-requirements/specs/dashboard-sharing/spec.md#requirement-administrators-decide-who-may-share-and-with-whom-req-share-014
	 */
	private function persistSharingLimits(?array $allowedGroups, ?string $recipientScope): void {
		if ($allowedGroups !== null) {
			$this->settingMapper->setSetting(
				key: AdminSettingKey::SHARING_ALLOWED_GROUPS->value,
				value: $this->normaliseGroupList(input: $allowedGroups)
			);
		}

		if ($recipientScope !== null) {
			if ($this->checks->isRecipientScope(value: $recipientScope) === false) {
				throw new InvalidArgumentException(
					message: "Invalid value for sharingRecipientScope. Must be 'everyone' or 'shared-groups'."
				);
			}

			$this->settingMapper->setSetting(key: AdminSettingKey::SHARING_RECIPIENT_SCOPE->value, value: $recipientScope);
		}
	}//end persistSharingLimits()

	/**
	 * Persist the dashboard-sharing + legacy-widget-bridge admin settings.
	 *
	 * Extracted from {@see self::updateSettings()} so the main entry point
	 * stays under the cyclomatic-complexity threshold. Each value is only
	 * written when non-null (partial-patch contract).
	 *
	 * @param string|null $sharePermission Org-wide default share
	 *                                     permission level.
	 * @param array|null $forcedShareGroups Forced-share group ids.
	 * @param bool|null $bridgeEnabled Bridge enable flag.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the share permission level is invalid.
	 */
	private function persistSharingAndBridgeSettings(
		?string $sharePermission,
		?array $forcedShareGroups,
		?bool $bridgeEnabled,
	): void {
		if ($sharePermission !== null) {
			if (in_array(needle: $sharePermission, haystack: self::VALID_SHARE_PERMISSION_LEVELS, strict: true) === false) {
				throw new InvalidArgumentException(
					message: "Invalid value for defaultSharePermissionLevel. Must be 'view_only', 'add_only' or 'full'."
				);
			}

			$this->settingMapper->setSetting(
				key: AdminSetting::KEY_DEFAULT_SHARE_PERMISSION_LEVEL,
				value: $sharePermission
			);
		}

		if ($forcedShareGroups !== null) {
			$this->settingMapper->setSetting(
				key: AdminSetting::KEY_FORCED_SHARE_GROUPS,
				value: $this->normaliseGroupList(input: $forcedShareGroups)
			);
		}

		if ($bridgeEnabled !== null) {
			$this->settingMapper->setSetting(
				key: AdminSetting::KEY_LEGACY_WIDGET_BRIDGE_ENABLED,
				value: $bridgeEnabled
			);
		}
	}//end persistSharingAndBridgeSettings()

	/**
	 * Valid org-wide share permission levels (dashboard-sharing spec). Mirrors
	 * the per-dashboard permission levels on {@see Dashboard}.
	 *
	 * @var list<string>
	 */
	public const VALID_SHARE_PERMISSION_LEVELS = AdminSettingValueChecks::SHARE_PERMISSION_LEVELS;

	/**
	 * Normalise an admin-supplied group-id list: drop non-strings and empty
	 * entries, trim whitespace, and deduplicate while preserving order. Used
	 * for the forced-share-group setting so a hand-crafted request body can
	 * never persist garbage (dashboard-sharing spec).
	 *
	 * @param array<int, mixed> $input The raw group-id list.
	 *
	 * @return list<string> The cleaned, deduplicated group-id list.
	 */
	private function normaliseGroupList(array $input): array {
		$result = [];
		foreach ($input as $entry) {
			if (is_string($entry) === false) {
				continue;
			}

			$trimmed = trim($entry);
			if ($trimmed === '') {
				continue;
			}

			$result[$trimmed] = true;
		}

		return array_keys($result);
	}//end normaliseGroupList()

	/**
	 * Get the persisted admin-chosen group priority order (REQ-ASET-012).
	 *
	 * Defensive read: returns `[]` when the row is missing, when the value
	 * is not a JSON-encoded list of strings, or when JSON decoding fails.
	 * MUST never throw — corrupt data in the database MUST resolve to the
	 * factory default so admin UI and downstream resolvers stay alive.
	 *
	 * @return string[] The ordered list of group IDs, or `[]` when missing
	 *                  or corrupt.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function getGroupOrder(): array {
		$raw = $this->settingMapper->getValue(
			key: AdminSetting::KEY_GROUP_ORDER,
			default: null
		);

		if (is_array($raw) === false) {
			// Corrupt or missing — fall back to empty list (REQ-ASET-012).
			return [];
		}

		$result = [];
		foreach ($raw as $entry) {
			// Drop any element that isn't a non-empty string. The persist
			// path validates this, but a hand-edited DB row could still
			// contain garbage.
			if (is_string($entry) === true && $entry !== '') {
				$result[] = $entry;
			}
		}

		return array_values(array_unique($result));
	}//end getGroupOrder()

	/**
	 * Persist the admin-chosen group priority order (REQ-ASET-012,
	 * REQ-ASET-014).
	 *
	 * Replaces the persisted value wholesale — no merge semantics. Every
	 * element MUST be a non-empty string; throws
	 * {@see \InvalidArgumentException} otherwise so the controller can
	 * surface HTTP 400. Duplicates are deduplicated (first occurrence
	 * wins, preserving order). Unknown (not-currently-in-Nextcloud) IDs
	 * are tolerated by design (REQ-ASET-014) — the runtime resolver in
	 * `group-routing` drops them.
	 *
	 * @param array<int, mixed> $groupIds The ordered group IDs (mixed so the
	 *                                    runtime defensive check has work
	 *                                    to do; static analysis cannot
	 *                                    reach the IGroupManager → service
	 *                                    payload origin).
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When any element is not a
	 *                                  non-empty string.
	 *
	 * @spec openspec/specs/admin-settings/spec.md
	 */
	public function setGroupOrder(array $groupIds): void {
		$deduplicated = [];
		foreach ($groupIds as $entry) {
			if (is_string($entry) === false || $entry === '') {
				throw new InvalidArgumentException(
					message: 'group_order entries must be non-empty strings'
				);
			}

			if (in_array(needle: $entry, haystack: $deduplicated, strict: true) === true) {
				continue;
			}

			$deduplicated[] = $entry;
		}

		$this->settingMapper->setSetting(
			key: AdminSetting::KEY_GROUP_ORDER,
			value: $deduplicated
		);
	}//end setGroupOrder()

}//end class
