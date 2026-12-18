<?php

/**
 * ActionAuthBaselineTest
 *
 * Unit tests for the ADR-023 non-admin baseline in
 * {@see \OCA\LaunchPad\Service\ActionAuthService}.
 *
 * REGRESSION GUARD: the shipped `lib/actions.seed.json` used to map EVERY
 * declared action to `["admin"]`, and nothing ever broadened it. A non-admin
 * hit `Action 'dashboard.list' requires admin rights` on the very first AJAX
 * call, so a fresh install was admin-only until someone hand-edited the
 * matrix — including the "Create your first dashboard" CTA the empty state
 * shows to exactly those users.
 *
 * These tests read the REAL shipped seed file, so they fail the moment the
 * baseline is reverted or an administrative action is accidentally
 * broadened.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Service\ActionAuthService;
use OCA\LaunchPad\Service\AdminTemplateService;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the shipped action-authorization baseline.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ActionAuthBaselineTest extends TestCase {
	private const SEED_PATH = __DIR__ . '/../../../lib/actions.seed.json';

	/**
	 * Administrative actions that MUST stay admin-only. Broadening any of
	 * these is a privilege escalation, not a usability fix.
	 *
	 * @var array<int, string>
	 */
	private const ADMIN_ONLY_ACTIONS = [
		'analytics.top-dashboards',
		'analytics.dashboard-detail',
		'analytics.instance-summary',
		'analytics.export-csv',
		'tile-analytics.top-tiles',
		'tile-analytics.dashboard-breakdown',
		'tile-analytics.export-csv',
		'dashboard-lock.force-release',
		'metadata-admin.list-fields',
		'metadata-admin.create-field',
		'metadata-admin.get-field',
		'metadata-admin.update-field',
		'metadata-admin.delete-field',
		'search-shortcut.list',
		'search-shortcut.save',
		'profile-fields.get-definitions',
		'profile-fields.save-definitions',
		'tile.create',
		'tile.update',
		'tile.destroy',
		// launcher-app-catalogue D4: keeping the catalogue and deciding on requests.
		'catalogue.manage',
		'catalogue.decide',
	];

	/**
	 * The ordinary end-user surface a fresh install MUST make usable.
	 *
	 * @var array<int, string>
	 */
	private const BASELINE_ACTIONS = [
		// REQ-ONAV-002: the organisation menu, filtered by the reader's groups.
		'admin-org-navigation.get-org-navigation',
		'dashboard.list',
		'dashboard.visible',
		// REQ-PPL-015: listing people follows the user-enumeration settings.
		'people-widget.get-users',
		'dashboard.get-active',
		'dashboard.show',
		'dashboard.create',
		'dashboard.update',
		'dashboard.delete',
		'dashboard.tree',
		'dashboard.activate',
		'dashboard.set-active-dashboard',
		'widget.list-available',
		'widget.get-items',
		'widget.add-widget',
		'widget.update-placement',
		'widget.remove-placement',
		'manifest.index',
		'template.gallery',
		'tile.index',
		// REQ-ROLE-006: any authenticated user may ask for their OWN role.
		// The `admin.` prefix is the controller's, not a privilege level:
		// getMyRole() only ever answers for the caller.
		'admin.get-my-role',
		// The dashboard owner's own versions, metadata values and rules
		// (REQ-VERS-002..005, REQ-MDFL-005, REQ-VIS-002). Each route checks
		// ownership per object, so the action reaches only the caller's own.
		'dashboard-metadata.set-metadata',
		'dashboard-version.list-versions',
		'dashboard-version.fetch-version',
		'dashboard-version.create-version',
		'dashboard-version.restore-version',
		'rule.get-rules',
		// REQ-DASH-032..034: the owner publishes, unpublishes and schedules
		// their own dashboard; each route checks owner-or-admin.
		'dashboard.publish',
		'dashboard.unpublish',
		'dashboard.schedule',
		// REQ-VIS-001: the owner adds rules to the widgets of their own
		// dashboard; the route checks placement ownership first.
		'rule.add-rule',
		// REQ-VIS-003/004: the owner changes and removes those rules.
		'rule.update-rule',
		'rule.delete-rule',
		// REQ-LANGUI-001: the owner manages their dashboard's language
		// versions; each translation write checks ownership per dashboard.
		'dashboard-translation.create',
		'dashboard-translation.update',
		'dashboard-translation.destroy',
		'dashboard-translation.set-primary',
		// REQ-PEX-002: every person fills their own profile fields.
		'profile-fields.get-own',
		'profile-fields.save-own',
		// launcher-app-catalogue D4: every user sees the catalogue and may ask for an app.
		'catalogue.list',
		'catalogue.request',
	];

	/** @var IAppConfig&MockObject */
	private $appConfig;

	/** @var IGroupManager&MockObject */
	private $groupManager;

	/** @var AdminTemplateService&MockObject */
	private $adminTemplateService;

	/**
	 * Set up fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->adminTemplateService = $this->createMock(AdminTemplateService::class);
	}//end setUp()

	/**
	 * Read the shipped seed's `actions` map.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function seedActions(): array {
		$raw = file_get_contents(self::SEED_PATH);
		$this->assertIsString($raw, 'lib/actions.seed.json must be readable.');

		$parsed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		$this->assertIsArray($parsed['actions'] ?? null);

		return $parsed['actions'];
	}//end seedActions()

	/**
	 * Build the service with the given matrix already stored.
	 *
	 * @param array<string, array<int, string>> $matrix The stored matrix.
	 *
	 * @return ActionAuthService
	 */
	private function serviceWithMatrix(array $matrix): ActionAuthService {
		$this->appConfig
			->method('getValueString')
			->willReturn(json_encode($matrix, JSON_THROW_ON_ERROR));

		return new ActionAuthService(
			appConfig: $this->appConfig,
			groupManager: $this->groupManager,
			adminTemplateService: $this->adminTemplateService,
		);
	}//end serviceWithMatrix()

	/**
	 * A non-admin user with no group memberships at all.
	 *
	 * @return IUser&MockObject
	 */
	private function ordinaryUser(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('recipient');
		$this->groupManager->method('isAdmin')->with('recipient')->willReturn(false);
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturn([]);

		return $user;
	}//end ordinaryUser()

	/**
	 * The whole defect in one assertion: with the SHIPPED seed loaded, an
	 * ordinary non-admin user with zero groups may list dashboards.
	 *
	 * Pre-fix the seed mapped `dashboard.list` to `["admin"]` and this threw
	 * `Action 'dashboard.list' requires admin rights`.
	 *
	 * @return void
	 */
	public function testShippedSeedLetsAnOrdinaryUserListDashboards(): void {
		$service = $this->serviceWithMatrix($this->seedActions());

		$service->requireAction($this->ordinaryUser(), 'dashboard.list');

		$this->addToAssertionCount(1);
	}//end testShippedSeedLetsAnOrdinaryUserListDashboards()

	/**
	 * The empty state offers "Create your first dashboard" to exactly the
	 * users who could not call it. The shipped seed must make that CTA work.
	 *
	 * @return void
	 */
	public function testShippedSeedLetsAnOrdinaryUserCreateADashboard(): void {
		$service = $this->serviceWithMatrix($this->seedActions());

		$service->requireAction($this->ordinaryUser(), 'dashboard.create');

		$this->addToAssertionCount(1);
	}//end testShippedSeedLetsAnOrdinaryUserCreateADashboard()

	/**
	 * Every action on the ordinary end-user surface passes for a non-admin
	 * under the shipped seed.
	 *
	 * @return void
	 */
	public function testShippedSeedCoversTheWholeOrdinaryUserSurface(): void {
		$service = $this->serviceWithMatrix($this->seedActions());
		$user = $this->ordinaryUser();

		foreach (self::BASELINE_ACTIONS as $action) {
			$service->requireAction($user, $action);
		}

		$this->addToAssertionCount(count(self::BASELINE_ACTIONS));
	}//end testShippedSeedCoversTheWholeOrdinaryUserSurface()

	/**
	 * The other half of the decision: administrative actions stay
	 * admin-only. This is what stops the fix from being "open everything up".
	 *
	 * @return void
	 */
	public function testShippedSeedKeepsAdministrativeActionsAdminOnly(): void {
		$seed = $this->seedActions();

		foreach (self::ADMIN_ONLY_ACTIONS as $action) {
			$this->assertArrayHasKey($action, $seed, "Seed is missing {$action}.");
			$this->assertSame(
				['admin'],
				$seed[$action],
				"Administrative action {$action} must stay admin-only."
			);
		}
	}//end testShippedSeedKeepsAdministrativeActionsAdminOnly()

	/**
	 * An administrative action is still refused for a non-admin at runtime.
	 *
	 * @return void
	 */
	public function testAdministrativeActionIsStillRefusedForNonAdmins(): void {
		$service = $this->serviceWithMatrix($this->seedActions());

		$this->expectException(OCSForbiddenException::class);
		$this->expectExceptionMessage(
			"Action 'analytics.instance-summary' requires admin rights"
		);

		$service->requireAction($this->ordinaryUser(), 'analytics.instance-summary');
	}//end testAdministrativeActionIsStillRefusedForNonAdmins()

	/**
	 * The `@all` sentinel means "every authenticated user" — it is not
	 * matched against real group memberships (there is no Nextcloud group
	 * that contains every account).
	 *
	 * @return void
	 */
	public function testAllUsersSentinelGrantsAccessWithoutAnyGroupMembership(): void {
		$service = $this->serviceWithMatrix(
			['some.action' => ['admin', ActionAuthService::GROUP_ALL_USERS]]
		);

		$service->requireAction($this->ordinaryUser(), 'some.action');

		$this->addToAssertionCount(1);
	}//end testAllUsersSentinelGrantsAccessWithoutAnyGroupMembership()

	/**
	 * Default-deny is untouched: an action absent from the matrix, and an
	 * action explicitly narrowed to `["admin"]`, both still refuse.
	 *
	 * @return void
	 */
	public function testDefaultDenyIsUnchanged(): void {
		$service = $this->serviceWithMatrix(['known.action' => ['admin']]);
		$user = $this->ordinaryUser();

		$threw = 0;
		foreach (['known.action', 'entirely.unknown'] as $action) {
			try {
				$service->requireAction($user, $action);
			} catch (OCSForbiddenException) {
				$threw++;
			}
		}

		$this->assertSame(2, $threw, 'Both actions must still be refused.');
	}//end testDefaultDenyIsUnchanged()

	/**
	 * An admin who deliberately narrows a baseline action back down to
	 * `["admin"]` is obeyed — the sentinel is data, not a hardcoded bypass.
	 *
	 * @return void
	 */
	public function testAdminCanNarrowABaselineActionBackDown(): void {
		$service = $this->serviceWithMatrix(['dashboard.list' => ['admin']]);

		$this->expectException(OCSForbiddenException::class);

		$service->requireAction($this->ordinaryUser(), 'dashboard.list');
	}//end testAdminCanNarrowABaselineActionBackDown()

	/**
	 * Every action the seed declares is either admin-only or carries the
	 * sentinel — no half-configured entries, and the seed stays the single
	 * source of truth the repair step reads.
	 *
	 * @return void
	 */
	public function testSeedEntriesAlwaysIncludeAdmin(): void {
		foreach ($this->seedActions() as $action => $groups) {
			$this->assertContains(
				'admin',
				$groups,
				"Seed entry {$action} must keep admin in the list."
			);
		}
	}//end testSeedEntriesAlwaysIncludeAdmin()

	/**
	 * An administrator passes even an action the matrix does not name.
	 *
	 * @return void
	 */
	public function testAnAdministratorPassesWithoutReadingTheMatrix(): void {
		$this->appConfig->expects($this->never())->method('getValueString');
		$this->groupManager->method('isAdmin')->with('root')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('root');

		(new ActionAuthService(
			appConfig: $this->appConfig,
			groupManager: $this->groupManager,
			adminTemplateService: $this->adminTemplateService,
		))->requireAction($user, 'unknown.action');

		$this->addToAssertionCount(1);
	}//end testAnAdministratorPassesWithoutReadingTheMatrix()

	/**
	 * A group-scoped action passes for a member of one of its groups and
	 * refuses anyone else.
	 *
	 * @return void
	 */
	public function testAGroupScopedActionFollowsGroupMembership(): void {
		$service = $this->serviceWithMatrix(['team.action' => ['admin', 'sales', 'hr']]);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->adminTemplateService->method('getUserGroupIdsFor')->willReturnCallback(
			static fn (string $uid): array => $uid === 'member' ? ['hr'] : ['support']
		);
		$member = $this->createMock(IUser::class);
		$member->method('getUID')->willReturn('member');
		$outsider = $this->createMock(IUser::class);
		$outsider->method('getUID')->willReturn('outsider');

		$service->requireAction($member, 'team.action');

		$this->expectException(OCSForbiddenException::class);
		$this->expectExceptionMessage("Action 'team.action' not allowed for your groups");
		$service->requireAction($outsider, 'team.action');
	}//end testAGroupScopedActionFollowsGroupMembership()
}//end class
