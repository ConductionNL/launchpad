<?php

/**
 * Unit tests for MetadataFieldImport.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace Unit\Service;

use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Db\MetadataFieldMapper;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCA\LaunchPad\Service\MetadataFieldImport;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Metadata fields are reused, created or refused on import.
 */
final class MetadataFieldImportTest extends TestCase {

	/**
	 * A local field.
	 *
	 * @param int    $id   The id.
	 * @param string $key  The key.
	 * @param string $type The type.
	 *
	 * @return MetadataField
	 */
	private function field(int $id, string $key, string $type): MetadataField {
		$field = new MetadataField();
		$field->setId($id);
		$field->setFieldKey($key);
		$field->setType($type);
		return $field;
	}

	/**
	 * A field mapper holding the given fields, by key; inserts get id 99.
	 *
	 * @param array<string,MetadataField> $local The local fields.
	 *
	 * @return MetadataFieldMapper
	 */
	private function mapper(array $local): MetadataFieldMapper {
		$mapper = $this->createMock(MetadataFieldMapper::class);
		$mapper->method('findByKey')->willReturnCallback(
			static fn (string $key) => ($local[$key] ?? throw new DoesNotExistException('none'))
		);
		$mapper->method('insert')->willReturnCallback(
			static function (MetadataField $field): MetadataField {
				$field->setId(99);
				return $field;
			}
		);
		return $mapper;
	}

	/**
	 * A field with the same key and another type names the key.
	 *
	 * @return void
	 */
	public function testTypeMismatchNamesTheConflictingKeyAndBothTypes(): void {
		$import = new MetadataFieldImport($this->mapper(['cost' => $this->field(1, 'cost', 'number')]), $this->createStub(MetadataValueMapper::class));

		$this->assertSame(
			['fieldKey' => 'cost', 'local' => 'number', 'imported' => 'text'],
			$import->typeMismatch([['fieldKey' => 'cost', 'type' => 'text', 'value' => 'x']])
		);
		$this->assertNull($import->typeMismatch([['fieldKey' => 'cost', 'type' => 'number', 'value' => '1']]));
		$this->assertNull($import->typeMismatch([['fieldKey' => 'new', 'type' => 'text', 'value' => '1']]));
	}

	/**
	 * An existing field is reused and a missing one is created from the archive.
	 *
	 * @return void
	 */
	public function testAssignReusesAndCreatesFields(): void {
		$mapper = $this->mapper(['dept' => $this->field(5, 'dept', 'text')]);
		$mapper->expects($this->once())->method('insert');
		$values = $this->createMock(MetadataValueMapper::class);
		$calls = [];
		$values->method('upsert')->willReturnCallback(
			function (string $dashboardUuid, int $fieldId, string $value) use (&$calls) {
				$calls[] = [$dashboardUuid, $fieldId, $value];
				return $this->createStub(\OCA\LaunchPad\Db\MetadataValue::class);
			}
		);

		(new MetadataFieldImport($mapper, $values))
			->forArchive([['key' => 'level', 'label' => 'Level', 'type' => 'select', 'options' => ['high', 'low'], 'required' => 1, 'sortOrder' => 3]])
			->assign(
				'dash-1',
				[
					['fieldKey' => 'dept', 'type' => 'text', 'value' => 'IT'],
					['fieldKey' => 'level', 'type' => 'select', 'value' => 'high'],
					'junk',
				]
			);

		$this->assertSame([['dash-1', 5, 'IT'], ['dash-1', 99, 'high']], $calls);
	}

	/**
	 * The created field carries the archive's label, options and order.
	 *
	 * @return void
	 */
	public function testCreatedFieldCarriesTheArchiveDefinition(): void {
		$created = null;
		$mapper = $this->createMock(MetadataFieldMapper::class);
		$mapper->method('findByKey')->willThrowException(new DoesNotExistException('none'));
		$mapper->method('insert')->willReturnCallback(
			static function (MetadataField $field) use (&$created): MetadataField {
				$created = $field;
				$field->setId(7);
				return $field;
			}
		);

		(new MetadataFieldImport($mapper, $this->createStub(MetadataValueMapper::class)))
			->forArchive([['key' => 'level', 'label' => 'Level', 'type' => 'select', 'options' => ['high', 'low'], 'required' => 1, 'sortOrder' => 3]])
			->assign('dash-1', [['fieldKey' => 'level', 'type' => 'select', 'value' => 'low']]);

		$this->assertSame('level', $created->getFieldKey());
		$this->assertSame('Level', $created->getLabel());
		$this->assertSame('select', $created->getType());
		$this->assertSame(['high', 'low'], $created->getOptionsArray());
		$this->assertSame(1, $created->getRequired());
		$this->assertSame(3, $created->getSortOrder());
	}
}
