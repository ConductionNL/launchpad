<?php

/**
 * Unit tests for PortalUserPolicy and the app menu entry it gates (REQ-DASH-041).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Listener\NavigationEntryListener;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCA\LaunchPad\Service\PortalUserPolicy;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Navigation\Events\LoadAdditionalEntriesEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A user whose every group is a configured portal group gets no Launchpad.
 *
 *
 * @spec openspec/changes/organisation-default-is-a-normal-dashboard/specs/dashboards/spec.md#requirement-req-dash-041-portal-only-users-get-no-launchpad-dashboard
 */
#[CoversClass(\OCA\LaunchPad\Service\PortalUserPolicy::class)]
#[CoversClass(\OCA\LaunchPad\Listener\NavigationEntryListener::class)]
class PortalUserPolicyTest extends TestCase {

	/**
	 * A policy with this config value, these groups and this admin flag.
	 *
	 * @param string   $config  The stored `portal_groups` value.
	 * @param string[] $groups  The user's groups.
	 * @param bool     $isAdmin Whether the user is an admin.
	 * @param bool     $exists  Whether the user exists.
	 *
	 * @return PortalUserPolicy
	 */
	private function policy(string $config, array $groups, bool $isAdmin=false, bool $exists=true): PortalUserPolicy {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($config);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);
		$resolver = $this->createMock(AdminTemplateService::class);
		$resolver->method('getUserGroupIdsFor')->willReturn($exists === true ? $groups : []);

		return new PortalUserPolicy(appConfig: $appConfig, groupManager: $groupManager, groups: $resolver);
	}//end policy()

	/**
	 * The cases.
	 *
	 * @return array<string, array{0: string, 1: string[], 2: bool, 3: bool, 4: bool}>
	 */
	public static function cases(): array {
		return [
			'only portal groups'        => ['["portal","clients"]', ['portal'], false, true, true],
			'also a staff group'        => ['["portal"]', ['portal', 'staff'], false, true, false],
			'no groups at all'          => ['["portal"]', [], false, true, false],
			'nothing configured'        => ['[]', ['portal'], false, true, false],
			'broken config'             => ['not json', ['portal'], false, true, false],
			'an admin in a portal group' => ['["portal"]', ['portal'], true, true, false],
			'an unknown user'           => ['["portal"]', ['portal'], false, false, false],
			'empty names are ignored'   => ['["", 3, "portal"]', ['portal'], false, true, true],
		];
	}//end cases()

	/**
	 * Who is portal-only.
	 *
	 * @param string   $config   The stored value.
	 * @param string[] $groups   The user's groups.
	 * @param bool     $isAdmin  Admin flag.
	 * @param bool     $exists   Whether the user exists.
	 * @param bool     $expected The answer.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testIsPortalOnly(string $config, array $groups, bool $isAdmin, bool $exists, bool $expected): void {
		$this->assertSame($expected, $this->policy(config: $config, groups: $groups, isAdmin: $isAdmin, exists: $exists)->isPortalOnly(userId: 'u'));
	}//end testIsPortalOnly()

	/**
	 * The listener under test.
	 *
	 * @param INavigationManager $navigation The app menu.
	 * @param bool               $portalOnly Whether the signed-in user is portal-only.
	 *
	 * @return NavigationEntryListener
	 */
	private function listener(INavigationManager $navigation, bool $portalOnly): NavigationEntryListener {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('u');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('/apps/launchpad/');
		$urls->method('imagePath')->willReturn('/apps/launchpad/img/app.svg');
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$l10n = $this->createMock(IFactory::class);
		$l10n->method('get')->willReturn($l);
		$groups = ['staff'];
		if ($portalOnly === true) {
			$groups = ['portal'];
		}

		return new NavigationEntryListener(
			navigation: $navigation,
			userSession: $session,
			portalUsers: $this->policy(config: '["portal"]', groups: $groups),
			urls: $urls,
			l10n: $l10n
		);
	}//end listener()

	/**
	 * Staff get the menu entry, with the id, order and route it had in info.xml.
	 *
	 * @return void
	 */
	public function testStaffGetTheMenuEntry(): void {
		$navigation = $this->createMock(INavigationManager::class);
		$navigation->expects($this->once())->method('add')->with($this->callback(
			static fn (array $entry): bool => $entry['id'] === 'launchpad' && $entry['order'] === -5
				&& $entry['href'] === '/apps/launchpad/' && $entry['app'] === 'launchpad' && $entry['name'] === 'Launchpad'
		));

		$this->listener(navigation: $navigation, portalOnly: false)->handle(new LoadAdditionalEntriesEvent());
	}//end testStaffGetTheMenuEntry()

	/**
	 * A portal-only user does not, and another event is ignored.
	 *
	 * @return void
	 */
	public function testAPortalOnlyUserGetsNoMenuEntry(): void {
		$navigation = $this->createMock(INavigationManager::class);
		$navigation->expects($this->never())->method('add');

		$listener = $this->listener(navigation: $navigation, portalOnly: true);
		$listener->handle(new LoadAdditionalEntriesEvent());
		$this->listener(navigation: $navigation, portalOnly: false)->handle(new Event());
	}//end testAPortalOnlyUserGetsNoMenuEntry()
}//end class
