<?php

/**
 * Tests for the metadata fields of an imported archive.
 *
 * @category Test
 * @package  OCA\LaunchPad\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Db\MetadataFieldMapper;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\DashboardAssetImport;
use OCA\LaunchPad\Service\ImportService;
use OCA\LaunchPad\Service\ImportedDashboardWriter;
use OCA\LaunchPad\Service\MetadataFieldImport;
use OCA\LaunchPad\Service\ResourceService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * A field with the same key and type is reused, a missing one is created, a key with another type is refused.
 */
final class ImportServiceMetadataFieldsTest extends TestCase {

	/**
	 * The field mapper.
	 *
	 * @var MetadataFieldMapper&MockObject
	 */
	private $fieldMapper;

	/**
	 * The value mapper.
	 *
	 * @var MetadataValueMapper&MockObject
	 */
	private $valueMapper;

	/**
	 * The service under test.
	 *
	 * @var ImportService
	 */
	private ImportService $service;

	/**
	 * Archives to remove.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByUuid')->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$dashboards->method('insert')->willReturnCallback(static fn (Dashboard $entity): Dashboard => $entity);
		$this->fieldMapper = $this->createMock(type: MetadataFieldMapper::class);
		$this->valueMapper = $this->createMock(type: MetadataValueMapper::class);
		$this->service     = new ImportService(dashboardMapper: $dashboards, writer: new ImportedDashboardWriter(dashboardMapper: $dashboards, placementMapper: $this->createMock(type: WidgetPlacementMapper::class), db: $this->createMock(type: IDBConnection::class), logger: new NullLogger(), fields: new MetadataFieldImport(fieldMapper: $this->fieldMapper, valueMapper: $this->valueMapper)));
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
	 * A local field.
	 *
	 * @param int    $id   The id.
	 * @param string $type The type.
	 *
	 * @return MetadataField
	 */
	private function local(int $id, string $type): MetadataField {
		$field = new MetadataField();
		$field->setId($id);
		$field->setFieldKey('owner');
		$field->setType($type);
		return $field;
	}

	/**
	 * An archive with the given field definitions and one dashboard that assigns "owner".
	 *
	 * @param string $type The type of the assigned field in the archive.
	 *
	 * @return string The path.
	 */
	private function archive(string $type): string {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-fields-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		$zip->addFromString(name: 'manifest.json', content: (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'site']));
		$definition = ['key' => 'owner', 'label' => 'Owner', 'type' => $type, 'options' => null, 'required' => 0, 'sortOrder' => 2];
		$zip->addFromString(name: 'metadata-fields.json', content: (string)json_encode(value: [$definition]));
		$assignment = ['fieldKey' => 'owner', 'type' => $type, 'value' => 'Finance'];
		$dashboard  = ['uuid' => 'd1', 'name' => 'One', 'widgets' => [], 'metadataFieldAssignments' => [$assignment]];
		$zip->addFromString(name: 'dashboards/d1.json', content: (string)json_encode(value: $dashboard));
		$zip->close();

