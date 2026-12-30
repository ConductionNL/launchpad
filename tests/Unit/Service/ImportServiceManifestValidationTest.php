<?php

/**
 * Import validation: the manifest and the ZIP are checked before anything is written.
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
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-008-manifest-and-zip-validation
 */

declare(strict_types=1);

namespace Unit\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * The REQ-EXIM-008 scenarios that refuse an archive, each with the message the
 * admin reads and with nothing written.
 */
class ImportServiceManifestValidationTest extends TestCase {

	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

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
		$this->service = new ImportService(dashboardMapper: $this->dashboardMapper, writer: new ImportedDashboardWriter(dashboardMapper: $this->dashboardMapper, placementMapper: $this->createMock(type: WidgetPlacementMapper::class), db: $this->createMock(type: IDBConnection::class), logger: new NullLogger()));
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
	 * Scenario "Reject unsupported schema version": nothing is imported.
	 *
	 * @return void
	 */
	public function testAnUnsupportedSchemaVersionImportsNoDashboard(): void {
		$this->dashboardMapper->expects($this->never())->method('insert');
		$zip = $this->makeZip(entries: [
			'manifest.json' => (string)json_encode(value: ['schemaVersion' => 2, 'scope' => 'dashboard']),
			'dashboards/a.json' => (string)json_encode(value: ['uuid' => 'a', 'name' => 'A', 'widgets' => []]),
		]);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Unsupported manifest schema version: 2.');

		$this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');
	}

	/**
	 * Scenario "Version mismatch does not corrupt existing data": an archive
	 * from a newer LaunchPad is refused with advice to upgrade, nothing is written.
	 *
	 * @return void
	 */
	public function testANewerSchemaVersionIsRefusedWithUpgradeAdvice(): void {
		$this->dashboardMapper->expects($this->never())->method('insert');
		$this->dashboardMapper->expects($this->never())->method('update');
		$zip = $this->makeZip(entries: [
			'manifest.json' => (string)json_encode(value: ['schemaVersion' => 2, 'scope' => 'site']),
		]);

		try {
			$this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');
			$this->fail(message: 'a version 2 archive must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(
				expected: 'Unsupported manifest schema version: 2. Only version 1 is supported. Upgrade Launchpad to import archives of version 2.',
				actual: $e->getMessage()
			);
		}
	}

	/**
	 * Scenario "Manifest schema version enforces forward compatibility": version 0
	 * and a non-integer version are broken manifests, refused without upgrade advice.
	 *
	 * @return void
	 */
	public function testAVersionBelowOneOrNotAnIntegerIsRefusedWithoutUpgradeAdvice(): void {
		$this->dashboardMapper->expects($this->never())->method('insert');

		foreach ([0, '2'] as $version) {
			$zip = $this->makeZip(entries: [
				'manifest.json' => (string)json_encode(value: ['schemaVersion' => $version, 'scope' => 'site']),
			]);

			try {
				$this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');
				$this->fail(message: 'schemaVersion ' . json_encode(value: $version) . ' must be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(
					expected: 'Unsupported manifest schema version: ' . $version . '. Only version 1 is supported.',
					actual: $e->getMessage()
				);
			}
		}
	}

	/**
	 * Scenario "Missing manifest.json fails import": the exact message, nothing imported.
	 *
	 * @return void
	 */
	public function testAnArchiveWithoutAManifestImportsNothing(): void {
		$this->dashboardMapper->expects($this->never())->method('insert');
		$zip = $this->makeZip(entries: [
			'dashboards/a.json' => (string)json_encode(value: ['uuid' => 'a', 'name' => 'A', 'widgets' => []]),
		]);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'manifest.json not found in archive');

		$this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');
	}

	/**
	 * Scenario "Reject manifest with invalid JSON".
	 *
	 * @return void
	 */
	public function testAManifestThatIsNotJsonIsRefused(): void {
		$zip = $this->makeZip(entries: ['manifest.json' => '{ not json']);

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'manifest.json is not valid JSON');

		$this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');
	}

	/**
	 * Scenario "Reject ZIP missing required manifest fields": the message lists each one.
	 *
	 * @return void
	 */
	public function testAManifestWithoutRequiredFieldsNamesThem(): void {
		$messageFor = function (array $manifest): string {
			$zip = $this->makeZip(entries: ['manifest.json' => (string)json_encode(value: $manifest)]);
			try {
				$this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');
			} catch (InvalidArgumentException $e) {
				return $e->getMessage();
			}

			return '(no exception)';
		};

		$this->assertSame(
			expected: 'Manifest missing required field(s): schemaVersion',
			actual: $messageFor(['scope' => 'site'])
		);
		$this->assertSame(
			expected: 'Manifest missing required field(s): scope',
			actual: $messageFor(['schemaVersion' => 1])
		);
		$this->assertSame(
			expected: 'Manifest missing required field(s): schemaVersion, scope',
			actual: $messageFor(['other' => true])
		);
	}

	/**
	 * Scenario "ZIP file is not a valid ZIP archive": a text file is refused.
	 *
	 * @return void
	 */
	public function testATextFileIsNotAZipArchive(): void {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-not-a-zip-');
		$this->files[] = $path;
		file_put_contents(filename: $path, data: 'just some text, not an archive');

		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Uploaded file is not a valid ZIP archive');

		$this->service->import(zipPath: $path, preserveUuids: false, currentUserId: 'admin');
	}

	/**
	 * Scenario "Dashboard JSON missing required fields": the dashboard is skipped
	 * and reported under the uuid the archive used, with the field it lacks.
	 *
	 * @return void
	 */
	public function testADashboardWithoutANameIsSkippedUnderTheArchivesUuid(): void {
		$this->dashboardMapper->method('findByUuid')
			->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$this->dashboardMapper->expects($this->never())->method('insert');
		$zip = $this->makeZip(entries: [
			'manifest.json' => (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'dashboard']),
			'dashboards/archive-uuid-1.json' => (string)json_encode(value: ['uuid' => 'archive-uuid-1', 'widgets' => []]),
		]);

		$result = $this->service->import(zipPath: $zip, preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 0, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: 1, actual: $result['skippedDashboardCount']);
		$this->assertSame(
			expected: [
				'type' => ImportService::ERR_INVALID_DASHBOARD,
				'uuid' => 'archive-uuid-1',
				'message' => 'Missing required field: name',
			],
			actual: $result['errors'][0]
		);
	}

	/**
	 * @param array<string, string> $entries File name to content.
	 *
	 * @return string The path of the archive.
	 */
	private function makeZip(array $entries): string {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-validation-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		foreach ($entries as $name => $content) {
			$zip->addFromString(name: $name, content: $content);
		}

		$zip->close();

		return $path;
	}
}
