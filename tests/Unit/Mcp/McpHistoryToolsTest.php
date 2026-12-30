<?php

/**
 * McpHistoryToolsTest
 *
 * @category  Test
 * @package   Unit\Mcp
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Mcp;

use Exception;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardVersion;
use OCA\LaunchPad\Mcp\McpArgumentValidator;
use OCA\LaunchPad\Mcp\McpDashboardGate;
use OCA\LaunchPad\Mcp\McpHistoryTools;
use OCA\LaunchPad\Service\DashboardVersionService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The version history tools list, snapshot and restore a dashboard's versions as
 * the caller, behind the uuid check and the action check.
 */
#[CoversClass(McpHistoryTools::class)]
#[UsesClass(McpArgumentValidator::class)]
#[UsesClass(Dashboard::class)]
class McpHistoryToolsTest extends TestCase {

	private const UUID = '0b1e8a52-6c1f-4c3a-9d55-1a2b3c4d5e6f';

	/**
	 * @var McpDashboardGate&MockObject
	 */
	private McpDashboardGate $gate;

	/**
	 * @var DashboardVersionService&MockObject
	 */
	private DashboardVersionService $versions;

	/**
	 * The dashboard the mapper finds.
	 *
	 * @var Dashboard
	 */
	private Dashboard $dashboard;

