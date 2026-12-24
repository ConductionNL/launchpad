<?php

/**
 * AnnouncementManagersTest
 *
 * Pins who manages announcements (REQ-ADM-034): a holder of Launchpad's
 * admin settings or of the delegated announcements setting, a member of a
 * former editor group until the move, and nobody else.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Controller\AnnouncementController;
use OCA\LaunchPad\Controller\AnnouncementReadController;
use OCA\LaunchPad\Db\AdminSettingMapper;
use OCA\LaunchPad\Db\SettingDelegations;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\AnnouncementManagers;
use OCA\LaunchPad\Settings\LaunchPadAdmin;
use OCA\LaunchPad\Settings\LaunchPadAnnouncementsAdmin;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Tests for AnnouncementManagers and the management endpoints' authorization.
 */
#[CoversClass(\OCA\LaunchPad\Service\AnnouncementManagers::class)]
class AnnouncementManagersTest extends TestCase {

	/**
	 * The check, with the setting classes Nextcloud's delegation gave each group.
	 *
	 * @param array<string, list<string>> $given   Setting classes by group id.
	 * @param mixed                       $editors The stored former editor groups.
	 *
	 * @return AnnouncementManagers
	 */
	private function managers(array $given, mixed $editors=['redactie']): AnnouncementManagers {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): ?IUser {
			if ($uid === 'ghost') {
				return null;
			}
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});
		$delegations = $this->createMock(originalClassName: SettingDelegations::class);
		$delegations->method('anyGiven')->willReturnCallback(
			static function (array $groupIds, array $classes) use ($given): bool {
				foreach ($groupIds as $groupId) {
					if (array_intersect($given[$groupId] ?? [], $classes) !== []) {
						return true;
					}
				}
				return false;
			}
		);

		$stored = $this->createMock(originalClassName: AdminSettingMapper::class);
		$stored->method('getValue')->willReturn($editors);
		$groups = $this->createMock(originalClassName: AdminTemplateService::class);
		$groups->method('getUserGroupIdsFor')->willReturnMap([
			['karin', ['redactie']],
			['femke', ['berichten']],
			['dirk', ['intranet-beheer']],
			['pieter', ['medewerkers']],
			['sanne', []],
		]);

		return new AnnouncementManagers(userManager: $users, delegations: $delegations, settings: $stored, userGroups: $groups);
	}//end managers()

	/**
	 * Holders of either setting by delegation manage, as do members of a former editor group; others do not.
	 *
	 * @spec openspec/changes/archive/2026-11-27-announcements-managed-in-settings/specs/announcements/spec.md#requirement-authors-publish-targeted-announcements-req-ann-001
	 *
	 * @return void
	 */
	public function testWhoManages(): void {
		$managers = $this->managers(given: [
			'berichten' => [LaunchPadAnnouncementsAdmin::class],
			'intranet-beheer' => [LaunchPadAdmin::class],
			'medewerkers' => ['OCA\Theming\Settings\Admin'],
		]);

		$this->assertTrue(condition: $managers->manages('femke'));
		$this->assertTrue(condition: $managers->manages('karin'), message: 'a former editor group counts until the move');
		$this->assertTrue(condition: $managers->manages('dirk'));
		$this->assertFalse(condition: $managers->manages('pieter'), message: 'another app\'s delegated setting does not count');
		$this->assertFalse(condition: $managers->manages('sanne'));
		$this->assertFalse(condition: $managers->manages('ghost'));
	}//end testWhoManages()

	/**
	 * Without former editor groups stored, or with a corrupt value, membership grants nothing.
	 *
	 * @return void
	 */
	public function testNoFormerEditorGroupsGrantNothing(): void {
		$this->assertFalse(condition: $this->managers(given: [], editors: [])->manages('karin'));
		$this->assertFalse(condition: $this->managers(given: [], editors: 'redactie')->manages('karin'));
		$this->assertTrue(condition: $this->managers(given: [])->manages('karin'));
	}//end testNoFormerEditorGroupsGrantNothing()

	/**
	 * The management endpoints.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function managementEndpoints(): array {
		return [
			'create' => [AnnouncementController::class, 'create'],
			'update' => [AnnouncementController::class, 'update'],
			'publish' => [AnnouncementController::class, 'publish'],
			'destroy' => [AnnouncementController::class, 'destroy'],
			'reach' => [AnnouncementController::class, 'reach'],
			'manage' => [AnnouncementController::class, 'manage'],
			'receipts' => [AnnouncementReadController::class, 'receipts'],
		];
	}//end managementEndpoints()

	/**
	 * Nextcloud checks the announcements setting before a management endpoint runs.
	 *
	 * @param class-string $class  The controller.
	 * @param string       $method The endpoint.
	 *
	 * @return void
	 */
	#[DataProvider('managementEndpoints')]
	public function testManagementEndpointsNameTheSetting(string $class, string $method): void {
		$reflection = new ReflectionMethod($class, $method);
		$classes = array_map(
			static fn ($attribute): string => $attribute->getArguments()['settings'],
			$reflection->getAttributes(AuthorizedAdminSetting::class)
		);

		$this->assertContains(needle: LaunchPadAnnouncementsAdmin::class, haystack: $classes);
		$this->assertContains(needle: LaunchPadAdmin::class, haystack: $classes);
		$this->assertSame(expected: [], actual: $reflection->getAttributes(NoAdminRequired::class));
	}//end testManagementEndpointsNameTheSetting()
}//end class
