<?php

/**
 * DashboardImportChecks
 *
 * Decides whether a dashboard of an export archive can be imported, and
 * words the error entry when it cannot (REQ-EXIM-004, REQ-EXIM-006).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Validates imported dashboard payloads and builds their error entries.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
class DashboardImportChecks {

	/**
	 * Internal payload key holding the UUID an archive gave a dashboard.
	 *
	 * Set by ImportService::remapUuids() when it mints a fresh UUID, and read
	 * only when reporting an error, so the admin is told which file in their
	 * archive went wrong rather than a UUID this import invented.
	 *
	 * @var string
	 */
	public const KEY_SOURCE_UUID = '__sourceUuid__';

	/**
	 * Constructor.
	 *
	 * @param MetadataFieldImport|null $fields Matches metadata fields (REQ-EXIM-006).
	 * @param LoggerInterface          $logger PSR-3 logger.
	 */
	public function __construct(
		private readonly ?MetadataFieldImport $fields,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Why a dashboard of the batch cannot be imported, or null when it can.
	 *
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return array<string, mixed>|null The skip error.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function skipReason(array $payload): ?array {
		$missing = $this->validateDashboardPayload(payload: $payload);
		if ($missing !== null) {
			return $this->invalidDashboardError(payload: $payload, missing: $missing);
		}

		$mismatch = $this->fields?->typeMismatch(assignments: $this->assignmentsOf(payload: $payload));
		if ($mismatch !== null) {
			return $this->fieldTypeMismatchError(uuid: $this->reportableUuid(payload: $payload), mismatch: $mismatch);
		}

		return null;
	}//end skipReason()

	/**
	 * Validate that a dashboard payload has the minimum required fields.
	 *
	 * @param array<string, mixed> $payload The decoded payload.
	 *
	 * @return string|null The first missing field name, or NULL when valid.
	 */
	private function validateDashboardPayload(array $payload): ?string {
		if (isset($payload['__corrupt__']) === true) {
			return 'corrupt JSON payload';
		}

		foreach (['uuid', 'name', 'widgets'] as $required) {
			if (array_key_exists(key: $required, array: $payload) === false) {
				return $required;
			}
		}

		return null;
	}//end validateDashboardPayload()

	/**
	 * The error entry for a dashboard the import has to skip.
	 *
	 * A dashboard file that is not valid JSON has no `uuid` to report, so it
	 * used to come back as `uuid: ""` with the message "Missing required
	 * field: corrupt JSON payload", which names neither the file nor what is
	 * wrong with it. REQ-EXIM-004 asks for the corrupt dashboard to be
	 * identified; the archive entry name is the only identity it has, and the
	 * file name is the exported UUID.
	 *
	 * @param array<string, mixed> $payload The payload that failed validation.
	 * @param string               $missing What validation reported missing.
	 *
	 * @return array<string, string> The entry for the `errors` array.
	 */
	private function invalidDashboardError(array $payload, string $missing): array {
		if (isset($payload['__corrupt__']) === true) {
			$entry = (string)($payload['__entry__'] ?? '');
			return [
				'type' => ImportService::ERR_INVALID_DASHBOARD,
				'uuid' => basename(path: $entry, suffix: '.json'),
				'entry' => $entry,
				'message' => $entry . ' is not valid JSON',
			];
		}

		return [
			'type' => ImportService::ERR_INVALID_DASHBOARD,
			'uuid' => $this->reportableUuid(payload: $payload),
			'message' => 'Missing required field: ' . $missing,
		];
	}//end invalidDashboardError()

	/**
	 * The UUID to name in an error: the archive's, not the remapped one.
	 *
	 * @param array<string, mixed> $payload The dashboard payload.
	 *
	 * @return string The UUID the archive used, or the current one.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function reportableUuid(array $payload): string {
		$source = (string)($payload[self::KEY_SOURCE_UUID] ?? '');
		if ($source !== '') {
			return $source;
		}

		return (string)($payload['uuid'] ?? '');
	}//end reportableUuid()

	/**
	 * The error for a dashboard whose field has another type here.
	 *
	 * @param string                                                   $uuid     The archive's dashboard UUID.
	 * @param array{fieldKey: string, local: string, imported: string} $mismatch The conflicting field with both types.
	 *
	 * @return array<string, string> The entry for the `errors` array.
	 */
	private function fieldTypeMismatchError(string $uuid, array $mismatch): array {
		return [
			'type' => ImportService::ERR_FIELD_TYPE_MISMATCH,
			'uuid' => $uuid,
			'fieldKey' => $mismatch['fieldKey'],
			'message' => 'Metadata field "' . $mismatch['fieldKey'] . '" exists here as type "' . $mismatch['local']
				. '" but the archive requires type "' . $mismatch['imported'] . '"',
		];
	}//end fieldTypeMismatchError()

	/**
	 * The metadata field assignments a dashboard payload carries.
	 *
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return array<int, mixed> The assignments, empty when absent or malformed.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function assignmentsOf(array $payload): array {
		$assignments = ($payload['metadataFieldAssignments'] ?? []);
		if (is_array($assignments) === false) {
			return [];
		}

		return array_values($assignments);
	}//end assignmentsOf()

	/**
	 * The error entry of a dashboard whose insert failed; logs the skip.
	 *
	 * @param array<string, mixed> $payload   The decoded dashboard.
	 * @param Throwable            $exception Why it failed.
	 *
	 * @return array<string, mixed> The error entry.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function failedDashboardError(array $payload, Throwable $exception): array {
		$uuid = $this->reportableUuid(payload: $payload);
		$error = [
			'type' => ImportService::ERR_INVALID_DASHBOARD,
			'uuid' => $uuid,
			'message' => 'Failed to import dashboard: ' . $exception->getMessage(),
		];
		$this->logger->warning(
			message: 'Skipped dashboard during import',
			context: ['uuid' => $uuid, 'exception' => $exception]
		);

		return $error;
	}//end failedDashboardError()
}//end class
