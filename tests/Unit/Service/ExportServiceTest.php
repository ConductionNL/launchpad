<?php

/**
 * ExportServiceTest
 *
 * Unit tests for {@see \OCA\LaunchPad\Service\ExportService} covering the
 * `dashboard-export-import` capability — REQ-EXIM-001 (manifest + ZIP
 * shape), REQ-EXIM-002 (single-dashboard export), REQ-EXIM-003 (site
 * export with manifest counts).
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

use OCA\LaunchPad\Tests\Support\FunctionShadow;
use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\ExportService;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IGroup;
use OCP\IGroupManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Mirrors constructor.
 */
class ExportServiceTest extends TestCase {

	/** @var DashboardMapper&MockObject */
	private $dashboardMapper;

	/** @var WidgetPlacementMapper&MockObject */
	private $placementMapper;

	/** @var IGroupManager&MockObject */
	private $groupManager;

	private ExportService $service;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dashboardMapper = $this->createMock(DashboardMapper::class);
		$this->placementMapper = $this->createMock(WidgetPlacementMapper::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$this->service = new ExportService(
			dashboardMapper: $this->dashboardMapper,
			placementMapper: $this->placementMapper,
			groupManager: $this->groupManager,
			logger: new NullLogger(),
		);
	}

	/**
	 * REQ-EXIM-001: manifest carries the schema version and metadata.
	 *
	 * @return void
	 */
	public function testManifestStructure(): void {
		$manifest = $this->service->buildManifest(
			scope: 'site',
			dashboardCount: 4,
			currentUserId: 'admin'
		);

		$this->assertSame(expected: 1, actual: $manifest['schemaVersion']);
		$this->assertSame(expected: 'site', actual: $manifest['scope']);
		$this->assertSame(expected: 4, actual: $manifest['dashboardCount']);
		$this->assertSame(expected: 'admin', actual: $manifest['exportedBy']);
		$this->assertMatchesRegularExpression(
			pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/',
			string: (string)$manifest['exportedAt']
		);
		$this->assertContains(needle: 'icons', haystack: $manifest['includedAssets']);
		$this->assertContains(needle: 'widgetUploads', haystack: $manifest['includedAssets']);
		$this->assertContains(needle: 'metadataFields', haystack: $manifest['includedAssets']);
	}

	/**
	 * REQ-EXIM-002: single dashboard serializes with widgets attached.
	 *
	 * @return void
	 */
	public function testSerializeDashboardEmbedsWidgets(): void {
		$dashboard = $this->makeDashboard(
			id: 17,
			uuid: 'aaa-111-222-333-zzz1'
		);

		$placement = new WidgetPlacement();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setWidgetId('hello-widget');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setGridX(1);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$placement->setGridY(2);

		$this->placementMapper
			->expects($this->once())
			->method('findByDashboardId')
			->with(dashboardId: 17)
			->willReturn([$placement]);

		$payload = $this->service->serializeDashboard(dashboard: $dashboard);

		$this->assertSame(expected: 'aaa-111-222-333-zzz1', actual: $payload['uuid']);
		$this->assertCount(expectedCount: 1, haystack: $payload['widgets']);
		$this->assertSame(expected: 'hello-widget', actual: $payload['widgets'][0]['widgetId']);
		$this->assertArrayNotHasKey(key: 'id', array: $payload);
		$this->assertArrayNotHasKey(key: 'id', array: $payload['widgets'][0]);
		$this->assertArrayNotHasKey(key: 'dashboardId', array: $payload['widgets'][0]);
	}

	/**
	 * REQ-EXIM-002: exporting a single dashboard produces a valid ZIP
	 * containing manifest + dashboard JSON.
	 *
	 * @return void
	 */
	public function testExportDashboardProducesValidArchive(): void {
		$uuid = 'bbb-222-333-444-yyy2';
		$dashboard = $this->makeDashboard(id: 5, uuid: $uuid);

		$this->dashboardMapper
			->expects($this->once())
			->method('findByUuid')
			->with(uuid: $uuid)
			->willReturn($dashboard);

		$this->placementMapper
			->expects($this->any())
			->method('findByDashboardId')
			->willReturn([]);

		$response = $this->service->exportDashboard(
			dashboardUuid: $uuid,
			currentUserId: 'admin'
		);

		// The StreamResponse holds the path to a temp file we created
		// — read it back and validate the archive contents.
		$reflection = new \ReflectionObject(object: $response);
		$prop = $reflection->getProperty(name: 'filePath');
		$prop->setAccessible(accessible: true);
		$tempPath = (string)$prop->getValue(object: $response);

		$this->assertFileExists(filename: $tempPath);

		$zip = new ZipArchive();
		$this->assertTrue(condition: $zip->open(filename: $tempPath) === true);

		$manifestRaw = $zip->getFromName(name: 'manifest.json');
		$this->assertNotFalse(condition: $manifestRaw);
		/** @var array<string, mixed> $manifest */
		$manifest = json_decode(json: $manifestRaw, associative: true);
		$this->assertSame(expected: 1, actual: $manifest['schemaVersion']);
		$this->assertSame(expected: 'dashboard', actual: $manifest['scope']);
		$this->assertSame(expected: 1, actual: $manifest['dashboardCount']);

		$dashboardRaw = $zip->getFromName(name: 'dashboards/' . $uuid . '.json');
		$this->assertNotFalse(condition: $dashboardRaw);

		$zip->close();
		@unlink(filename: $tempPath);
	}

