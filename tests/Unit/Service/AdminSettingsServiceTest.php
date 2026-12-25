<?php

/**
 * AdminSettingsService Test
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\AdminSetting;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\AdminSettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AdminSettingsServiceTest extends TestCase {

	private AdminSettingsService $service;

	private AdminSettingMapper $settingMapper;

	protected function setUp(): void {
		$this->settingMapper = $this->createMock(AdminSettingMapper::class);
		$this->service = new AdminSettingsService(
			settingMapper: $this->settingMapper,
		);
	}//end setUp()

	/**
	 * REQ-ASET-002: a default permission level outside the three is refused and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
	 */
	public function testUpdateRefusesAnUnknownPermissionLevelBeforeWriting(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'defaultPermLevel');
		$this->service->updateSettings(settings: ['defaultPermLevel' => 'super_admin', 'allowUserDash' => true]);
	}//end testUpdateRefusesAnUnknownPermissionLevelBeforeWriting()

	/**
	 * REQ-ASET-002: a default grid column count outside 1 to 24 is refused and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
	 */
	public function testUpdateRefusesGridColumnsOutsideOneToTwentyFour(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');
		foreach ([0, -1, 25] as $columns) {
			try {
				$this->service->updateSettings(settings: ['defaultGridCols' => $columns]);
				$this->fail(message: "$columns was accepted");
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: 'defaultGridCols', haystack: $e->getMessage());
			}
		}
	}//end testUpdateRefusesGridColumnsOutsideOneToTwentyFour()

	/**
	 * REQ-ASET-002: both ends of the column range and every permission level are stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-update-admin-settings-req-aset-002
	 */
	public function testUpdateAcceptsTheValidRange(): void {
		$this->settingMapper->expects($this->exactly(count: 5))->method('setSetting');
		foreach ([1, 24] as $columns) {
			$this->service->updateSettings(settings: ['defaultGridCols' => $columns]);
		}
		foreach ([Dashboard::PERMISSION_VIEW_ONLY, Dashboard::PERMISSION_ADD_ONLY, Dashboard::PERMISSION_FULL] as $level) {
			$this->service->updateSettings(settings: ['defaultPermLevel' => $level]);
		}
	}//end testUpdateAcceptsTheValidRange()

	public function testGetSettingsReturnsDefaults(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn([]);

		$settings = $this->service->getSettings();

		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $settings['defaultPermissionLevel']);
		// REQ-ASET-003 (extended): allow_user_dashboards defaults to false
		// when no row is present — admins MUST opt in.
		$this->assertFalse($settings['allowUserDashboards']);
		$this->assertTrue($settings['allowMultipleDashboards']);
		$this->assertSame(12, $settings['defaultGridColumns']);
		$this->assertSame(
			['txt', 'md', 'docx', 'xlsx', 'csv', 'odt'],
			$settings['linkCreateFileExtensions']
		);
	}//end testGetSettingsReturnsDefaults()

	/**
	 * REQ-ASET-001 "Settings response format consistency": the response holds
	 * exactly the documented keys, each at its documented default.
	 *
	 * The spec said "exactly four keys" long after the response had grown to
	 * twelve, because nothing compared the two. This pins the whole response,
	 * so a key added to getSettings() without the spec (and this list) fails
	 * here by name.
	 *
	 * @return void
	 */
	public function testGetSettingsReturnsExactlyTheDocumentedKeysAtTheirDefaults(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn([]);

		$this->assertSame(
			[
				'defaultPermissionLevel' => 'add_only',
				'allowUserDashboards' => false,
				'allowMultipleDashboards' => true,
				'defaultGridColumns' => 12,
				'linkCreateFileExtensions' => ['txt', 'md', 'docx', 'xlsx', 'csv', 'odt'],
				'defaultSharePermissionLevel' => 'add_only',
				'forcedShareGroups' => [],
				'sharingAllowedGroups' => [],
				'sharingRecipientScope' => 'everyone',
				// REQ-SHARE-015: everyone may share and public links are on until changed.
				'sharingAllowed' => 'everyone',
				'publicLinksAllowed' => true,
				// REQ-KIOSK-007: screen links from the Sharing tab are on until switched off.
				'screenLinksAllowed' => true,
				// REQ-SHARE-016: no handover until an administrator sets one.
				'leaverHandover' => ['manager' => false, 'fallbackUid' => ''],
				'legacyWidgetBridgeEnabled' => false,
				'maxDashboardsPerUser' => 0,
				'maxWidgetsPerDashboard' => 0,
				'quicksearchFallbackTarget' => 'none',
				// drill-down-cross-widget-filter REQ-CWF-010: telemetry is opt-in.
				'filterTelemetryEnabled' => false,
				// launcher-tile-launch-types: both empty until an administrator fills them.
				'tileAllowedSchemes' => [],
				'ssoLaunchTemplates' => [],
				// engagement-announcements D6: no editor groups until one is chosen.
				'announcementEditorGroups' => [],
				'officeNetworks' => [],
				'currentAddress' => '',
				'currentAddressInOfficeNetworks' => false,
				'pinnedCommunities' => [],
				// REQ-PSP-003: LaunchPad is the default app until switched off.
				'defaultAppEnabled' => true,
				// REQ-ASET-021: the allowed websites mode next to the list.
				'allowedSitesMode' => 'list',
			],
			$this->service->getSettings(),
			'GET /api/admin/settings no longer matches REQ-ASET-001; update the spec and this list together'
		);
	}//end testGetSettingsReturnsExactlyTheDocumentedKeysAtTheirDefaults()

	public function testGetSettingsReturnsStoredValues(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_DEFAULT_PERMISSION_LEVEL => 'view_only',
				AdminSetting::KEY_ALLOW_USER_DASHBOARDS => false,
				AdminSetting::KEY_ALLOW_MULTIPLE_DASHBOARDS => false,
				AdminSetting::KEY_DEFAULT_GRID_COLUMNS => 6,
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame('view_only', $settings['defaultPermissionLevel']);
		$this->assertFalse($settings['allowUserDashboards']);
		$this->assertFalse($settings['allowMultipleDashboards']);
		$this->assertSame(6, $settings['defaultGridColumns']);
	}//end testGetSettingsReturnsStoredValues()

	public function testGetSettingsPartialOverride(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_ALLOW_USER_DASHBOARDS => false,
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $settings['defaultPermissionLevel']);
		$this->assertFalse($settings['allowUserDashboards']);
		$this->assertTrue($settings['allowMultipleDashboards']);
		$this->assertSame(12, $settings['defaultGridColumns']);
	}//end testGetSettingsPartialOverride()

	public function testUpdateSettingsCallsMapperForEachProvided(): void {
		$this->settingMapper->expects($this->exactly(2))
			->method('setSetting');

		$this->service->updateSettings(settings: ['defaultPermLevel' => 'full', 'allowUserDash' => false]);
	}//end testUpdateSettingsCallsMapperForEachProvided()

	public function testUpdateSettingsSkipsNullValues(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting');

		$this->service->updateSettings(settings: ['defaultGridCols' => 8]);
	}//end testUpdateSettingsSkipsNullValues()

	public function testUpdateSettingsWithNoValues(): void {
		$this->settingMapper->expects($this->never())
			->method('setSetting');

		$this->service->updateSettings(settings: []);
	}//end testUpdateSettingsWithNoValues()

	public function testGetSettingsReturnsCamelCaseKeys(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn([]);

		$settings = $this->service->getSettings();

		$this->assertArrayHasKey('defaultPermissionLevel', $settings);
		$this->assertArrayHasKey('allowUserDashboards', $settings);
		$this->assertArrayHasKey('allowMultipleDashboards', $settings);
		$this->assertArrayHasKey('defaultGridColumns', $settings);
		$this->assertArrayHasKey('linkCreateFileExtensions', $settings);
		// Decision 131: the content storage key is retired.
		$this->assertArrayNotHasKey('launchpad.content_storage', $settings);
		// dashboard-sharing + legacy-widget-bridge spec keys.
		$this->assertArrayHasKey('defaultSharePermissionLevel', $settings);
		$this->assertArrayHasKey('forcedShareGroups', $settings);
		// dashboard-sharing REQ-SHARE-014: who may share, and with whom.
		$this->assertArrayHasKey('sharingAllowedGroups', $settings);
		$this->assertArrayHasKey('sharingRecipientScope', $settings);
		// REQ-SHARE-015.
		$this->assertArrayHasKey(key: 'sharingAllowed', array: $settings);
		$this->assertArrayHasKey(key: 'publicLinksAllowed', array: $settings);
		$this->assertArrayHasKey(key: 'leaverHandover', array: $settings);
		$this->assertArrayHasKey('legacyWidgetBridgeEnabled', $settings);
		// dashboard-quota-limits REQ-QUOTA-001 — two numeric quota keys.
		$this->assertArrayHasKey('maxDashboardsPerUser', $settings);
		$this->assertArrayHasKey('maxWidgetsPerDashboard', $settings);
		// tile-quick-search REQ-QSEARCH-004.
		$this->assertArrayHasKey('quicksearchFallbackTarget', $settings);
		// Runtime-shell REQ-SHELL-009: the start-page option is retired.
		$this->assertArrayNotHasKey(key: 'startPageWithoutNavigation', array: $settings);
		// launcher-tile-launch-types: the program schemes and SSO launch templates.
		$this->assertArrayHasKey('tileAllowedSchemes', $settings);
		$this->assertArrayHasKey('ssoLaunchTemplates', $settings);
		// engagement-announcements D6.
		$this->assertArrayHasKey('announcementEditorGroups', $settings);
		// drill-down-cross-widget-filter REQ-CWF-010.
		$this->assertArrayHasKey('filterTelemetryEnabled', $settings);
		// launcher-tile-internal-address REQ-TIA-001: the ranges, and the caller's address against them.
		$this->assertArrayHasKey('officeNetworks', $settings);
		$this->assertArrayHasKey('currentAddress', $settings);
		$this->assertArrayHasKey('currentAddressInOfficeNetworks', $settings);
		// engagement-communities REQ-COMM-003.
		$this->assertArrayHasKey('pinnedCommunities', $settings);
		$this->assertArrayHasKey('allowedSitesMode', $settings);
		// REQ-PSP-003.
		$this->assertArrayHasKey('defaultAppEnabled', $settings);
		// REQ-KIOSK-007.
		$this->assertArrayHasKey(key: 'screenLinksAllowed', array: $settings);
		$this->assertCount(expectedCount: 27, haystack: $settings);
	}//end testGetSettingsReturnsCamelCaseKeys()

	/**
	 * Engagement-announcements D6: the stored editor groups read back as a
	 * list, and a stored value that is not a list reads as none.
	 *
	 * @return void
	 */
	public function testAnnouncementEditorGroupsReadBackAsAList(): void {
		$this->settingMapper->method('getAllAsArray')->willReturnOnConsecutiveCalls(
			[AdminSetting::KEY_ANNOUNCEMENT_EDITOR_GROUPS => ['communicatie' => 'communicatie', 'hr' => 'hr']],
			[AdminSetting::KEY_ANNOUNCEMENT_EDITOR_GROUPS => 'communicatie']
		);

		$this->assertSame(['communicatie', 'hr'], $this->service->getSettings()['announcementEditorGroups']);
		$this->assertSame([], $this->service->getSettings()['announcementEditorGroups']);
	}//end testAnnouncementEditorGroupsReadBackAsAList()

	/**
	 * Engagement-announcements D6: the editor groups are stored trimmed and
	 * deduplicated, and a value that is not a list is refused unwritten.
	 *
	 * @return void
	 */
	public function testAnnouncementEditorGroupsAreNormalisedOrRefused(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(AdminSetting::KEY_ANNOUNCEMENT_EDITOR_GROUPS, ['communicatie', 'hr']);

		$this->service->updateSettings(settings: ['announcementEditorGroups' => [' communicatie ', 'hr', 'communicatie', '', 7]]);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('announcementEditorGroups must be a list of group ids.');
		$this->service->updateSettings(settings: ['announcementEditorGroups' => 'hr']);
	}//end testAnnouncementEditorGroupsAreNormalisedOrRefused()

	// ----- dashboard-quota-limits REQ-QUOTA-001 -----

	public function testGetSettingsQuotaDefaultsUnlimited(): void {
		// REQ-QUOTA-001 — fresh / upgraded instance defaults both quotas
		// to 0 (unlimited) so behaviour is invariant on upgrade.
		$this->settingMapper->method('getAllAsArray')->willReturn([]);

		$settings = $this->service->getSettings();

		$this->assertSame(0, $settings['maxDashboardsPerUser']);
		$this->assertSame(0, $settings['maxWidgetsPerDashboard']);
	}//end testGetSettingsQuotaDefaultsUnlimited()

	public function testGetSettingsReturnsStoredQuotaValues(): void {
		// REQ-QUOTA-001 — admin-set values round-trip through getSettings.
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_MAX_DASHBOARDS_PER_USER => 5,
				AdminSetting::KEY_MAX_WIDGETS_PER_DASHBOARD => 40,
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame(5, $settings['maxDashboardsPerUser']);
		$this->assertSame(40, $settings['maxWidgetsPerDashboard']);
	}//end testGetSettingsReturnsStoredQuotaValues()

	public function testGetSettingsClampsCorruptStoredQuota(): void {
		// REQ-QUOTA-001 — a hand-edited negative / out-of-range / garbage
		// row is clamped defensively on read.
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_MAX_DASHBOARDS_PER_USER => -8,
				AdminSetting::KEY_MAX_WIDGETS_PER_DASHBOARD => 99999,
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame(0, $settings['maxDashboardsPerUser']);
		$this->assertSame(10000, $settings['maxWidgetsPerDashboard']);
	}//end testGetSettingsClampsCorruptStoredQuota()

	public function testUpdateSettingsPersistsClampedDashboardQuota(): void {
		// REQ-QUOTA-001 / REQ-ASET-014 — a negative value clamps to 0.
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(
				AdminSetting::KEY_MAX_DASHBOARDS_PER_USER,
				0
			);

		$this->service->updateSettings(settings: ['maxDashboardsPerUser' => -3]);
	}//end testUpdateSettingsPersistsClampedDashboardQuota()

	public function testUpdateSettingsPersistsClampedWidgetQuota(): void {
		// REQ-QUOTA-001 — an over-range value clamps down to 10000.
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(
				AdminSetting::KEY_MAX_WIDGETS_PER_DASHBOARD,
				10000
			);

		$this->service->updateSettings(settings: ['maxWidgetsPerDashboard' => 50000]);
	}//end testUpdateSettingsPersistsClampedWidgetQuota()

	public function testUpdateSettingsPersistsBothQuotaValues(): void {
		// REQ-QUOTA-001 — both keys persisted when supplied.
		$this->settingMapper->expects($this->exactly(2))
			->method('setSetting');

		$this->service->updateSettings(settings: ['maxDashboardsPerUser' => 5, 'maxWidgetsPerDashboard' => 40]);
	}//end testUpdateSettingsPersistsBothQuotaValues()

	public function testClampQuotaCoercesNonNumericToZero(): void {
		// REQ-QUOTA-001 — non-numeric input collapses to 0 (unlimited).
		$this->assertSame(0, $this->service->clampQuota('not-a-number'));
		$this->assertSame(0, $this->service->clampQuota(null));
		$this->assertSame(7, $this->service->clampQuota('7'));
		$this->assertSame(10000, $this->service->clampQuota(10001));
	}//end testClampQuotaCoercesNonNumericToZero()

	public function testGetSettingsSharingAndBridgeDefaults(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn([]);

		$settings = $this->service->getSettings();

		// Default share permission mirrors the dashboard default.
		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $settings['defaultSharePermissionLevel']);
		$this->assertSame([], $settings['forcedShareGroups']);
		// Bridge defaults OFF: enabling it makes the workspace read the
		// Nextcloud widget registry, which injects every widget's scripts.
		$this->assertFalse($settings['legacyWidgetBridgeEnabled']);
	}//end testGetSettingsSharingAndBridgeDefaults()

	public function testGetSettingsSharingAndBridgeStoredValues(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_DEFAULT_SHARE_PERMISSION_LEVEL => 'full',
				AdminSetting::KEY_FORCED_SHARE_GROUPS => ['marketing', 'sales'],
				// Stored TRUE, the opposite of the default, so this assertion
				// actually proves the stored value is read rather than passing
				// on the default.
				AdminSetting::KEY_LEGACY_WIDGET_BRIDGE_ENABLED => true,
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame('full', $settings['defaultSharePermissionLevel']);
		$this->assertSame(['marketing', 'sales'], $settings['forcedShareGroups']);
		$this->assertTrue($settings['legacyWidgetBridgeEnabled']);
	}//end testGetSettingsSharingAndBridgeStoredValues()

	public function testUpdateSettingsPersistsForcedShareGroupsDeduplicated(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(
				AdminSetting::KEY_FORCED_SHARE_GROUPS,
				['marketing', 'sales']
			);

		$this->service->updateSettings(settings: ['forcedShareGroups' => [' marketing ', 'sales', 'marketing', '', 42]]);
	}//end testUpdateSettingsPersistsForcedShareGroupsDeduplicated()

	public function testUpdateSettingsPersistsBridgeToggle(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(
				AdminSetting::KEY_LEGACY_WIDGET_BRIDGE_ENABLED,
				false
			);

		$this->service->updateSettings(settings: ['legacyWidgetBridgeEnabled' => false]);
	}//end testUpdateSettingsPersistsBridgeToggle()

	/**
	 * Drill-down-cross-widget-filter REQ-CWF-010: filter telemetry reads as on
	 * only for a stored `true`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-17
	 */
	public function testFilterTelemetryIsOnOnlyForAStoredTrue(): void {
		$this->settingMapper->method('getAllAsArray')->willReturnOnConsecutiveCalls(
			[],
			['filter_telemetry_enabled' => true],
			['filter_telemetry_enabled' => 'yes'],
		);

		$this->assertFalse($this->service->getSettings()['filterTelemetryEnabled']);
		$this->assertTrue($this->service->getSettings()['filterTelemetryEnabled']);
		$this->assertFalse($this->service->getSettings()['filterTelemetryEnabled']);
	}//end testFilterTelemetryIsOnOnlyForAStoredTrue()

	/**
	 * The telemetry switch is stored when given and left alone when omitted.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/tasks.md#task-17
	 */
	public function testUpdateSettingsStoresTheFilterTelemetrySwitchOnlyWhenGiven(): void {
		$stored = [];
		$this->settingMapper->method('setSetting')->willReturnCallback(
			static function (string $key, mixed $value) use (&$stored): AdminSetting {
				$stored[$key] = $value;
				return new AdminSetting();
			}
		);

		$this->service->updateSettings(settings: []);
		$this->assertArrayNotHasKey('filter_telemetry_enabled', $stored);

		$this->service->updateSettings(settings: ['filterTelemetryEnabled' => true]);
		$this->assertSame(['filter_telemetry_enabled' => true], $stored);
	}//end testUpdateSettingsStoresTheFilterTelemetrySwitchOnlyWhenGiven()

	/**
	 * The retired start-page option (runtime-shell REQ-SHELL-009) is not
	 * stored when an older client still sends it.
	 *
	 * @return void
	 */
	public function testUpdateSettingsIgnoresTheRetiredStartPageOption(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->service->updateSettings(settings: ['startPageWithoutNavigation' => true]);
	}//end testUpdateSettingsIgnoresTheRetiredStartPageOption()

	public function testUpdateSettingsRejectsInvalidSharePermissionLevel(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service->updateSettings(settings: ['defaultSharePermissionLevel' => 'not-a-level']);
	}//end testUpdateSettingsRejectsInvalidSharePermissionLevel()

	public function testUpdateSettingsPersistsLinkCreateFileExtensions(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(
				AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS,
				['txt', 'docx']
			);

		$this->service->updateSettings(settings: ['linkCreateFileExts' => ['txt', '.docx', 'BAD/PATH', '']]);
	}//end testUpdateSettingsPersistsLinkCreateFileExtensions()

	public function testUpdateSettingsLinkExtensionsFallsBackToDefaultsWhenEmpty(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(
				AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS,
				['txt', 'md', 'docx', 'xlsx', 'csv', 'odt']
			);

		$this->service->updateSettings(settings: ['linkCreateFileExts' => []]);
	}//end testUpdateSettingsLinkExtensionsFallsBackToDefaultsWhenEmpty()

	public function testGetSettingsReturnsStoredLinkCreateFileExtensions(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS => ['txt', 'md'],
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame(['txt', 'md'], $settings['linkCreateFileExtensions']);
	}//end testGetSettingsReturnsStoredLinkCreateFileExtensions()

	// ----- REQ-ASET-012: getGroupOrder / setGroupOrder -----
	public function testGetGroupOrderReturnsEmptyWhenRowAbsent(): void {
		// REQ-ASET-012 — defensive read: row missing → []
		$this->settingMapper
			->method('getValue')
			->with(AdminSetting::KEY_GROUP_ORDER, null)
			->willReturn(null);

		$this->assertSame([], $this->service->getGroupOrder());
	}//end testGetGroupOrderReturnsEmptyWhenRowAbsent()

	public function testGetGroupOrderReturnsEmptyOnCorruptValue(): void {
		// REQ-ASET-012 — corrupt JSON resolves to []. The mapper's
		// `getValue` returns whatever `json_decode` produced; a string
		// (or any non-array) is treated as corrupt by the service.
		$this->settingMapper
			->method('getValue')
			->with(AdminSetting::KEY_GROUP_ORDER, null)
			->willReturn('{not-json');

		$this->assertSame([], $this->service->getGroupOrder());
	}//end testGetGroupOrderReturnsEmptyOnCorruptValue()

	public function testGetGroupOrderFiltersNonStringEntries(): void {
		// Hand-edited DB rows could carry mixed payloads — drop them.
		$this->settingMapper
			->method('getValue')
			->with(AdminSetting::KEY_GROUP_ORDER, null)
			->willReturn(['engineering', 42, '', null, 'marketing']);

		$this->assertSame(
			['engineering', 'marketing'],
			$this->service->getGroupOrder()
		);
	}//end testGetGroupOrderFiltersNonStringEntries()

	public function testGetGroupOrderPreservesOrder(): void {
		$this->settingMapper
			->method('getValue')
			->with(AdminSetting::KEY_GROUP_ORDER, null)
			->willReturn(['zebra', 'alpha', 'marigold']);

		$this->assertSame(
			['zebra', 'alpha', 'marigold'],
			$this->service->getGroupOrder()
		);
	}//end testGetGroupOrderPreservesOrder()

	public function testSetGroupOrderDeduplicatesPreservingOrder(): void {
		// REQ-ASET-014 — first occurrence wins, duplicates removed.
		$captured = null;
		$this->settingMapper
			->expects($this->once())
			->method('setSetting')
			->with(
				$this->equalTo(AdminSetting::KEY_GROUP_ORDER),
				$this->callback(
					function ($value) use (&$captured) {
						$captured = $value;
						return true;
					}
				)
			);

		$this->service->setGroupOrder(['a', 'b', 'a', 'c', 'b']);
		$this->assertSame(['a', 'b', 'c'], $captured);
	}//end testSetGroupOrderDeduplicatesPreservingOrder()

	public function testSetGroupOrderRejectsNonStringElements(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->setGroupOrder(['engineering', 42, 'marketing']);
	}//end testSetGroupOrderRejectsNonStringElements()

	public function testSetGroupOrderRejectsEmptyStringElements(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->setGroupOrder(['engineering', '']);
	}//end testSetGroupOrderRejectsEmptyStringElements()

	public function testSetGroupOrderEmptyArrayPersisted(): void {
		// REQ-ASET-012 — empty list is the documented "clear active" case.
		$captured = null;
		$this->settingMapper
			->expects($this->once())
			->method('setSetting')
			->with(
				$this->equalTo(AdminSetting::KEY_GROUP_ORDER),
				$this->callback(
					function ($value) use (&$captured) {
						$captured = $value;
						return true;
					}
				)
			);

		$this->service->setGroupOrder([]);
		$this->assertSame([], $captured);
	}//end testSetGroupOrderEmptyArrayPersisted()

	// ----- tile-quick-search REQ-QSEARCH-004 -----

	public function testGetSettingsQuicksearchFallbackTargetDefaultsToNone(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn([]);

		$settings = $this->service->getSettings();

		$this->assertSame('none', $settings['quicksearchFallbackTarget']);
	}//end testGetSettingsQuicksearchFallbackTargetDefaultsToNone()

	public function testGetSettingsReturnsStoredQuicksearchFallbackTarget(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET => 'unified-search',
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame('unified-search', $settings['quicksearchFallbackTarget']);
	}//end testGetSettingsReturnsStoredQuicksearchFallbackTarget()

	public function testGetSettingsFallsBackToNoneWhenStoredTargetNoLongerValidates(): void {
		// A hand-edited/corrupt DB row (e.g. an http:// template someone
		// wrote directly into the DB) must never surface as-is — the
		// frontend would try to act on it.
		$this->settingMapper->method('getAllAsArray')->willReturn(
			[
				AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET => 'http://example.org/search?q={query}',
			]
		);

		$settings = $this->service->getSettings();

		$this->assertSame('none', $settings['quicksearchFallbackTarget']);
	}//end testGetSettingsFallsBackToNoneWhenStoredTargetNoLongerValidates()

	public function testUpdateSettingsPersistsQuicksearchFallbackTargetNone(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET, 'none');

		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => 'none']);
	}//end testUpdateSettingsPersistsQuicksearchFallbackTargetNone()

	public function testUpdateSettingsPersistsQuicksearchFallbackTargetUnifiedSearch(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET, 'unified-search');

		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => 'unified-search']);
	}//end testUpdateSettingsPersistsQuicksearchFallbackTargetUnifiedSearch()

	public function testUpdateSettingsPersistsValidHttpsTemplate(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET, 'https://duckduckgo.com/?q={query}');

		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => 'https://duckduckgo.com/?q={query}']);
	}//end testUpdateSettingsPersistsValidHttpsTemplate()

	public function testUpdateSettingsRejectsHttpTemplate(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => 'http://duckduckgo.com/?q={query}']);
	}//end testUpdateSettingsRejectsHttpTemplate()

	public function testUpdateSettingsRejectsTemplateMissingQueryPlaceholder(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => 'https://duckduckgo.com/?q=static']);
	}//end testUpdateSettingsRejectsTemplateMissingQueryPlaceholder()

	public function testUpdateSettingsRejectsArbitraryGarbageValue(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => 'not-a-valid-target']);
	}//end testUpdateSettingsRejectsArbitraryGarbageValue()

	public function testUpdateSettingsSkipsNullQuicksearchFallbackTarget(): void {
		$this->settingMapper->expects($this->never())->method('setSetting');

		$this->service->updateSettings(settings: ['quicksearchFallbackTarget' => null]);
	}//end testUpdateSettingsSkipsNullQuicksearchFallbackTarget()

	/**
	 *
	 * @param string $value the candidate value.
	 */
	#[DataProvider('provideValidQuicksearchFallbackTargets')]
	public function testIsValidQuicksearchFallbackTargetAcceptsValidValues(string $value): void {
		$this->assertTrue($this->service->isValidQuicksearchFallbackTarget($value));
	}//end testIsValidQuicksearchFallbackTargetAcceptsValidValues()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provideValidQuicksearchFallbackTargets(): array {
		return [
			'none' => ['none'],
			'unified-search' => ['unified-search'],
			'https template' => ['https://example.org/search?q={query}'],
			'https template, path' => ['https://example.org/{query}/results'],
		];
	}//end provideValidQuicksearchFallbackTargets()

	/**
	 *
	 * @param string|null $value the candidate value.
	 */
	#[DataProvider('provideInvalidQuicksearchFallbackTargets')]
	public function testIsValidQuicksearchFallbackTargetRejectsInvalidValues(?string $value): void {
		$this->assertFalse($this->service->isValidQuicksearchFallbackTarget($value));
	}//end testIsValidQuicksearchFallbackTargetRejectsInvalidValues()

	/**
	 * @return array<string, array{0: string|null}>
	 */
	public static function provideInvalidQuicksearchFallbackTargets(): array {
		return [
			'null' => [null],
			'empty string' => [''],
			'http (not https)' => ['http://example.org/search?q={query}'],
			'https without {query}' => ['https://example.org/search'],
			'not a URL at all' => ['not-a-target'],
			'malformed URL with {query}' => ['ht!tp://exa mple/{query}'],
		];
	}//end provideInvalidQuicksearchFallbackTargets()

	/**
	 * Non-string entries in the createFile allow-list are dropped.
	 *
	 * @return void
	 */
	public function testUpdateSettingsDropsNonStringExtensions(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS, ['pdf']);

		$this->service->updateSettings(settings: ['linkCreateFileExts' => [42, null, ['x'], 'pdf']]);
	}//end testUpdateSettingsDropsNonStringExtensions()

	/**
	 * The program schemes and SSO launch templates are stored as the tile launch settings clean them.
	 *
	 * @return void
	 */
	public function testUpdateSettingsStoresTheTileLaunchSettings(): void {
		$tileLaunch = $this->createMock(\OCA\LaunchPad\Service\TileLaunchSettings::class);
		$tileLaunch->expects($this->once())->method('schemes')->with(['ms-word'])->willReturn(['ms-word']);
		$tileLaunch->expects($this->once())->method('templates')->with(['raw'])->willReturn([['id' => 'clean']]);
		$written = [];
		$this->settingMapper->method('setSetting')->willReturnCallback(
			static function (string $key, mixed $value) use (&$written): AdminSetting {
				$written[$key] = $value;
				return new AdminSetting();
			}
		);
		$service = new AdminSettingsService(settingMapper: $this->settingMapper, tileLaunch: $tileLaunch);

		$service->updateSettings(settings: ['tileAllowedSchemes' => ['ms-word'], 'ssoLaunchTemplates' => ['raw']]);

		$this->assertSame(
			expected: [
				AdminSetting::KEY_TILE_ALLOWED_SCHEMES => ['ms-word'],
				AdminSetting::KEY_SSO_LAUNCH_TEMPLATES => [['id' => 'clean']],
			],
			actual: $written
		);
	}//end testUpdateSettingsStoresTheTileLaunchSettings()

	/**
	 * Office networks cannot be stored without the service that checks them.
	 *
	 * @return void
	 */
	public function testOfficeNetworksWithoutTheirCheckerAreRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Office networks cannot be checked here');

		$this->service->updateSettings(settings: ['officeNetworks' => ['10.0.0.0/8']]);
	}//end testOfficeNetworksWithoutTheirCheckerAreRefused()

	/**
	 * A leaver handover with a fallback that is not a string stores no fallback.
	 *
	 * @return void
	 */
	public function testLeaverHandoverWithANonStringFallbackStoresNone(): void {
		$this->settingMapper->expects($this->once())
			->method('setSetting')
			->with(\OCA\LaunchPad\Db\AdminSettingKey::LEAVER_HANDOVER->value, ['manager' => true, 'fallbackUid' => '']);

		$this->service->updateSettings(settings: ['leaverHandover' => ['manager' => true, 'fallbackUid' => 12]]);
	}//end testLeaverHandoverWithANonStringFallbackStoresNone()

	/**
	 * With app config the allowed-sites mode is read from it.
	 *
	 * @return void
	 */
	public function testGetSettingsReadsTheAllowedSitesModeFromAppConfig(): void {
		$this->settingMapper->method('getAllAsArray')->willReturn([]);
		$appConfig = $this->createMock(\OCP\IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($key === 'allowed_sites_mode' ? 'all' : $default)
		);
		$service = new AdminSettingsService(settingMapper: $this->settingMapper, appConfig: $appConfig);

		$this->assertSame(expected: 'all', actual: $service->getSettings()['allowedSitesMode']);
		$this->assertSame(expected: 'list', actual: $this->service->getSettings()['allowedSitesMode']);
	}//end testGetSettingsReadsTheAllowedSitesModeFromAppConfig()
}//end class
