<?php

/**
 * McpMetadataToolsTest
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Exception\InvalidMetadataFieldException;
use OCA\LaunchPad\Mcp\McpArgumentValidator;
use OCA\LaunchPad\Mcp\McpDashboardGate;
use OCA\LaunchPad\Mcp\McpMetadataTools;
use OCA\LaunchPad\Service\MetadataService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The metadata tools read and write a dashboard's metadata behind the action,
 * view and edit checks, and turn an invalid field into a refusal.
 */
#[CoversClass(McpMetadataTools::class)]
#[UsesClass(McpArgumentValidator::class)]
#[UsesClass(Dashboard::class)]
class McpMetadataToolsTest extends TestCase {

	private const UUID = '0b1e8a52-6c1f-4c3a-9d55-1a2b3c4d5e6f';

	/**
	 * @var McpDashboardGate&MockObject
	 */
	private McpDashboardGate $gate;

	/**
	 * @var DashboardMapper&MockObject
	 */
	private DashboardMapper $dashboards;

	/**
	 * @var MetadataService&MockObject
	 */
	private MetadataService $metadata;

	/**
	 * Build the doubles; the dashboard exists and the gate allows everything.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gate       = $this->createMock(type: McpDashboardGate::class);
		$this->dashboards = $this->createMock(type: DashboardMapper::class);
		$this->metadata   = $this->createMock(type: MetadataService::class);

		$dashboard = new Dashboard();
		$dashboard->setId(9);
		$dashboard->setUuid(self::UUID);
		$this->dashboards->method('findByUuid')->willReturnCallback(
			callback: static fn (string $uuid): Dashboard => match ($uuid) {
				self::UUID => $dashboard,
				default => throw new DoesNotExistException('none'),
			}
		);
	}//end setUp()

	/**
	 * The tools over the doubles and the real argument validator.
	 *
	 * @return McpMetadataTools
	 */
	private function tools(): McpMetadataTools {
		return new McpMetadataTools(
			gate: $this->gate,
			validator: new McpArgumentValidator(),
			dashboards: $this->dashboards,
			metadata: $this->metadata
		);
	}//end tools()

	/**
	 * A refusal as the gate and validator build it.
	 *
	 * @param string $code The error code.
	 *
	 * @return array<string, mixed>
	 */
	private static function refusal(string $code): array {
		return McpArgumentValidator::error(code: $code, message: $code);
	}//end refusal()

	/**
	 * A permitted read returns the dashboard's metadata, after asking for the get action and the view right.
	 *
	 * @return void
	 */
	public function testGetReturnsTheMetadataOfAViewableDashboard(): void {
		$asked = [];
		$this->gate->method('requireAction')->willReturnCallback(
			callback: function (string $action) use (&$asked): ?array {
				$asked[] = $action;
				return null;
			}
		);
		$this->gate->expects($this->once())->method('requireView')->with(9)->willReturn(null);
		$this->metadata->expects($this->once())->method('getMetadataForDashboard')->with(self::UUID)->willReturn(['owner' => 'ops']);

		$result = $this->tools()->getDashboardMetadata(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: ['metadata' => ['owner' => 'ops']], actual: $result);
		$this->assertSame(expected: ['dashboard-metadata.get-metadata'], actual: $asked);
	}//end testGetReturnsTheMetadataOfAViewableDashboard()

	/**
	 * A uuid that is not a uuid is refused before the gate or the store is asked.
	 *
	 * @return void
	 */
	public function testGetRefusesABadUuidFirst(): void {
		$this->gate->expects($this->never())->method('requireAction');
		$this->metadata->expects($this->never())->method('getMetadataForDashboard');

		$result = $this->tools()->getDashboardMetadata(args: ['dashboardUuid' => 'not-a-uuid']);

		$this->assertSame(expected: 'invalid_arguments', actual: $result['error']);
		$this->assertTrue(condition: $result['isError']);
	}//end testGetRefusesABadUuidFirst()

	/**
	 * A caller who may not use the action, or may not view the dashboard, gets the gate's refusal and no data.
	 *
	 * @return void
	 */
	public function testGetStopsAtTheGatesRefusals(): void {
		$this->metadata->expects($this->never())->method('getMetadataForDashboard');

		$this->gate->method('requireAction')->willReturn(self::refusal(code: 'forbidden'));
		$this->assertSame(
			expected: self::refusal(code: 'forbidden'),
			actual: $this->tools()->getDashboardMetadata(args: ['dashboardUuid' => self::UUID])
		);
	}//end testGetStopsAtTheGatesRefusals()

