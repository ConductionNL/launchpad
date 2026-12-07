<?php
/**
 * VersionStates
 *
 * The state of a version in the list and the dashboard fields a restore
 * puts back (publication-is-a-version).
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardVersion;

/**
 * Pure rules over a dashboard and its versions.
 *
 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
 */
class VersionStates {

	/**
	 * The dashboard fields a restore puts back from the snapshot (REQ-VERSUI-003).
	 *
	 * @var list<string>
	 */
	public const RESTORED_FIELDS = [
		'name',
		'description',
		'icon',
		'gridColumns',
		'themeAccent',
		'themeBackgroundColor',
		'themeBackgroundResource',
		'customCss',
	];

	/**
	 * A version's state in the list: the published one, the scheduled one, the
	 * draft (the newest when it is not published) or history.
	 *
	 * @param Dashboard        $dashboard The dashboard.
	 * @param DashboardVersion $version   The version.
	 * @param bool             $newest    Whether it is the newest version.
	 *
	 * @return string `published`, `scheduled`, `draft` or `history`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-the-owner-sees-the-version-history-req-versui-001
	 */
	public function stateOf(Dashboard $dashboard, DashboardVersion $version, bool $newest): string {
		$id = (int)$version->getId();
		if ($id === (int)$dashboard->getPublishedVersionId()) {
			return 'published';
		}

		if ($id === (int)$dashboard->getScheduledVersionId()) {
			return 'scheduled';
		}

		if ($newest === true) {
			return 'draft';
		}

		return 'history';
	}//end stateOf()

	/**
	 * Put back the languages, columns, look, name, description and icon a snapshot holds
	 * (publication-is-a-version REQ-VERSUI-003).
	 *
	 * @param Dashboard $dashboard The dashboard (stored by the caller).
	 * @param mixed     $stored    The snapshot's `dashboard` entry.
	 * @param VersionStores        $stores  Puts back the snapshot's language variants.
	 * @param array<string, mixed> $payload The decoded snapshot.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboard-versioning/spec.md#requirement-restoring-asks-first-and-can-be-undone-req-versui-003
	 */
	public function applyFields(Dashboard $dashboard, mixed $stored, VersionStores $stores, array $payload): void {
		$stores->restoreTranslations(dashboard: $dashboard, variants: (array)($payload['translations'] ?? []));
		if (is_array($stored) === false) {
			return;
		}

		foreach (self::RESTORED_FIELDS as $field) {
			if (array_key_exists($field, $stored) === true) {
				$setter = 'set' . ucfirst($field);
				// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
				$dashboard->$setter($stored[$field]);
			}
		}
	}//end applyFields()

	/**
	 * The placements of a decoded snapshot as sorted JSON strings without
	 * id, dashboardId, createdAt and updatedAt.
	 *
	 * @param mixed $payload The decoded snapshot.
	 *
	 * @return string[] One string per placement, sorted.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function comparablePlacements(mixed $payload): array {
		$placements = [];
		if (is_array($payload) === true && is_array($payload['placements'] ?? null) === true) {
			$placements = $payload['placements'];
		}

		$comparable = [];
		foreach ($placements as $placement) {
			if (is_array($placement) === false) {
				continue;
			}

			unset($placement['id'], $placement['dashboardId'], $placement['createdAt'], $placement['updatedAt']);
			ksort($placement);
			$comparable[] = (string)json_encode($placement);
		}

		sort($comparable);
		return $comparable;
	}//end comparablePlacements()
}//end class
