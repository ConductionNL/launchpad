<?php

/**
 * AdminSettingsReader
 *
 * Builds the admin settings, with their defaults, from the stored rows.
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

use OCA\LaunchPad\Db\AdminSetting;
use OCA\LaunchPad\Db\AdminSettingKey;
use OCA\LaunchPad\Db\Dashboard;
use OCP\IAppConfig;

/**
 * Builds the admin settings, with their defaults, from the stored rows.
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
 */
class AdminSettingsReader {
	/**
	 * Reads the settings back from their stored shape.
	 *
	 * @var StoredAdminSettings
	 */
	private readonly StoredAdminSettings $stored;

	/**
	 * Constructor
	 *
	 * @param TileLaunchSettings        $tileLaunch     Reads the program schemes and SSO launch templates.
	 * @param AdminSettingValueChecks   $checks         Clamps quotas and checks the quicksearch fallback target.
	 * @param OfficeNetworkService|null $officeNetworks Gives the current address and whether it is an office request.
	 * @param IAppConfig|null           $appConfig      Reads the allowed websites mode (REQ-ASET-021).
	 */
	public function __construct(
		private readonly TileLaunchSettings $tileLaunch,
		private readonly AdminSettingValueChecks $checks,
		private readonly ?OfficeNetworkService $officeNetworks = null,
		private readonly ?IAppConfig $appConfig = null,
	) {
		$this->stored = new StoredAdminSettings();
	}//end __construct()

	/**
	 * Builds the admin settings, with their defaults, from the stored rows.
	 *
	 * @param array<string, mixed> $settings The stored settings by key.
	 *
	 * @return array The settings array.
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	public function settings(array $settings): array {
		return [
			...$this->dashboardSettings(settings: $settings),
			...$this->sharingSettings(settings: $settings),
			...$this->platformSettings(settings: $settings),
		];
	}//end settings()

	/**
	 * The dashboard defaults: permission level, who may make dashboards, the
	 * grid and the file types a link button may create.
	 *
	 * @param array<string, mixed> $settings The stored settings by key.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	private function dashboardSettings(array $settings): array {
		$storedExt = ($settings[AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS] ?? null);
		if (is_array($storedExt) === false || count($storedExt) === 0) {
			$storedExt = AdminSettingsService::DEFAULT_LINK_CREATE_FILE_EXTENSIONS;
		}

		return [
			'defaultPermissionLevel' => $settings[AdminSetting::KEY_DEFAULT_PERMISSION_LEVEL] ?? Dashboard::PERMISSION_ADD_ONLY,
			// REQ-ASET-003 (extended): default `false` — admins MUST opt in
			// to personal dashboard creation.
			'allowUserDashboards' => $settings[AdminSetting::KEY_ALLOW_USER_DASHBOARDS] ?? false,
			'allowMultipleDashboards' => $settings[AdminSetting::KEY_ALLOW_MULTIPLE_DASHBOARDS] ?? true,
			'defaultGridColumns' => $settings[AdminSetting::KEY_DEFAULT_GRID_COLUMNS] ?? 12,
			'linkCreateFileExtensions' => $storedExt,
		];
	}//end dashboardSettings()

	/**
	 * The sharing settings in Beheer ▸ Sharing (dashboard-sharing spec): the
	 * org-wide share defaults, who may share with whom, the link kinds and
	 * where a leaver's dashboards go.
	 *
	 * @param array<string, mixed> $settings The stored settings by key.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-sharing-policy-board-sync/specs/dashboard-sharing/spec.md#requirement-administrators-can-stop-sharing-and-limit-public-links-req-share-015
	 */
	private function sharingSettings(array $settings): array {
		return [
			// REQ-GFSB-006: surface active storage backend in admin settings.
			// Default permission level mirrors the dashboard default;
			// forced-share groups default to none.
			'defaultSharePermissionLevel' => $settings[AdminSetting::KEY_DEFAULT_SHARE_PERMISSION_LEVEL] ?? Dashboard::PERMISSION_ADD_ONLY,
			'forcedShareGroups' => $this->stored->plainList(stored: $settings[AdminSetting::KEY_FORCED_SHARE_GROUPS] ?? null),
			// REQ-SHARE-014: who may share (empty = everyone) and with whom.
			'sharingAllowedGroups' => $this->stored->groupIds(value: $settings[AdminSettingKey::SHARING_ALLOWED_GROUPS->value] ?? null),
			'sharingRecipientScope' => $this->stored->recipientScope(value: $settings[AdminSettingKey::SHARING_RECIPIENT_SCOPE->value] ?? null),
			'sharingAllowed' => $this->stored->allowedMode(settings: $settings),
			'publicLinksAllowed' => $this->stored->onUnlessOff(settings: $settings, key: AdminSettingKey::PUBLIC_LINKS_ALLOWED),
			// REQ-KIOSK-007: screen links are allowed unless switched off.
			'screenLinksAllowed' => $this->stored->onUnlessOff(settings: $settings, key: AdminSettingKey::KIOSK_SCREEN_LINKS_ALLOWED),
			'leaverHandover' => $this->stored->leaverHandover(value: $settings[AdminSettingKey::LEAVER_HANDOVER->value] ?? null),
		];
	}//end sharingSettings()

