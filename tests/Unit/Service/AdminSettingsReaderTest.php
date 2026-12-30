<?php

/**
 * AdminSettingsReader test.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/archive/retrofit-2026-05-24-annotate-launchpad/tasks.md#task-1
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\AdminSetting;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\AdminSettingsReader;
use OCA\LaunchPad\Service\AdminSettingValueChecks;
use OCA\LaunchPad\Service\OfficeNetworkService;
use OCA\LaunchPad\Service\TileLaunchSettings;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The reader fills in defaults and repairs hand-edited stored values.
 */
class AdminSettingsReaderTest extends TestCase {

	public function testEmptyStorageReadsAsTheDefaults(): void {
		$reader   = new AdminSettingsReader(tileLaunch: new TileLaunchSettings(), checks: new AdminSettingValueChecks());
		$settings = $reader->settings(settings: []);

		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $settings['defaultPermissionLevel']);
		$this->assertSame(Dashboard::PERMISSION_ADD_ONLY, $settings['defaultSharePermissionLevel']);
		$this->assertFalse($settings['allowUserDashboards']);
		$this->assertSame(AdminSettingsService::DEFAULT_LINK_CREATE_FILE_EXTENSIONS, $settings['linkCreateFileExtensions']);
		$this->assertSame(AdminSettingsService::DEFAULT_QUICKSEARCH_FALLBACK_TARGET, $settings['quicksearchFallbackTarget']);
		$this->assertSame('', $settings['currentAddress']);
		$this->assertFalse($settings['currentAddressInOfficeNetworks']);
		$this->assertSame('list', $settings['allowedSitesMode']);
	}//end testEmptyStorageReadsAsTheDefaults()

	public function testHandEditedValuesAreClampedOrReplaced(): void {
		$reader   = new AdminSettingsReader(tileLaunch: new TileLaunchSettings(), checks: new AdminSettingValueChecks());
		$settings = $reader->settings(
			settings: [
				AdminSetting::KEY_MAX_DASHBOARDS_PER_USER        => 999999,
				AdminSetting::KEY_MAX_WIDGETS_PER_DASHBOARD      => -3,
				AdminSetting::KEY_QUICKSEARCH_FALLBACK_TARGET    => 'javascript:alert(1)',
				AdminSetting::KEY_LINK_CREATE_FILE_EXTENSIONS    => ['pdf'],
			]
		);

		$this->assertSame(AdminSettingsService::QUOTA_MAX, $settings['maxDashboardsPerUser']);
		$this->assertSame(0, $settings['maxWidgetsPerDashboard']);
		$this->assertSame(AdminSettingsService::DEFAULT_QUICKSEARCH_FALLBACK_TARGET, $settings['quicksearchFallbackTarget']);
		$this->assertSame(['pdf'], $settings['linkCreateFileExtensions']);
	}//end testHandEditedValuesAreClampedOrReplaced()

	public function testOfficeAddressAndAllowedSitesModeComeFromTheirServices(): void {
		$office = $this->createMock(OfficeNetworkService::class);
		$office->method('currentAddress')->willReturn('10.0.0.5');
		$office->method('isOfficeRequest')->willReturn(true);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('none');

		$reader   = new AdminSettingsReader(tileLaunch: new TileLaunchSettings(), checks: new AdminSettingValueChecks(), officeNetworks: $office, appConfig: $config);
		$settings = $reader->settings(settings: []);

		$this->assertSame('10.0.0.5', $settings['currentAddress']);
		$this->assertTrue($settings['currentAddressInOfficeNetworks']);
		$this->assertSame('none', $settings['allowedSitesMode']);
	}//end testOfficeAddressAndAllowedSitesModeComeFromTheirServices()
}//end class