	/**
	 * REQ-EXIM-003 "Empty instance site export": an instance with no dashboards
	 * still exports a valid archive.
	 *
	 * No e2e can arrange this: the suite shares an instance with every other
	 * spec's fixtures, and emptying it would be destroying their data.
	 *
	 * @return void
	 */
	public function testEmptySiteExportIsAValidArchiveWithNoDashboards(): void {
		$this->dashboardMapper->method('findAdminTemplates')->willReturn([]);
		$this->dashboardMapper->method('findByParent')->willReturn([]);
		$this->dashboardMapper->method('findDescendants')->willReturn([]);
		$this->groupManager->method('search')->willReturn([]);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$response = $this->service->exportSite(currentUserId: 'admin');

		$reflection = new \ReflectionObject(object: $response);
		$prop = $reflection->getProperty(name: 'filePath');
		$prop->setAccessible(accessible: true);
		$tempPath = (string)$prop->getValue(object: $response);

		$zip = new ZipArchive();
		$this->assertTrue(condition: $zip->open(filename: $tempPath) === true);

		/** @var array<string, mixed> $manifest */
		$manifest = json_decode(
			json: (string)$zip->getFromName(name: 'manifest.json'),
			associative: true
		);
		$this->assertSame(expected: 'site', actual: $manifest['scope']);
		$this->assertSame(expected: 0, actual: $manifest['dashboardCount']);

		$dashboards = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex(index: $i);
			if (str_starts_with(haystack: $name, needle: 'dashboards/') === true
				&& str_ends_with(haystack: $name, needle: '.json') === true
			) {
				$dashboards[] = $name;
			}
		}

