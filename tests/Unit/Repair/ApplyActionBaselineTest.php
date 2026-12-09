<?php

/**
 * ApplyActionBaselineTest
 *
 * Unit tests for {@see \OCA\LaunchPad\Repair\ApplyActionBaseline} — the
 * upgrade path that brings ALREADY-INSTALLED instances onto the ADR-023
 * non-admin baseline.
 *
 * REGRESSION GUARD: `InitializeActions` only seeds when the matrix is empty,
 * so shipping a broader seed alone fixes nothing on an existing instance —
 * it stays on the all-admin matrix forever. This step closes that gap while
 * preserving deliberate admin customisation, and records a version marker so
 * it cannot re-broaden an action an admin later narrowed.
 *
 * @category  Test
 * @package   OCA\LaunchPad\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 LaunchPad Contributors
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Repair;

use OCA\LaunchPad\Repair\ApplyActionBaseline;
use OCA\LaunchPad\Service\ActionAuthService;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the baseline-application repair step.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ApplyActionBaselineTest extends TestCase {

	/** @var ActionAuthService&MockObject */
	private $actionAuth;

	/** @var IAppConfig&MockObject */
	private $appConfig;

	/** @var IOutput&MockObject */
	private $output;

	private ApplyActionBaseline $step;

	/**
	 * Set up fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->actionAuth = $this->createMock(ActionAuthService::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->output = $this->createMock(IOutput::class);

		$this->step = new ApplyActionBaseline(
			actionAuth: $this->actionAuth,
			appConfig: $this->appConfig,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * The step is named so `occ upgrade` output is legible.
	 *
	 * @return void
	 */
	public function testHasAName(): void {
		$this->assertNotSame('', $this->step->getName());
	}//end testHasAName()

	/**
	 * The core upgrade behaviour: an entry still holding the pristine
	 * `["admin"]` default is broadened to the shipped baseline.
	 *
	 * @return void
	 */
	public function testPristineAdminOnlyEntryIsBroadened(): void {
		$this->appConfig->method('getValueInt')->willReturn(0);
		$this->actionAuth->method('getMatrix')->willReturn(
			[
				'dashboard.list' => ['admin'],
				'analytics.instance-summary' => ['admin'],
			]
		);

		$written = null;
		$this->actionAuth
			->expects($this->once())
			->method('setMatrix')
			->willReturnCallback(
				function (array $matrix) use (&$written) {
					$written = $matrix;
				}
			);

		$this->step->run($this->output);

		$this->assertContains(
			ActionAuthService::GROUP_ALL_USERS,
			$written['dashboard.list'],
			'dashboard.list must be broadened to the baseline.'
		);
		$this->assertSame(
			['admin'],
			$written['analytics.instance-summary'],
			'Administrative actions must stay admin-only.'
		);
	}//end testPristineAdminOnlyEntryIsBroadened()

	/**
	 * An admin-customized entry is NEVER rewritten — a deliberate grant to
	 * a specific group must survive the upgrade untouched.
	 *
	 * @return void
	 */
	public function testAdminCustomizedEntryIsPreserved(): void {
		$this->appConfig->method('getValueInt')->willReturn(0);
		$this->actionAuth->method('getMatrix')->willReturn(
			['dashboard.list' => ['admin', 'editors']]
		);

		$written = null;
		$this->actionAuth
			->method('setMatrix')
			->willReturnCallback(
				function (array $matrix) use (&$written) {
					$written = $matrix;
				}
			);

		$this->step->run($this->output);

		$this->assertSame(
			['admin', 'editors'],
			$written['dashboard.list'],
			'An admin-customized entry must not be rewritten.'
		);
	}//end testAdminCustomizedEntryIsPreserved()

	/**
	 * The version marker is actually WRITTEN. A version gate whose key is
	 * never written is not a gate — it just re-runs on every upgrade and
	 * silently undoes an admin's later narrowing.
	 *
	 * @return void
	 */
	public function testVersionMarkerIsWritten(): void {
		$this->appConfig->method('getValueInt')->willReturn(0);
		$this->actionAuth->method('getMatrix')->willReturn(['dashboard.list' => ['admin']]);

		$this->appConfig
			->expects($this->once())
			->method('setValueInt')
			->with('launchpad', 'actions_baseline_version', $this->greaterThan(0));

		$this->step->run($this->output);
	}//end testVersionMarkerIsWritten()

	/**
	 * A second run is a no-op: the matrix is not rewritten once the marker
	 * records the baseline as applied.
	 *
	 * @return void
	 */
	public function testAlreadyAppliedRunIsANoOp(): void {
		$this->appConfig->method('getValueInt')->willReturn(99);

		$this->actionAuth->expects($this->never())->method('setMatrix');
		$this->appConfig->expects($this->never())->method('setValueInt');

		$this->step->run($this->output);
	}//end testAlreadyAppliedRunIsANoOp()

	/**
	 * An action absent from the stored matrix entirely (installed before
	 * the action existed) is seeded with the baseline value.
	 *
	 * @return void
	 */
	public function testMissingEntryIsSeededWithTheBaseline(): void {
		$this->appConfig->method('getValueInt')->willReturn(0);
		$this->actionAuth->method('getMatrix')->willReturn([]);

		$written = null;
		$this->actionAuth
			->method('setMatrix')
			->willReturnCallback(
				function (array $matrix) use (&$written) {
					$written = $matrix;
				}
			);

		$this->step->run($this->output);

		$this->assertArrayHasKey('dashboard.list', $written);
		$this->assertContains(
			ActionAuthService::GROUP_ALL_USERS,
			$written['dashboard.list']
		);
	}//end testMissingEntryIsSeededWithTheBaseline()
	/**
	 * REQ-ROLE-006: an instance that already applied baseline v1 receives
	 * `admin.get-my-role` from v2, so `GET /api/me/role` stops answering 403
	 * to every non-admin — the only users it exists for.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV1GainsTheOwnRoleLookup(): void {
		$this->appConfig->method('getValueInt')->willReturn(1);
		$this->actionAuth->method('getMatrix')->willReturn([
			'admin.get-my-role' => ['admin'],
		]);

		$written = null;
		$this->actionAuth
			->expects($this->once())
			->method('setMatrix')
			->willReturnCallback(
				function (array $matrix) use (&$written) {
					$written = $matrix;
				}
			);

		$this->step->run($this->output);

		$this->assertIsArray($written, 'v2 must rewrite the matrix for an instance at v1');
		$this->assertArrayHasKey('admin.get-my-role', $written);
		$this->assertContains(
			ActionAuthService::GROUP_ALL_USERS,
			$written['admin.get-my-role'],
			'the own-role lookup must be open to every signed-in user after v2'
		);
	}//end testAnInstanceAtV1GainsTheOwnRoleLookup()

	/**
	 * An instance at v1 is NOT re-broadened wholesale. An action an admin has
	 * since set back to admin-only looks exactly like the pristine default;
	 * re-applying the whole baseline would overrule that decision, so v2
	 * touches only what it added.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV1KeepsAnAdminsLaterRestriction(): void {
		$this->appConfig->method('getValueInt')->willReturn(1);
		$this->actionAuth->method('getMatrix')->willReturn([
			'dashboard.create' => ['admin'],
			'admin.get-my-role' => ['admin'],
		]);

		$written = null;
		$this->actionAuth->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertSame(
			['admin'],
			$written['dashboard.create'],
			'an admin-only restriction made after v1 must survive the v2 upgrade'
		);
	}//end testAnInstanceAtV1KeepsAnAdminsLaterRestriction()

	/**
	 * An instance at v2 gains the owner's own versions, metadata writes and
	 * rule reads from v3, and nothing else: an action an admin narrowed is kept.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV2GainsTheOwnerActions(): void {
		$this->appConfig->method('getValueInt')->willReturn(2);
		$this->actionAuth->method('getMatrix')->willReturn([
			'dashboard.create' => ['admin'],
			'dashboard-version.list-versions' => ['admin'],
			'dashboard-metadata.set-metadata' => ['admin'],
			'rule.get-rules' => ['admin', 'editors'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$opened = [
			'dashboard-version.list-versions',
			'dashboard-version.fetch-version',
			'dashboard-version.create-version',
			'dashboard-version.restore-version',
			'dashboard-metadata.set-metadata',
		];
		foreach ($opened as $action) {
			$this->assertContains(
				needle: ActionAuthService::GROUP_ALL_USERS,
				haystack: $written[$action],
				message: $action . ' must be open to the owner after v3'
			);
		}

		$this->assertSame(expected: ['admin', 'editors'], actual: $written['rule.get-rules'], message: 'an entry an admin changed is kept');
		$this->assertSame(expected: ['admin'], actual: $written['dashboard.create'], message: 'v3 adds only its own actions');
	}//end testAnInstanceAtV2GainsTheOwnerActions()

	/**
	 * An instance at v3 gains the owner's own translation writes from v4, and
	 * nothing else: an action an admin narrowed is kept.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV3GainsTheOwnersTranslationWrites(): void {
		$this->appConfig->method('getValueInt')->willReturn(3);
		$this->actionAuth->method('getMatrix')->willReturn([
			'dashboard.create' => ['admin'],
			'dashboard-translation.create' => ['admin'],
			'dashboard-translation.set-primary' => ['admin', 'editors'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$opened = [
			'dashboard-translation.create',
			'dashboard-translation.update',
			'dashboard-translation.destroy',
		];
		foreach ($opened as $action) {
			$this->assertContains(
				needle: ActionAuthService::GROUP_ALL_USERS,
				haystack: $written[$action],
				message: $action . ' must be open to the owner after v4'
			);
		}

		$this->assertSame(
			expected: ['admin', 'editors'],
			actual: $written['dashboard-translation.set-primary'],
			message: 'an entry an admin changed is kept'
		);
		$this->assertSame(expected: ['admin'], actual: $written['dashboard.create'], message: 'v4 adds only its own actions');
	}//end testAnInstanceAtV3GainsTheOwnersTranslationWrites()

	/**
	 * An instance at v4 lets the owner add visibility rules from v5, and an
	 * entry an admin changed is kept.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV4LetsTheOwnerAddRules(): void {
		$this->appConfig->method('getValueInt')->willReturn(4);
		$this->actionAuth->method('getMatrix')->willReturn([
			'rule.add-rule' => ['admin'],
			'tile.create' => ['admin'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertContains(needle: ActionAuthService::GROUP_ALL_USERS, haystack: $written['rule.add-rule']);
		$this->assertSame(expected: ['admin'], actual: $written['tile.create'], message: 'later revisions add only their own actions');
	}//end testAnInstanceAtV4LetsTheOwnerAddRules()

	/**
	 * An instance at v5 lets the owner publish, unpublish and schedule from
	 * v6, and an entry an admin changed is kept.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV5LetsTheOwnerPublish(): void {
		$this->appConfig->method('getValueInt')->willReturn(5);
		$this->actionAuth->method('getMatrix')->willReturn([
			'dashboard.publish' => ['admin'],
			'dashboard.unpublish' => ['admin'],
			'dashboard.schedule' => ['admin', 'redactie'],
			'dashboard-lock.force-release' => ['admin'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertContains(needle: ActionAuthService::GROUP_ALL_USERS, haystack: $written['dashboard.publish']);
		$this->assertContains(needle: ActionAuthService::GROUP_ALL_USERS, haystack: $written['dashboard.unpublish']);
		$this->assertSame(expected: ['admin', 'redactie'], actual: $written['dashboard.schedule'], message: 'an entry an admin changed is kept');
		$this->assertSame(expected: ['admin'], actual: $written['dashboard-lock.force-release'], message: 'v6 adds only its own actions');
	}//end testAnInstanceAtV5LetsTheOwnerPublish()

	/**
	 * An instance at v6 lets the owner change and remove rules from v7, and
	 * an entry an admin changed is kept.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV6LetsTheOwnerChangeAndRemoveRules(): void {
		$this->appConfig->method('getValueInt')->willReturn(6);
		$this->actionAuth->method('getMatrix')->willReturn([
			'rule.update-rule' => ['admin'],
			'rule.delete-rule' => ['admin', 'redactie'],
			'tile.create' => ['admin'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertContains(needle: ActionAuthService::GROUP_ALL_USERS, haystack: $written['rule.update-rule']);
		$this->assertSame(expected: ['admin', 'redactie'], actual: $written['rule.delete-rule'], message: 'an entry an admin changed is kept');
		$this->assertSame(expected: ['admin'], actual: $written['tile.create'], message: 'v7 adds only its own actions');
	}//end testAnInstanceAtV6LetsTheOwnerChangeAndRemoveRules()

	/**
	 * An instance at v7 lets every user read the organisation menu
	 * from v8; writing it stays admin-only.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV7LetsUsersReadTheOrganisationMenu(): void {
		$this->appConfig->method('getValueInt')->willReturn(7);
		$this->actionAuth->method('getMatrix')->willReturn([
			'admin-org-navigation.get-org-navigation' => ['admin'],
			'tile.create' => ['admin'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertContains(needle: ActionAuthService::GROUP_ALL_USERS, haystack: $written['admin-org-navigation.get-org-navigation']);
		$this->assertSame(expected: ['admin'], actual: $written['tile.create'], message: 'v8 adds only its own actions');
	}//end testAnInstanceAtV7LetsUsersReadTheOrganisationMenu()

	/**
	 * An instance at v8 lets every user list people from v9 (REQ-PPL-015);
	 * an entry an admin changed is kept.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV8LetsUsersListPeople(): void {
		$this->appConfig->method('getValueInt')->willReturn(8);
		$this->actionAuth->method('getMatrix')->willReturn([
			'people-widget.get-users' => ['admin'],
			'tile.create' => ['admin'],
		]);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertContains(needle: ActionAuthService::GROUP_ALL_USERS, haystack: $written['people-widget.get-users']);
		$this->assertSame(expected: ['admin'], actual: $written['tile.create'], message: 'v9 adds only its own action');
	}//end testAnInstanceAtV8LetsUsersListPeople()

	/**
	 * An instance at v8 whose admin narrowed people listing to a group keeps it.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV8KeepsANarrowedPeopleListing(): void {
		$this->appConfig->method('getValueInt')->willReturn(8);
		$this->actionAuth->method('getMatrix')->willReturn([
			'people-widget.get-users' => ['admin', 'hr'],
		]);

		$written = null;
		$this->actionAuth->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$this->assertSame(expected: ['admin', 'hr'], actual: $written['people-widget.get-users']);
	}//end testAnInstanceAtV8KeepsANarrowedPeopleListing()

	/**
	 * An instance at v9 whose stored matrix predates the newer seed entries
	 * gains exactly the missing ones, with the groups a fresh install gets,
	 * and every stored entry stays as it was.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV9GainsExactlyTheMissingSeedEntries(): void {
		$stored = [
			'dashboard.list' => ['admin', ActionAuthService::GROUP_ALL_USERS],
			'dashboard.create' => ['admin'],
			'tile.create' => ['admin'],
			'custom.kept' => ['admin', 'editors'],
		];
		$this->appConfig->method('getValueInt')->willReturn(9);
		$this->actionAuth->method('getMatrix')->willReturn($stored);

		$written = null;
		$this->actionAuth->expects($this->once())->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		$seed     = $this->seedActions();
		$expected = $stored;
		foreach ($this->fillKeys() as $action) {
			$expected[$action] = $seed[$action];
		}

		$this->assertSame(expected: $expected, actual: $written);
		$this->assertSame(
			expected: ['admin', ActionAuthService::GROUP_ALL_USERS],
			actual: $written['dashboard-presence.join'],
			message: 'entering edit mode must be open to every user after v10'
		);
		$this->assertSame(expected: ['admin'], actual: $written['catalogue.manage'], message: 'an admin-only seed entry is added admin-only');
	}//end testAnInstanceAtV9GainsExactlyTheMissingSeedEntries()

	/**
	 * v10 never changes an entry that exists, whatever it holds: a narrowed
	 * or customised entry for a v10 action is kept as stored.
	 *
	 * @return void
	 */
	public function testAnInstanceAtV9KeepsItsCustomisedEntries(): void {
		$stored = [
			'dashboard-presence.join' => ['admin', 'editors'],
			'announcement.read' => ['admin'],
			'scheduled-exports.run' => [],
		];
		$this->appConfig->method('getValueInt')->willReturn(9);
		$this->actionAuth->method('getMatrix')->willReturn($stored);

		$written = null;
		$this->actionAuth->method('setMatrix')->willReturnCallback(
			function (array $matrix) use (&$written) {
				$written = $matrix;
			}
		);

		$this->step->run($this->output);

		foreach ($stored as $action => $groups) {
			$this->assertSame(expected: $groups, actual: $written[$action], message: $action . ' must keep its stored groups');
		}

		$this->assertCount(expectedCount: count($this->fillKeys()), haystack: $written, message: 'nothing is removed and nothing outside v10 is added');
	}//end testAnInstanceAtV9KeepsItsCustomisedEntries()

	/**
	 * Running the step twice adds the missing entries once; the second run
	 * neither writes the matrix nor changes it.
	 *
	 * @return void
	 */
	public function testRunningTwiceIsIdempotent(): void {
		$matrix  = ['dashboard.list' => ['admin', ActionAuthService::GROUP_ALL_USERS]];
		$version = 9;
		$writes  = 0;

		$auth = $this->createMock(originalClassName: ActionAuthService::class);
		$auth->method('getMatrix')->willReturnCallback(
			function () use (&$matrix): array {
				return $matrix;
			}
		);
		$auth->method('setMatrix')->willReturnCallback(
			function (array $written) use (&$matrix, &$writes): void {
				$matrix = $written;
				$writes++;
			}
		);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(
			function () use (&$version): int {
				return $version;
			}
		);
		$config->method('setValueInt')->willReturnCallback(
			function (string $app, string $key, int $value) use (&$version): bool {
				$version = $value;
				return true;
			}
		);
		$step = new ApplyActionBaseline(
			actionAuth: $auth,
			appConfig: $config,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		$step->run($this->output);
		$afterFirst = $matrix;
		$step->run($this->output);

		$this->assertSame(expected: 1, actual: $writes);
		$this->assertSame(expected: 10, actual: $version);
		$this->assertSame(expected: $afterFirst, actual: $matrix);
		$this->assertCount(expectedCount: 1 + count($this->fillKeys()), haystack: $matrix);
	}//end testRunningTwiceIsIdempotent()

	/**
	 * The action keys the v10 fill adds where they are missing.
	 *
	 * @return string[]
	 */
	private function fillKeys(): array {
		return (new \ReflectionClassConstant(ApplyActionBaseline::class, 'REVISION_FILLS'))->getValue()[10];
	}//end fillKeys()

	/**
	 * The shipped seed's `actions` map.
	 *
	 * @return array<string, string[]>
	 */
	private function seedActions(): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/actions.seed.json');
		return json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR)['actions'];
	}//end seedActions()
}//end class
