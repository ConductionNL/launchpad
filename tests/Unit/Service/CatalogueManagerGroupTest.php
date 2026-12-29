<?php

/**
 * Unit tests for the catalogue manager group.
 *
 * @category Test
 * @package  Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Service\CatalogueManagerGroup;
use OCA\LaunchPad\Service\CatalogueService;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogueManagerGroup::class)]
class CatalogueManagerGroupTest extends TestCase {

	public function testTheStoredGroupIsRead(): void {
		$settings = $this->createMock(AdminSettingMapper::class);
		$settings->expects($this->once())
			->method('getValue')
			->with(CatalogueService::MANAGER_GROUP_SETTING, '')
			->willReturn('appbeheer');

		$group = new CatalogueManagerGroup(settingMapper: $settings, groupManager: $this->createMock(IGroupManager::class));

		$this->assertSame('appbeheer', $group->get());
	}

	public function testNoStoredGroupReadsAsEmpty(): void {
		$settings = $this->createMock(AdminSettingMapper::class);
		$settings->method('getValue')->willReturn(null);

		$group = new CatalogueManagerGroup(settingMapper: $settings, groupManager: $this->createMock(IGroupManager::class));

		$this->assertSame('', $group->get());
	}

	public function testAnExistingGroupIsStoredTrimmed(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->with('appbeheer')->willReturn(true);
		$settings = $this->createMock(AdminSettingMapper::class);
		$settings->expects($this->once())->method('setSetting')->with(CatalogueService::MANAGER_GROUP_SETTING, 'appbeheer');

		$this->assertSame('appbeheer', (new CatalogueManagerGroup(settingMapper: $settings, groupManager: $groups))->set(groupId: ' appbeheer '));
	}

	public function testAnEmptyGroupClearsTheSettingWithoutLookingTheGroupUp(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('groupExists');
		$settings = $this->createMock(AdminSettingMapper::class);
		$settings->expects($this->once())->method('setSetting')->with(CatalogueService::MANAGER_GROUP_SETTING, '');

		$this->assertSame('', (new CatalogueManagerGroup(settingMapper: $settings, groupManager: $groups))->set(groupId: ''));
	}

	public function testAnUnknownGroupIsRefusedAndNothingIsStored(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn(false);
		$settings = $this->createMock(AdminSettingMapper::class);
		$settings->expects($this->never())->method('setSetting');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('There is no such group.');

		(new CatalogueManagerGroup(settingMapper: $settings, groupManager: $groups))->set(groupId: 'nobody');
	}
}
