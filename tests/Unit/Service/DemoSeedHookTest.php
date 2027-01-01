<?php

/**
 * Tests for DemoSeedHook: the one route that loads a demo seed, for occ and for an OpenRegister example set.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md#requirement-req-demo-043-an-example-set-loads-a-demo-seed-through-the-seed-hook
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Kernel\Contracts\SetupWizardServiceInterface;
use OCA\LaunchPad\Service\DashboardTreeService;
use OCA\LaunchPad\Service\DemoSeedHook;
use OCA\LaunchPad\Service\DemoSeedPasswords;
use OCA\LaunchPad\Service\DemoSeedService;
use OCA\LaunchPad\Service\SetupStatusDocument;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class DemoSeedHookTest extends TestCase {

	/**
	 * A report of a load that created dashboard u-1 and updated u-2.
	 *
	 * @return array<string, mixed>
	 */
	private static function report(): array {
		return [
			'dashboards' => [
				['uuid' => 'u-1', 'created' => true],
				['uuid' => 'u-2', 'created' => false],
			],
		];
	}//end report()

	public function testApplyLoadsEveryLanguageWithTheRunPasswordAndRecordsOnlyCreatedBoards(): void {
		$seeds = $this->createMock(DemoSeedService::class);
		$seeds->method('definition')->willReturn(['users' => [['id' => 'pieter']]]);
		$seeds->expects($this->once())->method('retireShowcases')->willReturn([]);
		$seeds->expects($this->once())->method('loadEveryLanguage')
			->with('zuiddrecht-boards', 'demo-pass', 'nl')
			->willReturn(self::report());

		$written = [];
		$config  = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('nl');
		$config->method('setUserValue')->willReturnCallback(function (string $userId, string $appName, string $key, string $value) use (&$written): void {
			$written[] = [$userId, $appName, $key, $value];
		});

		$wizard = $this->createMock(SetupWizardServiceInterface::class);
		$wizard->expects($this->once())->method('markWizardComplete');
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->once())->method('setValueString')->with('launchpad', SetupStatusDocument::DEMO_DECIDED_KEY, 'installed');

		$hook = new DemoSeedHook(seeds: $seeds, config: $config, setupWizard: $wizard, appConfig: $appConfig);
		$made = $hook->apply(
			seed: 'zuiddrecht-boards',
			options: [
				'retireShowcases' => true,
				'password'        => 'demo-pass',
				'preferences'     => [['user' => 'hanneke', 'key' => 'pref_dismissed-notices', 'value' => '["n-1"]']],
				'accounts'        => ['pieter' => 'pieter'],
			]
		);

		$this->assertSame(['dashboards' => ['u-1']], $made);
		$this->assertSame([['hanneke', 'launchpad', 'pref_dismissed-notices', '["n-1"]']], $written);
	}//end testApplyLoadsEveryLanguageWithTheRunPasswordAndRecordsOnlyCreatedBoards()

	public function testUserSettingsAreWrittenForTheSeedsUsersAndRevertRestoresThem(): void {
		$seeds = $this->createMock(DemoSeedService::class);
		$seeds->method('definition')->willReturn(['users' => [['id' => 'hanneke'], ['id' => 'nieuw']]]);
		$seeds->method('loadEveryLanguage')->willReturn(['dashboards' => []]);

		$store  = [];
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, $default='') use (&$store) {
				return ($store[$userId.'|'.$appName.'|'.$key] ?? $default);
			}
		);
		$config->method('setUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key, $value) use (&$store): void {
				$store[$userId.'|'.$appName.'|'.$key] = (string)$value;
			}
		);
		$config->method('deleteUserValue')->willReturnCallback(
			static function (string $userId, string $appName, string $key) use (&$store): void {
				unset($store[$userId.'|'.$appName.'|'.$key]);
			}
		);

		$hook   = new DemoSeedHook(seeds: $seeds, config: $config);
		$record = $hook->apply(seed: 'zuiddrecht-boards', options: ['userSettings' => [['app' => 'firstrunwizard', 'key' => 'show', 'value' => '0']]]);

		$this->assertSame('0', $store['hanneke|firstrunwizard|show']);
		$this->assertSame('0', $store['nieuw|firstrunwizard|show']);
		$this->assertCount(2, $record['settings']);

		$hook->revert(seed: 'zuiddrecht-boards', record: $record);

		$this->assertSame([], $store);
	}//end testUserSettingsAreWrittenForTheSeedsUsersAndRevertRestoresThem()

	public function testARefreshThatCreatesNothingRecordsNothingAndALanguageOptionLoadsThatOne(): void {
		$seeds = $this->createMock(DemoSeedService::class);
		$seeds->expects($this->never())->method('retireShowcases');
		$seeds->expects($this->once())->method('load')->with('zuiddrecht-boards', '', 'en')
			->willReturn(['dashboards' => [['uuid' => 'u-1', 'created' => false]]]);

		$hook = new DemoSeedHook(seeds: $seeds, config: $this->createMock(IConfig::class));
		$this->assertSame([], $hook->apply(seed: 'zuiddrecht-boards', options: ['lang' => 'en']));
	}//end testARefreshThatCreatesNothingRecordsNothingAndALanguageOptionLoadsThatOne()

	public function testFollowPasswordGivesTheSeedsExistingUsersTheRunPassword(): void {
		$seeds = $this->createMock(DemoSeedService::class);
		$seeds->method('load')->willReturn(['dashboards' => []]);
		$seeds->expects($this->once())->method('definition')->with('zuiddrecht-boards')
			->willReturn(['users' => [['id' => 'hanneke']]]);
		$hanneke = $this->createMock(IUser::class);
		$hanneke->expects($this->once())->method('setPassword')->with('New-2027!')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($hanneke);
		$users->method('checkPassword')->willReturn(false);

		$hook = new DemoSeedHook(
			seeds: $seeds,
			config: $this->createMock(IConfig::class),
			passwords: new DemoSeedPasswords(users: $users)
		);
		$this->assertSame([], $hook->apply(seed: 'zuiddrecht-boards', options: ['lang' => 'en', 'password' => 'New-2027!', 'followPassword' => true]));
	}//end testFollowPasswordGivesTheSeedsExistingUsersTheRunPassword()

	public function testWithoutFollowPasswordExistingUsersKeepTheirPassword(): void {
		$seeds = $this->createMock(DemoSeedService::class);
		$seeds->method('load')->willReturn(['dashboards' => []]);
		$seeds->expects($this->never())->method('definition');
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->never())->method('get');

		$hook = new DemoSeedHook(
			seeds: $seeds,
			config: $this->createMock(IConfig::class),
			passwords: new DemoSeedPasswords(users: $users)
		);
		$hook->apply(seed: 'zuiddrecht-boards', options: ['lang' => 'en', 'password' => 'New-2027!']);
	}//end testWithoutFollowPasswordExistingUsersKeepTheirPassword()

	public function testRevertDeletesTheCreatedBoardsAndSkipsOnesAlreadyGone(): void {
		$board  = new Dashboard();
		$mapper = $this->createMock(DashboardMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid) use ($board): Dashboard {
			if ($uuid === 'gone') {
				throw new DoesNotExistException('gone');
			}

			return $board;
		});
		$tree = $this->createMock(DashboardTreeService::class);
		$tree->expects($this->once())->method('deleteSubtree')->with($board)->willReturn(1);

		$hook = new DemoSeedHook(
			seeds: $this->createMock(DemoSeedService::class),
			config: $this->createMock(IConfig::class),
			dashboards: $mapper,
			tree: $tree
		);
		$hook->revert(seed: 'zuiddrecht-boards', record: ['dashboards' => ['u-1', 'gone']]);
	}//end testRevertDeletesTheCreatedBoardsAndSkipsOnesAlreadyGone()
}//end class
