<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Tests\Unit\Controller;

use OCA\LaunchPad\Controller\PageSettingsSources;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\PublicStartPage;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCA\LaunchPad\Service\SearchShortcutService;
use OCP\IConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The viewer's timezone, read from their Nextcloud settings.
 *
 * @spec openspec/specs/clock-weather-widgets/spec.md
 */
#[CoversClass(PageSettingsSources::class)]
final class PageSettingsSourcesTest extends TestCase {

	/**
	 * The sources with an optional config.
	 *
	 * @param IConfig|null $config The Nextcloud config, or null.
	 *
	 * @return PageSettingsSources
	 */
	private function sources(?IConfig $config=null): PageSettingsSources {
		return new PageSettingsSources(
			roleFeaturePerm: $this->createMock(RoleFeaturePermissionService::class),
			treeService: $this->createMock(DashboardTreeService::class),
			logger: $this->createMock(LoggerInterface::class),
			adminSettingsService: $this->createMock(AdminSettingsService::class),
			publicStartPage: $this->createMock(PublicStartPage::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
			searchShortcuts: $this->createMock(SearchShortcutService::class),
			config: $config
		);
	}//end sources()

	/**
	 * The timezone is the viewer's own Nextcloud setting.
	 *
	 * @return void
	 */
	public function testTheTimezoneIsTheViewersNextcloudSetting(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())
			->method('getUserValue')
			->with('alice', 'core', 'timezone', '')
			->willReturn('Europe/Amsterdam');

		$this->assertSame(expected: 'Europe/Amsterdam', actual: $this->sources(config: $config)->userTimezone(userId: 'alice'));
	}//end testTheTimezoneIsTheViewersNextcloudSetting()

	/**
	 * Nobody signed in, or no config at all, is an unknown timezone and reads nothing.
	 *
	 * @return void
	 */
	public function testAnAnonymousViewerOrMissingConfigHasNoTimezone(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('getUserValue');

		$this->assertSame(expected: '', actual: $this->sources(config: $config)->userTimezone(userId: ''));
		$this->assertSame(expected: '', actual: $this->sources()->userTimezone(userId: 'alice'));
	}//end testAnAnonymousViewerOrMissingConfigHasNoTimezone()
}//end class