		return $path;
	}

	/**
	 * A field with the same key and type is reused, and the value lands on its id.
	 *
	 * @return void
	 */
	public function testAFieldWithTheSameKeyAndTypeIsReused(): void {
		$this->fieldMapper->method('findByKey')->willReturn($this->local(id: 7, type: 'text'));
		$this->fieldMapper->expects($this->never())->method('insert');
		$this->valueMapper->expects($this->once())->method('upsert')
			->with($this->anything(), 7, 'Finance');

		$result = $this->service->import(zipPath: $this->archive(type: 'text'), preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 1, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: [], actual: $result['errors']);
	}

	/**
	 * A missing field is created from the archive's definition, and the value lands on it.
	 *
	 * @return void
	 */
	public function testAMissingFieldIsCreated(): void {
		$this->fieldMapper->method('findByKey')->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$this->fieldMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (MetadataField $field): MetadataField {
				$this->assertSame(expected: 'owner', actual: $field->getFieldKey());
				$this->assertSame(expected: 'Owner', actual: $field->getLabel());
				$this->assertSame(expected: 'text', actual: $field->getType());
				$this->assertSame(expected: 2, actual: $field->getSortOrder());
				$field->setId(11);
				return $field;
			}
		);
		$this->valueMapper->expects($this->once())->method('upsert')
			->with($this->anything(), 11, 'Finance');

		$result = $this->service->import(zipPath: $this->archive(type: 'text'), preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 1, actual: $result['importedDashboardCount']);
	}

	/**
	 * A dashboard whose field has the same key and another type is skipped, and nothing is written.
	 *
	 * @return void
	 */
	public function testAFieldOfAnotherTypeSkipsTheDashboard(): void {
		$this->fieldMapper->method('findByKey')->willReturn($this->local(id: 7, type: 'number'));
		$this->fieldMapper->expects($this->never())->method('insert');
		$this->valueMapper->expects($this->never())->method('upsert');

		$result = $this->service->import(zipPath: $this->archive(type: 'text'), preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 0, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: 1, actual: $result['skippedDashboardCount']);
		$this->assertSame(expected: ImportService::ERR_FIELD_TYPE_MISMATCH, actual: $result['errors'][0]['type']);
		$this->assertSame(expected: 'd1', actual: $result['errors'][0]['uuid']);
		$this->assertSame(expected: 'owner', actual: $result['errors'][0]['fieldKey']);
		$this->assertSame(
			expected: 'Metadata field "owner" exists here as type "number" but the archive requires type "text"',
			actual: $result['errors'][0]['message']
		);
	}

	/**
	 * A skipped dashboard's icon is never written to storage; an importable one's is.
	 *
	 * @return void
	 */
	public function testASkippedDashboardStoresNoAssets(): void {
		$this->fieldMapper->method('findByKey')->willReturn($this->local(id: 7, type: 'number'));
		$resources = $this->createMock(type: ResourceService::class);
		$resources->expects($this->once())->method('uploadRaw')->with('kept', 'png')
			->willReturn(['url' => '/apps/launchpad/resource/kept.png', 'name' => 'kept.png', 'size' => 4]);
		$dashboards = $this->createMock(type: DashboardMapper::class);
		$dashboards->method('findByUuid')->willThrowException(exception: new DoesNotExistException(msg: 'no'));
		$dashboards->method('insert')->willReturnCallback(static fn (Dashboard $entity): Dashboard => $entity);
		$service = new ImportService(dashboardMapper: $dashboards, writer: new ImportedDashboardWriter(dashboardMapper: $dashboards, placementMapper: $this->createMock(type: WidgetPlacementMapper::class), db: $this->createMock(type: IDBConnection::class), logger: new NullLogger(), fields: new MetadataFieldImport(fieldMapper: $this->fieldMapper, valueMapper: $this->valueMapper)), assets: new DashboardAssetImport(resources: $resources, logger: new NullLogger()));

		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-skip-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		$zip->addFromString(name: 'manifest.json', content: (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'site']));
		$zip->addFromString(name: 'assets/icons/skipped.png', content: 'skip');
		$zip->addFromString(name: 'assets/icons/kept.png', content: 'kept');
		$clash = ['fieldKey' => 'owner', 'type' => 'text', 'value' => 'Finance'];
		$skipped = ['uuid' => 'd1', 'name' => 'Skipped', 'icon' => 'assets/icons/skipped.png', 'widgets' => [], 'metadataFieldAssignments' => [$clash]];
		$kept = ['uuid' => 'd2', 'name' => 'Kept', 'icon' => 'assets/icons/kept.png', 'widgets' => []];
		$zip->addFromString(name: 'dashboards/d1.json', content: (string)json_encode(value: $skipped));
		$zip->addFromString(name: 'dashboards/d2.json', content: (string)json_encode(value: $kept));
		$zip->close();

		$result = $service->import(zipPath: $path, preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 1, actual: $result['importedDashboardCount']);
		$this->assertSame(expected: 1, actual: $result['skippedDashboardCount']);
	}

	/**
	 * Two dashboards that use the same field both land on the one local field.
	 *
	 * @return void
	 */
	public function testTwoDashboardsSharingAFieldBothUseTheLocalId(): void {
		$path = (string)tempnam(directory: sys_get_temp_dir(), prefix: 'launchpad-import-fields-');
		$this->files[] = $path;
		$zip = new ZipArchive();
		$zip->open(filename: $path, flags: ZipArchive::OVERWRITE);
		$zip->addFromString(name: 'manifest.json', content: (string)json_encode(value: ['schemaVersion' => 1, 'scope' => 'site']));
		$definition = ['key' => 'owner', 'label' => 'Owner', 'type' => 'text', 'options' => null, 'required' => 0, 'sortOrder' => 2];
		$zip->addFromString(name: 'metadata-fields.json', content: (string)json_encode(value: [$definition]));
		foreach (['d1', 'd2'] as $uuid) {
			$assignment = ['fieldKey' => 'owner', 'type' => 'text', 'value' => 'Finance'];
			$dashboard  = ['uuid' => $uuid, 'name' => $uuid, 'widgets' => [], 'metadataFieldAssignments' => [$assignment]];
			$zip->addFromString(name: 'dashboards/' . $uuid . '.json', content: (string)json_encode(value: $dashboard));
		}

		$zip->close();
		$this->fieldMapper->method('findByKey')->willReturn($this->local(id: 99, type: 'text'));
		$this->fieldMapper->expects($this->never())->method('insert');
		$this->valueMapper->expects($this->exactly(count: 2))->method('upsert')
			->with($this->anything(), 99, 'Finance');

		$result = $this->service->import(zipPath: $path, preserveUuids: false, currentUserId: 'admin');

		$this->assertSame(expected: 2, actual: $result['importedDashboardCount']);
	}
}