	/**
	 * The actions the gate was asked for.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * Build the doubles; the gate allows every action and the caller is alice.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gate = $this->createMock(type: McpDashboardGate::class);
		$this->gate->method('currentUserId')->willReturn('alice');
		$this->gate->method('requireAction')->willReturnCallback(
			callback: function (string $action): ?array {
				$this->asked[] = $action;
				return null;
			}
		);
		$this->versions  = $this->createMock(type: DashboardVersionService::class);
		$this->dashboard = new Dashboard();
		$this->dashboard->setId(9);
		$this->dashboard->setUuid(self::UUID);
	}//end setUp()

	/**
	 * The tools over the doubles; the mapper finds the dashboard by its uuid only.
	 *
	 * @return McpHistoryTools
	 */
	private function tools(): McpHistoryTools {
		$mapper = $this->createStub(type: DashboardMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(
			callback: fn (string $uuid): Dashboard => match ($uuid) {
				self::UUID => $this->dashboard,
				default => throw new DoesNotExistException('none'),
			}
		);

		return new McpHistoryTools(
			gate: $this->gate,
			validator: new McpArgumentValidator(),
			dashboards: $mapper,
			versions: $this->versions
		);
	}//end tools()

	/**
	 * A version double that serialises to this array.
	 *
	 * @param array<string, mixed> $data What it serialises to.
	 *
	 * @return DashboardVersion
	 */
	private function version(array $data): DashboardVersion {
		$version = $this->createStub(type: DashboardVersion::class);
		$version->method('jsonSerialize')->willReturn($data);

		return $version;
	}//end version()

	/**
	 * Listing asks the list action and returns the versions of the found dashboard for the caller.
	 *
	 * @return void
	 */
	public function testListVersionsReturnsTheServiceListForTheCaller(): void {
		$this->versions->expects($this->once())->method('listVersions')->with($this->dashboard, 'alice')->willReturn(['versions' => [1, 2]]);

		$result = $this->tools()->listVersions(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: ['versions' => [1, 2]], actual: $result);
		$this->assertSame(expected: ['dashboard-version.list-versions'], actual: $this->asked);
	}//end testListVersionsReturnsTheServiceListForTheCaller()

	/**
	 * A bad uuid is refused before the action check, and an unknown dashboard answers not_found.
	 *
	 * @return void
	 */
	public function testListVersionsRefusesABadUuidAndAnUnknownDashboard(): void {
		$this->versions->expects($this->never())->method('listVersions');

		$bad     = $this->tools()->listVersions(args: ['dashboardUuid' => 'nope']);
		$unknown = $this->tools()->listVersions(args: ['dashboardUuid' => '11111111-2222-4333-8444-555555555555']);

		$this->assertSame(expected: 'Argument dashboardUuid must be a UUID.', actual: $bad['message']);
		$this->assertSame(expected: 'not_found', actual: $unknown['error']);
		$this->assertSame(expected: ['dashboard-version.list-versions'], actual: $this->asked);
	}//end testListVersionsRefusesABadUuidAndAnUnknownDashboard()

	/**
	 * A caller who is not the owner or an administrator is told so as a forbidden refusal.
	 *
	 * @return void
	 */
	public function testListVersionsMapsTheOwnerCheckToForbidden(): void {
		$this->versions->method('listVersions')->willThrowException(new Exception(DashboardVersionService::ERR_FORBIDDEN_NOT_OWNER_OR_ADMIN));

		$result = $this->tools()->listVersions(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(
			expected: ['isError' => true, 'error' => 'forbidden', 'message' => 'Only the owner or an administrator may do this.'],
			actual: $result
		);
	}//end testListVersionsMapsTheOwnerCheckToForbidden()

	/**
	 * Any other failure of the service is reported as a generic failed refusal without its message.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsReportedWithoutItsMessage(): void {
		$this->versions->method('listVersions')->willThrowException(new Exception('SQLSTATE secret'));

		$result = $this->tools()->listVersions(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: ['isError' => true, 'error' => 'failed', 'message' => 'The operation failed.'], actual: $result);
	}//end testAnUnexpectedFailureIsReportedWithoutItsMessage()

	/**
	 * A snapshot passes the note through and returns the new version serialised.
	 *
	 * @return void
	 */
	public function testCreateVersionPassesTheNote(): void {
		$this->versions->expects($this->once())->method('createExplicitSnapshot')->with($this->dashboard, 'alice', 'before the move')
			->willReturn($this->version(data: ['versionNumber' => 3]));

		$result = $this->tools()->createDashboardVersion(args: ['dashboardUuid' => self::UUID, 'note' => 'before the move']);

		$this->assertSame(expected: ['version' => ['versionNumber' => 3]], actual: $result);
		$this->assertSame(expected: ['dashboard-version.create-version'], actual: $this->asked);
	}//end testCreateVersionPassesTheNote()

	/**
	 * The note is optional, and a note that is empty or too long is refused before the action check.
	 *
	 * @return void
	 */
	public function testCreateVersionChecksTheNote(): void {
		$this->versions->expects($this->once())->method('createExplicitSnapshot')->with($this->dashboard, 'alice', null)
			->willReturn($this->version(data: ['versionNumber' => 4]));

		$withoutNote = $this->tools()->createDashboardVersion(args: ['dashboardUuid' => self::UUID]);
		$empty       = $this->tools()->createDashboardVersion(args: ['dashboardUuid' => self::UUID, 'note' => '']);
		$tooLong     = $this->tools()->createDashboardVersion(args: ['dashboardUuid' => self::UUID, 'note' => str_repeat('n', 501)]);

		$this->assertSame(expected: ['version' => ['versionNumber' => 4]], actual: $withoutNote);
		$this->assertSame(expected: 'invalid_arguments', actual: $empty['error']);
		$this->assertSame(expected: 'invalid_arguments', actual: $tooLong['error']);
		$this->assertSame(expected: ['dashboard-version.create-version'], actual: $this->asked);
	}//end testCreateVersionChecksTheNote()

	/**
	 * A restore needs a positive version number, restores as the caller and returns the version and its snapshot.
	 *
	 * @return void
	 */
	public function testRestoreVersionReturnsTheVersionAndTheSnapshot(): void {
		$this->versions->expects($this->once())->method('restoreVersion')->with($this->dashboard, 2, 'alice')
			->willReturn(['version' => $this->version(data: ['versionNumber' => 5]), 'snapshot' => ['widgets' => []]]);

		$refused = $this->tools()->restoreDashboardVersion(args: ['dashboardUuid' => self::UUID, 'versionNumber' => 0]);
		$result  = $this->tools()->restoreDashboardVersion(args: ['dashboardUuid' => self::UUID, 'versionNumber' => 2]);

		$this->assertSame(expected: 'Argument versionNumber must be a positive integer.', actual: $refused['message']);
		$this->assertSame(expected: ['version' => ['versionNumber' => 5], 'snapshot' => ['widgets' => []]], actual: $result);
		$this->assertSame(expected: ['dashboard-version.restore-version'], actual: $this->asked);
	}//end testRestoreVersionReturnsTheVersionAndTheSnapshot()
}//end class
