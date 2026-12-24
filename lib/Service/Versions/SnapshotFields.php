<?php

/**
 * SnapshotFields
 *
 * Reads the parts of a dashboard version snapshot that the "What changed"
 * note names (REQ-VERSUI-004): the decoded snapshot, its sections, its
 * placements by id and the name a placement shows. Snapshots have the shape
 * built by {@see \OCA\LaunchPad\Service\DashboardVersionService}:
 * `{"dashboard": {...}, "placements": [{...}, ...]}`.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service\Versions
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\Versions;

/**
 * The fields of a dashboard snapshot, read defensively.
 *
 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
 */
class SnapshotFields {

	/**
	 * The name a placement shows: its custom title, else its content title, else its widget id.
	 *
	 * @param array<string, mixed> $placement The placement.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	public function widgetName(array $placement): string {
		$customTitle = $this->text(value: $placement['customTitle'] ?? null);
		if ($customTitle !== '') {
			return $customTitle;
		}

		$content = $placement['content'] ?? null;
		if (is_array($content) === true) {
			$contentTitle = $this->text(value: $content['title'] ?? null);
			if ($contentTitle !== '') {
				return $contentTitle;
			}
		}

		return $this->text(value: $placement['widgetId'] ?? null);
	}//end widgetName()

	/**
	 * The placements of a snapshot keyed by their id; placements without one are skipped.
	 *
	 * @param array<string, mixed> $snapshot The decoded snapshot.
	 *
	 * @return array<string, array<string, mixed>> The placements by id.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	public function placementsById(array $snapshot): array {
		$byId = [];
		$placements = $snapshot['placements'] ?? [];
		if (is_array($placements) === false) {
			return $byId;
		}

		foreach ($placements as $placement) {
			if (is_array($placement) === false) {
				continue;
			}

			$id = $this->text(value: $placement['uuid'] ?? $placement['id'] ?? null);
			if ($id !== '') {
				$byId[$id] = $placement;
			}
		}

		return $byId;
	}//end placementsById()

	/**
	 * One object-valued section of a snapshot, or an empty array.
	 *
	 * @param array<string, mixed> $snapshot The decoded snapshot.
	 * @param string               $key      The section key.
	 *
	 * @return array<string, mixed> The section.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	public function section(array $snapshot, string $key): array {
		$section = $snapshot[$key] ?? [];
		if (is_array($section) === false) {
			return [];
		}

		return $section;
	}//end section()

	/**
	 * Decode a snapshot, or null when it is not a JSON object.
	 *
	 * @param string $json The snapshot JSON.
	 *
	 * @return array<string, mixed>|null The decoded snapshot.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	public function decode(string $json): ?array {
		$decoded = json_decode($json, associative: true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decode()

	/**
	 * A scalar as a trimmed string; anything else as the empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 *
	 * @spec openspec/changes/archive/2026-11-24-version-change-notes/specs/dashboard-versioning/spec.md#requirement-each-automatic-version-says-what-changed-req-versui-004
	 */
	public function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()
}//end class