	/**
	 * A dashboard the caller cannot view is refused without reading its metadata.
	 *
	 * @return void
	 */
	public function testGetRefusesADashboardTheCallerCannotView(): void {
		$this->gate->method('requireAction')->willReturn(null);
		$this->gate->method('requireView')->willReturn(self::refusal(code: 'forbidden'));
		$this->metadata->expects($this->never())->method('getMetadataForDashboard');

		$result = $this->tools()->getDashboardMetadata(args: ['dashboardUuid' => self::UUID]);

		$this->assertSame(expected: self::refusal(code: 'forbidden'), actual: $result);
	}//end testGetRefusesADashboardTheCallerCannotView()

	/**
	 * An unknown dashboard answers not_found.
	 *
	 * @return void
	 */
	public function testGetAnswersNotFoundForAnUnknownDashboard(): void {
		$this->gate->method('requireAction')->willReturn(null);

		$result = $this->tools()->getDashboardMetadata(args: ['dashboardUuid' => '11111111-2222-4333-8444-555555555555']);

		$this->assertSame(expected: 'not_found', actual: $result['error']);
	}//end testGetAnswersNotFoundForAnUnknownDashboard()

	/**
	 * A permitted write stores the values and returns what the service returns.
	 *
	 * @return void
	 */
	public function testSetWritesTheValuesOfAnEditableDashboard(): void {
		$asked = [];
		$this->gate->method('requireAction')->willReturnCallback(
			callback: function (string $action) use (&$asked): ?array {
				$asked[] = $action;
				return null;
			}
		);
		$this->gate->expects($this->once())->method('requireMetadataEdit')->with(9)->willReturn(null);
		$this->metadata->expects($this->once())->method('setMetadataForDashboard')
			->with(self::UUID, ['owner' => 'ops'])->willReturn(['owner' => 'ops', 'tier' => '1']);

		$result = $this->tools()->setDashboardMetadata(args: ['dashboardUuid' => self::UUID, 'metadata' => ['owner' => 'ops']]);

		$this->assertSame(expected: ['metadata' => ['owner' => 'ops', 'tier' => '1']], actual: $result);
		$this->assertSame(expected: ['dashboard-metadata.set-metadata'], actual: $asked);
	}//end testSetWritesTheValuesOfAnEditableDashboard()

	/**
	 * Metadata that is not an object is refused before anything is written.
	 *
	 * @return void
	 */
	public function testSetRefusesMetadataThatIsNotAnObject(): void {
		$this->gate->method('requireAction')->willReturn(null);
		$this->metadata->expects($this->never())->method('setMetadataForDashboard');

		$result = $this->tools()->setDashboardMetadata(args: ['dashboardUuid' => self::UUID, 'metadata' => 'owner=ops']);

		$this->assertSame(expected: 'invalid_arguments', actual: $result['error']);
		$this->assertSame(expected: 'Argument metadata must be an object of field keys to values.', actual: $result['message']);
	}//end testSetRefusesMetadataThatIsNotAnObject()

	/**
	 * A caller without the edit right is refused and nothing is written.
	 *
	 * @return void
	 */
	public function testSetRefusesACallerWhoCannotEdit(): void {
		$this->gate->method('requireAction')->willReturn(null);
		$this->gate->method('requireMetadataEdit')->willReturn(self::refusal(code: 'forbidden'));
		$this->metadata->expects($this->never())->method('setMetadataForDashboard');

		$result = $this->tools()->setDashboardMetadata(args: ['dashboardUuid' => self::UUID, 'metadata' => ['owner' => 'ops']]);

		$this->assertSame(expected: self::refusal(code: 'forbidden'), actual: $result);
	}//end testSetRefusesACallerWhoCannotEdit()

	/**
	 * An invalid field comes back as an invalid_arguments refusal carrying the service's message.
	 *
	 * @return void
	 */
	public function testSetTurnsAnInvalidFieldIntoARefusal(): void {
		$this->gate->method('requireAction')->willReturn(null);
		$this->gate->method('requireMetadataEdit')->willReturn(null);
		$this->metadata->method('setMetadataForDashboard')->willThrowException(new InvalidMetadataFieldException('Unknown field "colour".'));

		$result = $this->tools()->setDashboardMetadata(args: ['dashboardUuid' => self::UUID, 'metadata' => ['colour' => 'red']]);

		$this->assertTrue(condition: $result['isError']);
		$this->assertSame(expected: 'invalid_arguments', actual: $result['error']);
		$this->assertSame(expected: 'Unknown field "colour".', actual: $result['message']);
	}//end testSetTurnsAnInvalidFieldIntoARefusal()
}//end class