		$this->assertSame(expected: [], actual: $dashboards);
		$zip->close();
	}//end testEmptySiteExportIsAValidArchiveWithNoDashboards()

	/**
	 * REQ-EXIM-003: site export aggregates admin templates and personal
	 * dashboards and stamps the manifest with the count.
	 *
	 * @return void
	 */
	public function testExportSiteCollectsAllDashboards(): void {
		$template = $this->makeDashboard(id: 1, uuid: 'tpl-uuid-1');
		$root = $this->makeDashboard(id: 2, uuid: 'usr-uuid-1');

		$this->dashboardMapper
			->method('findAdminTemplates')
			->willReturn([$template]);
		$this->dashboardMapper
			->method('findByParent')
			->willReturn([$root]);
		$this->dashboardMapper
			->method('findDescendants')
			->willReturn([]);
		$this->groupManager
			->method('search')
			->willReturn([]);

		$this->placementMapper
			->method('findByDashboardId')
			->willReturn([]);

		$response = $this->service->exportSite(currentUserId: 'admin');

		$reflection = new \ReflectionObject(object: $response);
		$prop = $reflection->getProperty(name: 'filePath');
		$prop->setAccessible(accessible: true);
		$tempPath = (string)$prop->getValue(object: $response);

		$zip = new ZipArchive();
		$zip->open(filename: $tempPath);
		/** @var array<string, mixed> $manifest */
		$manifest = json_decode(
			json: (string)$zip->getFromName(name: 'manifest.json'),
			associative: true
		);
		$this->assertSame(expected: 'site', actual: $manifest['scope']);
		$this->assertSame(expected: 2, actual: $manifest['dashboardCount']);

		$this->assertNotFalse(condition: $zip->getFromName(name: 'dashboards/tpl-uuid-1.json'));
		$this->assertNotFalse(condition: $zip->getFromName(name: 'dashboards/usr-uuid-1.json'));
		$this->assertNotFalse(condition: $zip->getFromName(name: 'metadata-fields.json'));

		$zip->close();
		@unlink(filename: $tempPath);
	}

	/**
	 * REQ-EXIM-003: group dashboards are collected per group, each uuid
	 * once, and personal roots already collected are not repeated.
	 *
	 * @return void
	 */
	public function testExportSiteCollectsGroupDashboardsOnce(): void {
		$template = $this->makeDashboard(id: 1, uuid: 'tpl-1');
		$groupA = $this->createMock(IGroup::class);
		$groupA->method('getGID')->willReturn('staff');
		$groupB = $this->createMock(IGroup::class);
		$groupB->method('getGID')->willReturn('hr');

		$this->dashboardMapper->method('findAdminTemplates')->willReturn([$template]);
		$this->groupManager->expects($this->once())->method('search')->with('')->willReturn([$groupA, $groupB]);
		$this->dashboardMapper->expects($this->exactly(2))
			->method('findByGroup')
			->willReturnMap([
				['staff', [$this->makeDashboard(id: 2, uuid: 'grp-1'), $this->makeDashboard(id: 9, uuid: '')]],
				['hr', [$this->makeDashboard(id: 2, uuid: 'grp-1'), $template]],
			]);
		$this->dashboardMapper->method('findByParent')->willReturn([
			$this->makeDashboard(id: 2, uuid: 'grp-1'),
			$this->makeDashboard(id: 3, uuid: ''),
			$this->makeDashboard(id: 4, uuid: 'usr-1'),
		]);
		$this->dashboardMapper->expects($this->once())
			->method('findDescendants')
			->with(ancestorUuid: 'usr-1')
			->willReturn([$this->makeDashboard(id: 4, uuid: 'usr-1'), $this->makeDashboard(id: 5, uuid: 'usr-2')]);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		[$manifest, $files] = $this->readArchive(response: $this->service->exportSite(currentUserId: 'admin'));

		$this->assertSame(expected: 4, actual: $manifest['dashboardCount']);
		$this->assertSame(
			expected: ['dashboards/grp-1.json', 'dashboards/tpl-1.json', 'dashboards/usr-1.json', 'dashboards/usr-2.json'],
			actual: $files
		);
	}//end testExportSiteCollectsGroupDashboardsOnce()

	/**
	 * A dashboard without a uuid cannot be addressed in the archive and is left out.
	 *
	 * @return void
	 */
	public function testADashboardWithoutAUuidIsLeftOutOfTheArchive(): void {
		$this->dashboardMapper->method('findByUuid')->willReturn($this->makeDashboard(id: 8, uuid: ''));
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		[$manifest, $files] = $this->readArchive(response: $this->service->exportDashboard(dashboardUuid: 'x', currentUserId: 'admin'));

		$this->assertSame(expected: 1, actual: $manifest['dashboardCount']);
		$this->assertSame(expected: [], actual: $files);
	}//end testADashboardWithoutAUuidIsLeftOutOfTheArchive()

	/**
	 * A payload that cannot be encoded is written as an empty object and logged.
	 *
	 * @return void
	 */
	public function testAnUnencodablePayloadIsWrittenAsAnEmptyObject(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with($this->stringStartsWith('Failed to encode export payload: '));
		$service = new ExportService(
			dashboardMapper: $this->dashboardMapper,
			placementMapper: $this->placementMapper,
			groupManager: $this->groupManager,
			logger: $logger,
		);
		$dashboard = $this->makeDashboard(id: 6, uuid: 'bad-utf8');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setName("Broken \xB1 name");
		$this->dashboardMapper->method('findByUuid')->willReturn($dashboard);
		$this->placementMapper->method('findByDashboardId')->willReturn([]);

		$path = $this->archivePath(response: $service->exportDashboard(dashboardUuid: 'bad-utf8', currentUserId: 'admin'));
		$zip = new ZipArchive();
		$zip->open(filename: $path);

		$this->assertSame(expected: '{}', actual: $zip->getFromName(name: 'dashboards/bad-utf8.json'));
		$zip->close();
		@unlink(filename: $path);
	}//end testAnUnencodablePayloadIsWrittenAsAnEmptyObject()

	/**
	 * The on-disk path behind an export response.
	 *
	 * @param StreamResponse $response The export response.
	 *
	 * @return string The archive path.
	 */
	private function archivePath(StreamResponse $response): string {
		$prop = (new \ReflectionObject(object: $response))->getProperty(name: 'filePath');
		$prop->setAccessible(accessible: true);

		return (string)$prop->getValue(object: $response);
	}//end archivePath()

	/**
	 * The manifest and sorted dashboard file names of an export, removing the archive afterwards.
	 *
	 * @param StreamResponse $response The export response.
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The manifest and the dashboard files.
	 */
	private function readArchive(StreamResponse $response): array {
		$path = $this->archivePath(response: $response);
		$zip = new ZipArchive();
		$this->assertTrue(condition: $zip->open(filename: $path) === true);
		$manifest = json_decode(json: (string)$zip->getFromName(name: 'manifest.json'), associative: true);
		$files = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex(index: $i);
			if (str_starts_with(haystack: $name, needle: 'dashboards/') === true) {
				$files[] = $name;
			}
		}

		$zip->close();
		@unlink(filename: $path);
		sort($files);

		return [$manifest, $files];
	}//end readArchive()

	/**
	 * An export lists the fields its dashboard uses and names its assignments.
	 *
	 * @return void
	 */
	public function testExportCarriesTheMetadataFieldsItsDashboardUses(): void {
		$uuid = 'ccc-333-444-555-zzz3';
		$this->dashboardMapper->method('findByUuid')->willReturn($this->makeDashboard(id: 7, uuid: $uuid));
		$this->placementMapper->method('findByDashboardId')->willReturn([]);
		$field = new \OCA\LaunchPad\Db\MetadataField();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$field->setId(4);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$field->setFieldKey('department');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$field->setLabel('Department');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$field->setType('text');
		$value = new \OCA\LaunchPad\Db\MetadataValue();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$value->setDashboardUuid($uuid);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$value->setFieldId(4);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$value->setValue('Finance');
		$fieldMapper = $this->createStub(\OCA\LaunchPad\Db\MetadataFieldMapper::class);
		$fieldMapper->method('findById')->willReturn($field);
		$valueMapper = $this->createStub(\OCA\LaunchPad\Db\MetadataValueMapper::class);
		$valueMapper->method('findByDashboard')->willReturn([$value]);
		$service = new ExportService(
			dashboardMapper: $this->dashboardMapper,
			placementMapper: $this->placementMapper,
			groupManager: $this->groupManager,
			logger: new NullLogger(),
			fieldMapper: $fieldMapper,
			valueMapper: $valueMapper,
		);

		$response = $service->exportDashboard(dashboardUuid: $uuid, currentUserId: 'admin');
		$prop = (new \ReflectionObject(object: $response))->getProperty(name: 'filePath');
		$tempPath = (string)$prop->getValue(object: $response);
		$zip = new ZipArchive();
		$this->assertTrue(condition: $zip->open(filename: $tempPath) === true);
		$fields = json_decode(json: (string)$zip->getFromName(name: 'metadata-fields.json'), associative: true);
		$dashboard = json_decode(json: (string)$zip->getFromName(name: 'dashboards/' . $uuid . '.json'), associative: true);
		$zip->close();
		@unlink(filename: $tempPath);

		$this->assertSame(expected: ['department'], actual: array_column(array: $fields, column_key: 'key'));
		$this->assertSame(expected: 'text', actual: $fields[0]['type']);
		$this->assertSame(
			expected: [['fieldKey' => 'department', 'type' => 'text', 'value' => 'Finance']],
			actual: $dashboard['metadataFieldAssignments']
		);
	}

	/**
	 * Build a Dashboard entity for the test harness.
	 *
	 * @param int $id The DB primary key.
	 * @param string $uuid The dashboard UUID.
	 *
	 * @return Dashboard
	 */
	private function makeDashboard(int $id, string $uuid): Dashboard {
		$dashboard = new Dashboard();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setId($id);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUuid($uuid);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setName('Test ' . $uuid);
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setUserId('alice');
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$dashboard->setType(Dashboard::TYPE_USER);
		return $dashboard;
	}

	/**
	 * An export whose temporary file cannot be allocated fails with the reason instead of streaming nothing.
	 *
	 * @return void
	 */
	public function testAnExportWithoutATemporaryFileFails(): void {
		$this->dashboardMapper->method('findAdminTemplates')->willReturn([]);
		$this->groupManager->method('search')->willReturn([]);
		FunctionShadow::override(name: 'tempnam', override: static fn (): bool => false);
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Could not allocate temporary file for export.');

		try {
			$this->service->exportSite(currentUserId: 'admin');
		} finally {
			FunctionShadow::reset();
		}
	}//end testAnExportWithoutATemporaryFileFails()

	/**
	 * A temporary file the ZIP library cannot open fails the export and removes the file.
	 *
	 * @return void
	 */
	public function testAnExportWhoseArchiveCannotBeOpenedFailsAndCleansUp(): void {
		$this->dashboardMapper->method('findAdminTemplates')->willReturn([]);
		$this->groupManager->method('search')->willReturn([]);
		$path = sys_get_temp_dir() . '/launchpad-no-such-dir-' . bin2hex(random_bytes(4)) . '/export.zip';
		FunctionShadow::override(name: 'tempnam', override: static fn (): string => $path);
		FunctionShadow::override(name: 'unlink', override: static fn (): bool => true);

		try {
			$this->service->exportSite(currentUserId: 'admin');
			$this->fail('The export must fail when its archive cannot be opened.');
		} catch (\RuntimeException $e) {
			$this->assertSame('Could not open ZIP archive for writing.', $e->getMessage());
			$this->assertSame([['filename' => $path]], FunctionShadow::$calls['unlink']);
		} finally {
			FunctionShadow::reset();
		}
	}//end testAnExportWhoseArchiveCannotBeOpenedFailsAndCleansUp()
}
