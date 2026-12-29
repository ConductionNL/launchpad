<?php

/**
 * Unit tests for the viewer timezone read of the page settings sources.
 *
 * @category Test
 * @package  Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Controller;

use OCA\LaunchPad\Controller\PageSettingsSources;
use OCA\LaunchPad\Kernel\Contracts\PublicStartPageInterface;
use OCA\LaunchPad\Kernel\Contracts\SearchShortcutServiceInterface;
use OCA\LaunchPad\Service\AdminSettingsService;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\RoleFeaturePermissionService;
use OCP\IConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(PageSettingsSources::class)]
class PageSettingsSourcesTimezoneTest extends TestCase {

	private function sources(?IConfig $config): PageSettingsSources {
		return new PageSettingsSources(
			roleFeaturePerm: $this->createMock(RoleFeaturePermissionService::class),
			treeService: $this->createMock(DashboardTreeService::class),
			logger: $this->createMock(LoggerInterface::class),
			adminSettingsService: $this->createMock(AdminSettingsService::class),
			publicStartPage: $this->createMock(PublicStartPageInterface::class),
			urlGenerator: $this->createMock(IURLGenerator::class),
			searchShortcuts: $this->createMock(SearchShortcutServiceInterface::class),
			config: $config
		);
	}

	public function testTheStoredZoneIsReturned(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->once())
			->method('getUserValue')
			->with('alice', 'core', 'timezone', '')
			->willReturn('Europe/Amsterdam');

		$this->assertSame('Europe/Amsterdam', $this->sources(config: $config)->viewerTimezone(userId: 'alice'));
	}

	public function testAnAnonymousViewerHasNoZone(): void {
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('getUserValue');

		$this->assertSame('', $this->sources(config: $config)->viewerTimezone(userId: ''));
	}

	public function testWithoutConfigThereIsNoZone(): void {
		$this->assertSame('', $this->sources(config: null)->viewerTimezone(userId: 'alice'));
	}
}