	/**
	 * The platform settings: the widget bridge, quotas, quick search, telemetry,
	 * tile launching, announcements, office networks, communities, the default
	 * app and the allowed websites mode.
	 *
	 * @param array<string, mixed> $settings The stored settings by key.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
	 */
	private function platformSettings(array $settings): array {
		return [
			// Legacy-widget-bridge spec: the bridge defaults to OFF because
			// turning it on makes the workspace read the Nextcloud widget
			// registry, and IManager::getWidgets() injects the scripts of EVERY
			// widget of every enabled app — measured at 118.6 MB of JS and ~30s
			// of load on this fleet, for widgets the workspace never renders.
			// Instances that rely on bridged placements switch it back on in
			// Beheer; the setting is read on every render, so it takes effect
			// immediately.
			'legacyWidgetBridgeEnabled' => $settings[AdminSetting::KEY_LEGACY_WIDGET_BRIDGE_ENABLED] ?? false,
			// Dashboard-quota-limits REQ-QUOTA-001: numeric governance quotas,
			// `0` = unlimited. Stored values are clamped on write; the clamp on
			// read guards against hand-edited rows.
			'maxDashboardsPerUser' => $this->checks->clampQuota(value: $settings[AdminSetting::KEY_MAX_DASHBOARDS_PER_USER] ?? 0),
			'maxWidgetsPerDashboard' => $this->checks->clampQuota(value: $settings[AdminSetting::KEY_MAX_WIDGETS_PER_DASHBOARD] ?? 0),
			'quicksearchFallbackTarget' => $this->quicksearchFallbackTarget(stored: $settings[AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET] ?? null),
			// Drill-down-cross-widget-filter REQ-CWF-010: filter telemetry is
			// opt-in per organisation; only a stored `true` turns it on.
			'filterTelemetryEnabled' => ($settings[AdminSettingKey::FILTER_TELEMETRY_ENABLED->value] ?? false) === true,
			// Launcher-tile-launch-types D1/D4: empty until an administrator fills
			// them; a stored value that no longer validates reads as empty.
			'tileAllowedSchemes' => $this->tileLaunch->stored(setting: 'schemes', stored: $settings[AdminSetting::KEY_TILE_ALLOWED_SCHEMES] ?? null),
			'ssoLaunchTemplates' => $this->tileLaunch->stored(setting: 'templates', stored: $settings[AdminSetting::KEY_SSO_LAUNCH_TEMPLATES] ?? null),
			// Engagement-announcements D6: the groups whose members may write
			// announcements besides administrators; none until one is chosen.
			'announcementEditorGroups' => $this->stored->plainList(stored: $settings[AdminSetting::KEY_ANNOUNCEMENT_EDITOR_GROUPS] ?? null),
			...$this->officeNetworkSettings(stored: $settings[AdminSetting::KEY_OFFICE_NETWORKS] ?? null),
			// REQ-COMM-003: the pinned Talk conversations; an entry that is not a token is dropped.
			'pinnedCommunities' => $this->stored->pinnedCommunities(stored: $settings[AdminSetting::KEY_PINNED_COMMUNITIES] ?? null),
			'defaultAppEnabled' => $this->stored->onUnlessOff(settings: $settings, key: AdminSettingKey::DEFAULT_APP_ENABLED),
			// Admin-security-tab REQ-ASET-021: the allowed websites mode next to the list.
			'allowedSitesMode' => $this->allowedSitesMode(),
		];
	}//end platformSettings()

	/**
	 * The stored quick-search fallback target (REQ-QSEARCH-004): 'none' |
	 * 'unified-search' | an https URL template containing '{query}'. The safe
	 * 'none' default when unset, or when a stored value no longer validates
	 * (e.g. an admin-edited DB row): never a value the frontend can't act on.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return string The target.
	 *
	 * @spec openspec/specs/tile-quick-search/spec.md
	 */
	private function quicksearchFallbackTarget(mixed $stored): string {
		if (is_string($stored) === true && $this->checks->isValidQuicksearchFallbackTarget(value: $stored) === true) {
			return $stored;
		}

		return AdminSettingsService::DEFAULT_QUICKSEARCH_FALLBACK_TARGET;
	}//end quicksearchFallbackTarget()

	/**
	 * The allowed websites mode (REQ-ASET-021); Only this list without an app config.
	 *
	 * @return string `all`, `none` or `list`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-admin-security-tab/specs/admin-settings/spec.md#requirement-one-list-of-allowed-websites-with-a-purpose-per-site-behind-a-mode-req-aset-021
	 */
	private function allowedSitesMode(): string {
		if ($this->appConfig === null) {
			return AllowedSitesService::MODE_LIST;
		}

		return (new AllowedSitesService(appConfig: $this->appConfig))->mode();
	}//end allowedSitesMode()

	/**
	 * The office networks as CIDR ranges, none by default so no tile changes
	 * address, plus the administrator's own address and whether it falls inside
	 * them, so a wrong proxy setup shows at once (REQ-TIA-001).
	 *
	 * @param mixed $stored The stored ranges.
	 *
	 * @return array{officeNetworks: list<string>, currentAddress: string, currentAddressInOfficeNetworks: bool}
	 *
	 * @spec openspec/changes/archive/2026-11-19-launcher-tile-internal-address/specs/tiles/spec.md
	 */
	private function officeNetworkSettings(mixed $stored): array {
		return [
			'officeNetworks' => $this->stored->officeNetworks(stored: $stored),
			'currentAddress' => ($this->officeNetworks?->currentAddress() ?? ''),
			'currentAddressInOfficeNetworks' => ($this->officeNetworks?->isOfficeRequest() ?? false),
		];
	}//end officeNetworkSettings()
}//end class
