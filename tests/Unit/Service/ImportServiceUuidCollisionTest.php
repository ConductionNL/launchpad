<?php

/**
 * Import collisions: kept UUIDs that already exist stop the whole import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-005-uuid-collision-handling-on-import
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCA\LaunchPad\Db\Dashboard;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * The REQ-EXIM-005 scenarios that refuse a batch whose kept UUIDs collide.
 */
class ImportServiceUuidCollisionTest extends TestCase {

	/**
	 * The dashboard mapper.
	 *
	 * @var DashboardMapper&MockObject
	 */
	private $dashboardMapper;

	/**
	 * The placement mapper.
	 *
	 * @var WidgetPlacementMapper&MockObject
	 */
	private $placementMapper;

	/**
	 * The service under test.
	 *
	 * @var ImportService
	 */
	private ImportService $service;

	/**
	 * The temporary files to remove after each test.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dashboardMapper = $this->createMock(type: DashboardMapper::class);
		$this->placementMapper = $this->createMock(type: WidgetPlacementMapper::class);
		$this->service = new ImportService(dashboardMapper: $this->dashboardMapper, writer: new ImportedDashboardWriter(dashboardMapper: $this->dashboardMapper, placementMapper: $this->placementMapper, db: $this->createMock(type: IDBConnection::class), logger: new NullLogger()));
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink(filename: $file);
		}

		parent::tearDown();
	}

	/**
	 * Scenario "Multiple UUID collisions reported together": five dashboards, three
	 * of them existing, so all three are listed and none of the five is imported.
	 *
	 * @return void
	 */
	public function testEveryCollisionIsListedAndNothingIsImported(): void {
		$existing = ['uuid-1', 'uuid-3', 'uuid-5'];
		$this->dashboardMapper->method('findByUuid')->willReturnCallback(
			function (string $uuid) use ($existing): Dashboard {
				if (in_array(needle: $uuid, haystack: $existing, strict: true) === true) {
					return new Dashboard();
				}

				throw new DoesNotExistException(msg: 'no');
			}
		);
		$this->dashboardMapper->expects($this->never())->method('insert');
		$this->placementMapper->expects($this->never())->method('insert');

		$result = $this->service->import(
			zipPath: $this->makeZip(uuids: ['uuid-1', 'uuid-2', 'uuid-3', 'uuid-4', 'uuid-5']),
			preserveUuids: true,
			currentUserId: 'admin'
		);

		$this->assertSame(expected: ImportService::ERR_UUID_COLLISION, actual: $result['status']);
		$this->assertSame(expected: 0, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: 0, actual: $result['skippedDashboardCount']);
		$this->assertCount(expectedCount: 3, haystack: $result['errors']);
		$listed = array_map(callback: static fn (array $error): string => $error['dashboard'], array: $result['errors']);
		sort(array: $listed);
		$this->assertSame(expected: $existing, actual: $listed);
	}

	/**
	 * Scenario "Preserve UUIDs with collision detection": the error is the one the
	 * admin reads, with the uuid and the advice to assign new ones.
	 *
	 * @return void
	 */
	public function testACollisionNamesTheDashboardAndTheWayOut(): void {
		$this->dashboardMapper->method('findByUuid')->willReturn(new Dashboard());
		$this->dashboardMapper->expects($this->never())->method('insert');

		$result = $this->service->import(
			zipPath: $this->makeZip(uuids: ['abc-123']),
			preserveUuids: true,
			currentUserId: 'admin'
		);

		$this->assertSame(expected: 0, actual: $result['importedDashboardCount']);
		$this->assertSame(
			expected: [
				[
					'type' => 'uuidCollision',
					'dashboard' => 'abc-123',
					'message' => 'Dashboard with UUID abc-123 already exists. Use preserveUuids=false to assign new UUIDs.',
				],
			],
			actual: $result['errors']
		);
	}

	/**
	 * A ZIP of empty dashboards with the given uuids.
	 *
	 * @param list<string> $uuids The dashboards' uuids.
	 *
	 * @return string The path of the archive.
	 */
	private function makeZip(array $uuids): string {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-collision-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		$zip->addFromString(name: 'manifest.json', content: (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'site']));
		foreach ($uuids as $uuid) {
			$zip->addFromString(
				name: 'dashboards/' . $uuid . '.json',
				content: (string)json_encode(value: ['uuid' => $uuid, 'name' => 'Dashboard ' . $uuid, 'widgets' => []])
			);
		}

		$zip->close();

		return $path;
	}
}
