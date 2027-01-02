<?php

/**
 * Import isolation: a dashboard that fails to save does not take the others with it.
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
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-011-atomic-import-transactions-and-memory-efficiency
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
use RuntimeException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * The REQ-EXIM-011 scenario of a batch in which one dashboard cannot be saved.
 */
class ImportServiceBatchIsolationTest extends TestCase {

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
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private $db;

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
		$this->db = $this->createMock(type: IDBConnection::class);
		$this->service = new ImportService(dashboardMapper: $this->dashboardMapper, writer: new ImportedDashboardWriter(dashboardMapper: $this->dashboardMapper, placementMapper: $this->placementMapper, db: $this->db, logger: new NullLogger()));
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
	 * Scenario "Partial import on multi-dashboard failure": ten dashboards, the
	 * fifth fails while its widgets are saved; the other nine arrive, each in its
	 * own transaction, and the fifth is rolled back and reported.
	 *
	 * @return void
	 */
	public function testOneFailingDashboardOfTenDoesNotStopTheOthers(): void {
		$this->dashboardMapper->method('findByUuid')
			->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$this->dashboardMapper->method('insert')->willReturnCallback(
			static fn (Dashboard $entity): Dashboard => $entity
		);
		$this->placementMapper->expects($this->once())->method('insert')
			->willThrowException(exception: new RuntimeException(message: 'corrupt widget'));
		$this->db->expects($this->exactly(count: 10))->method('beginTransaction');
		$this->db->expects($this->exactly(count: 9))->method('commit');
		$this->db->expects($this->once())->method('rollBack');

		$result = $this->service->import(
			zipPath: $this->makeZip(),
			preserveUuids: false,
			currentUserId: 'admin'
		);

		$this->assertSame(expected: 9, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: 1, actual: $result['skippedDashboardCount']);
		$this->assertCount(expectedCount: 1, haystack: $result['errors']);
		$this->assertSame(expected: 'uuid-5', actual: $result['errors'][0]['uuid']);
		$this->assertSame(
			expected: 'Failed to import dashboard: corrupt widget',
			actual: $result['errors'][0]['message']
		);
	}

	/**
	 * A site archive of ten dashboards; the fifth has one widget, the rest none.
	 *
	 * @return string The path of the archive.
	 */
	private function makeZip(): string {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-batch-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		$zip->addFromString(name: 'manifest.json', content: (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'site']));
		for ($number = 1; $number <= 10; $number++) {
			$widgets = [];
			if ($number === 5) {
				$widgets[] = ['widgetType' => 'link-button', 'gridX' => 0, 'gridY' => 0];
			}

			$zip->addFromString(
				name: 'dashboards/uuid-' . $number . '.json',
				content: (string)json_encode(value: ['uuid' => 'uuid-' . $number, 'name' => 'Dashboard ' . $number, 'widgets' => $widgets])
			);
		}

		$zip->close();

		return $path;
	}
}
