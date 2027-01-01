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
	 * The archive's field definitions by key, set by forArchive().
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $definitions = [];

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
	 * An importer for one archive, which creates missing fields from that archive's definitions.
	 *
	 * @param array<int,mixed> $definitions The archive's `metadata-fields.json`.
	 *
	 * @return self The importer for the archive.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function forArchive(array $definitions): self {
		$import = clone $this;
		$import->definitions = [];
		foreach ($definitions as $definition) {
			if (is_array($definition) === true && is_string(($definition['key'] ?? null)) === true) {
				$import->definitions[$definition['key']] = $definition;
			}
		}

		return $import;
	}//end forArchive()

	/**
	 * The first field of a dashboard whose type differs from the local field's.
	 *
	 * Fields that do not exist locally are not a conflict: they are created.
	 *
	 * @param array<int,mixed> $assignments The dashboard's `metadataFieldAssignments`.
	 *
	 * @return array{fieldKey: string, local: string, imported: string}|null The conflicting key with the local and the
	 *         archive's type, or null when there is none.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function typeMismatch(array $assignments): ?array {
		foreach (self::wellFormed(assignments: $assignments) as $assignment) {
			$local = $this->localField(key: $assignment['fieldKey']);
			$imported = (string)($assignment['type'] ?? '');
			if ($local !== null && (string)$local->getType() !== $imported) {
				return ['fieldKey' => $assignment['fieldKey'], 'local' => (string)$local->getType(), 'imported' => $imported];
			}
		}

		return null;
	}//end typeMismatch()

	/**
	 * Give an imported dashboard its field values, creating missing fields.
	 *
	 * @param string           $dashboardUuid The imported dashboard.
	 * @param array<int,mixed> $assignments   The dashboard's `metadataFieldAssignments`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md#requirement-req-exim-006-metadata-field-collision-handling
	 */
	public function assign(string $dashboardUuid, array $assignments): void {
		foreach (self::wellFormed(assignments: $assignments) as $assignment) {
			$field = ($this->localField(key: $assignment['fieldKey']) ?? $this->newField(assignment: $assignment));
			$this->valueMapper->upsert(
				dashboardUuid: $dashboardUuid,
				fieldId: (int)$field->getId(),
				value: (string)($assignment['value'] ?? '')
			);
		}
	}//end assign()

	/**
	 * The assignments that name a field key; anything else is ignored.
	 *
	 * @param array<int,mixed> $assignments The dashboard's `metadataFieldAssignments`.
	 *
	 * @return array<int,array<string,mixed>> The well-formed assignments.
	 */
	private static function wellFormed(array $assignments): array {
		return array_values(
			array_filter(
				array: $assignments,
				callback: static fn (mixed $assignment): bool => is_array($assignment) === true && is_string(($assignment['fieldKey'] ?? null)) === true
			)
		);
	}//end wellFormed()

	/**
	 * The local field with this key, or null when there is none.
	 *
	 * @param string $key The field key.
	 *
	 * @return MetadataField|null The local field.
	 */
	private function localField(string $key): ?MetadataField {
		try {
			return $this->fieldMapper->findByKey(key: $key);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end localField()

	/**
	 * Create the local field for an assignment, from the archive's definition when it has one.
	 *
	 * @param array<string,mixed> $assignment The assignment naming the field.
	 *
	 * @return MetadataField The created field.
	 */
	private function newField(array $assignment): MetadataField {
		$key        = (string)$assignment['fieldKey'];
		$definition = ($this->definitions[$key] ?? []);
		$field      = new MetadataField();
		// Entity __call routes setter args via $args[0]; named params would land in the wrong slot.
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$field->setFieldKey($key);
		$field->setLabel((string)($definition['label'] ?? $key));
		$field->setType((string)($assignment['type'] ?? ''));
		$field->setOptions(self::encodedOptions(options: ($definition['options'] ?? null)));
		$field->setRequired((int)($definition['required'] ?? 0));
		$field->setSortOrder((int)($definition['sortOrder'] ?? 0));
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		return $this->fieldMapper->insert(entity: $field);
	}//end newField()

	/**
	 * A definition's options as stored: JSON, or null when it has none.
	 *
	 * @param mixed $options The archive's options.
	 *
	 * @return string|null The encoded options.
	 */
	private static function encodedOptions(mixed $options): ?string {
		if (is_array($options) === false) {
			return null;
		}

		$encoded = json_encode($options);
		if ($encoded === false) {
			return null;
		}

		return $encoded;
	}//end encodedOptions()
}//end class
