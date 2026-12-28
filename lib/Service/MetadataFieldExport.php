<?php

/**
 * Metadata field export
 *
 * Collects, for the dashboards of one export, each dashboard's metadata field
 * assignments and the field definitions they use, once per field key, for
 * the archive's `metadata-fields.json` (REQ-EXIM-006).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\MetadataFieldMapper;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Assignments per dashboard and the definitions they use.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
 */
final class MetadataFieldExport {

	/**
	 * The definitions used so far, by field key.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $definitions = [];

	/**
	 * Build the collector.
	 *
	 * @param MetadataFieldMapper $fieldMapper The field definitions.
	 * @param MetadataValueMapper $valueMapper The per-dashboard values.
	 */
	public function __construct(
		private readonly MetadataFieldMapper $fieldMapper,
		private readonly MetadataValueMapper $valueMapper,
	) {
	}//end __construct()

	/**
	 * The field assignments of one dashboard, noting the definitions used.
	 *
	 * A value whose field no longer exists is left out.
	 *
	 * @param string $dashboardUuid The dashboard.
	 *
	 * @return array<int,array{fieldKey:string,type:string,value:string}> The assignments.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function assignments(string $dashboardUuid): array {
		$assignments = [];
		foreach ($this->valueMapper->findByDashboard(dashboardUuid: $dashboardUuid) as $value) {
			$definition = $this->noteDefinition(fieldId: (int)$value->getFieldId());
			if ($definition === null) {
				continue;
			}

			$assignments[] = [
				'fieldKey' => (string)$definition['key'],
				'type' => (string)$definition['type'],
				'value' => (string)$value->getValue(),
			];
		}

		return $assignments;
	}//end assignments()

	/**
	 * The exported definition of a field, noted for definitions().
	 *
	 * @param int $fieldId The field.
	 *
	 * @return array<string,mixed>|null The definition, or null when the field no longer exists.
	 */
	private function noteDefinition(int $fieldId): ?array {
		try {
			$field = $this->fieldMapper->findById(id: $fieldId);
		} catch (DoesNotExistException) {
			return null;
		}

		$definition = $field->jsonSerialize();
		unset($definition['id'], $definition['createdAt'], $definition['updatedAt']);
		$this->definitions[(string)$definition['key']] = $definition;

		return $definition;
	}//end noteDefinition()

	/**
	 * Every definition the dashboards seen so far use, once per key.
	 *
	 * @return array<int,array<string,mixed>> The definitions, in first-use order.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function definitions(): array {
		return array_values($this->definitions);
	}//end definitions()
}//end class
