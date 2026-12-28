<?php

/**
 * Unit tests for MetadataFieldExport.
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
use OCA\LaunchPad\Db\MetadataValue;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCA\LaunchPad\Service\MetadataFieldExport;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The assignments of each dashboard and the definitions they use.
 */
final class MetadataFieldExportTest extends TestCase {

	/**
	 * A field definition.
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
		$field->setLabel(ucfirst($key));
		$field->setType($type);
		return $field;
	}

	/**
	 * A value of a field on a dashboard.
	 *
	 * @param string $dashboard The dashboard uuid.
	 * @param int    $fieldId   The field id.
	 * @param string $value     The value.
	 *
	 * @return MetadataValue
	 */
	private function value(string $dashboard, int $fieldId, string $value): MetadataValue {
		$row = new MetadataValue();
		$row->setDashboardUuid($dashboard);
		$row->setFieldId($fieldId);
		$row->setValue($value);
		return $row;
	}

	/**
	 * Two dashboards sharing a field list it once; a value of a deleted
	 * field is left out.
	 *
	 * @return void
	 */
	public function testDefinitionsAreListedOncePerKey(): void {
		$fields = [1 => $this->field(1, 'department', 'text'), 2 => $this->field(2, 'priority', 'number')];
		$fieldMapper = $this->createStub(MetadataFieldMapper::class);
		$fieldMapper->method('findById')->willReturnCallback(
			static function (int $id) use ($fields): MetadataField {
				if (isset($fields[$id]) === false) {
					throw new DoesNotExistException('gone');
				}

				return $fields[$id];
			}
		);
		$values = [
			'dash-a' => [$this->value('dash-a', 1, 'Finance'), $this->value('dash-a', 2, '3')],
			'dash-b' => [$this->value('dash-b', 1, 'Sales'), $this->value('dash-b', 9, 'orphan')],
		];
		$valueMapper = $this->createStub(MetadataValueMapper::class);
		$valueMapper->method('findByDashboard')->willReturnCallback(
			static fn (string $dashboardUuid): array => ($values[$dashboardUuid] ?? [])
		);
		$export = new MetadataFieldExport(fieldMapper: $fieldMapper, valueMapper: $valueMapper);

		self::assertSame(
			[
				['fieldKey' => 'department', 'type' => 'text', 'value' => 'Finance'],
				['fieldKey' => 'priority', 'type' => 'number', 'value' => '3'],
			],
			$export->assignments('dash-a')
		);
		self::assertSame([['fieldKey' => 'department', 'type' => 'text', 'value' => 'Sales']], $export->assignments('dash-b'));
		self::assertSame([], $export->assignments('dash-none'));

		$definitions = $export->definitions();
		self::assertSame(['department', 'priority'], array_column($definitions, 'key'));
		self::assertSame(['text', 'number'], array_column($definitions, 'type'));
		self::assertArrayNotHasKey('id', $definitions[0]);
	}
}
