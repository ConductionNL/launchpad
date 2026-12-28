<?php

/**
 * Metadata field import
 *
 * Reconciles the metadata fields of an archive's `metadata-fields.json` with
 * the instance's own: a field with the same key and type is reused, a
 * missing one is created, and one with the same key but another type makes
 * the dashboards that use it unimportable (REQ-EXIM-006).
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

use OCA\LaunchPad\Db\MetadataField;
use OCA\LaunchPad\Db\MetadataFieldMapper;
use OCA\LaunchPad\Db\MetadataValueMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Matches, creates and assigns the metadata fields of an imported archive.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
 */
final class MetadataFieldImport {

	/**
	 * Build the importer.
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
	 * The first field key of a dashboard whose type differs from the local field's.
	 *
	 * Fields that do not exist locally are not a conflict: they are created.
	 *
	 * @param array<int,mixed> $assignments The dashboard's `metadataFieldAssignments`.
	 *
	 * @return string|null The conflicting key, or null when there is none.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function typeMismatch(array $assignments): ?string {
		foreach ($assignments as $assignment) {
			if (is_array($assignment) === false || is_string(($assignment['fieldKey'] ?? null)) === false) {
				continue;
			}

			try {
				$local = $this->fieldMapper->findByKey(key: $assignment['fieldKey']);
			} catch (DoesNotExistException) {
				continue;
			}

			if ((string)$local->getType() !== (string)($assignment['type'] ?? '')) {
				return $assignment['fieldKey'];
			}
		}

		return null;
	}//end typeMismatch()

	/**
	 * Give an imported dashboard its field values, creating missing fields.
	 *
	 * @param string                         $dashboardUuid The imported dashboard.
	 * @param array<int,mixed>               $assignments   The dashboard's `metadataFieldAssignments`.
	 * @param array<int,array<string,mixed>> $definitions   The archive's `metadata-fields.json`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function assign(string $dashboardUuid, array $assignments, array $definitions): void {
		$byKey = [];
		foreach ($definitions as $definition) {
			if (is_array($definition) === true && is_string(($definition['key'] ?? null)) === true) {
				$byKey[$definition['key']] = $definition;
			}
		}

		foreach ($assignments as $assignment) {
			if (is_array($assignment) === false || is_string(($assignment['fieldKey'] ?? null)) === false) {
				continue;
			}

			$field = $this->fieldFor(
				key: $assignment['fieldKey'],
				type: (string)($assignment['type'] ?? ''),
				definition: ($byKey[$assignment['fieldKey']] ?? [])
			);
			$this->valueMapper->upsert(
				dashboardUuid: $dashboardUuid,
				fieldId: (int)$field->getId(),
				value: (string)($assignment['value'] ?? '')
			);
		}
	}//end assign()

	/**
	 * The local field for a key: the existing one, or a new one from the archive.
	 *
	 * @param string               $key        The field key.
	 * @param string               $type       The type the archive gives it.
	 * @param array<string,mixed>  $definition The archive's definition, when it has one.
	 *
	 * @return MetadataField The local field.
	 */
	private function fieldFor(string $key, string $type, array $definition): MetadataField {
		try {
			return $this->fieldMapper->findByKey(key: $key);
		} catch (DoesNotExistException) {
			// Not there yet: created below.
		}

		$field = new MetadataField();
		// Entity __call routes setter args via $args[0]; named params would land in the wrong slot.
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$field->setFieldKey($key);
		$field->setLabel((string)($definition['label'] ?? $key));
		$field->setType($type);
		$options = ($definition['options'] ?? null);
		$encoded = null;
		if (is_array($options) === true) {
			$encoded = json_encode($options);
		}

		$field->setOptions($encoded);
		$field->setRequired((int)($definition['required'] ?? 0));
		$field->setSortOrder((int)($definition['sortOrder'] ?? 0));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		return $this->fieldMapper->insert(entity: $field);
	}//end fieldFor()
}//end class
