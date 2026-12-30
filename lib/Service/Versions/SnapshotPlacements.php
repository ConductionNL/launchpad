<?php

/**
 * SnapshotPlacements
 *
 * Reads a dashboard's widget placements into a version snapshot and writes
 * a snapshot's placements back when a version is restored (REQ-VERS-005).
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Service\PlacementSnapshotFields;
use OCA\LaunchPad\Service\VersionStores;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The placements half of a dashboard snapshot.
 *
 * @spec openspec/specs/dashboard-versioning/spec.md
 */
class SnapshotPlacements {

	/**
	 * Constructor
	 *
	 * @param VersionStores   $stores The mappers the placements are read from and written to.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function __construct(
		private readonly VersionStores $stores,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The dashboard's placements as a snapshot stores them; empty when they
	 * cannot be read.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return list<mixed> The serialised placements.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function current(Dashboard $dashboard): array {
		$dashboardId = $dashboard->getId();
		if ($dashboardId === null) {
			return [];
		}

		$placements = [];
		try {
			$rows = $this->stores->placementMapper->findByDashboardId(dashboardId: $dashboardId);
			foreach ($rows as $row) {
				$placements[] = $row->jsonSerialize();
			}
		} catch (Throwable $t) {
			$this->logger->debug(
				message: 'launchpad: failed to load placements for snapshot',
				context: ['exception' => $t]
			);
		}

		return $placements;
	}//end current()

	/**
	 * Build a default snapshot payload from a dashboard's live state.
	 *
	 * Combines the dashboard's `jsonSerialize()` output with the full
	 * placements list so a future restore can rebuild the layout
	 * deterministically. Failure to encode falls back to an empty object
	 * string so the row remains insertable.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return string The encoded snapshot body.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function snapshotJson(Dashboard $dashboard): string {
		$payload = [
			'dashboard' => $dashboard->jsonSerialize(),
			'placements' => $this->current(dashboard: $dashboard),
			'translations' => $this->stores->translationsOf(dashboard: $dashboard),
		];

		$encoded = json_encode($payload, JSON_UNESCAPED_SLASHES);
		if ($encoded === false) {
			return '{}';
		}

		return $encoded;
	}//end snapshotJson()

	/**
	 * Run a restore inside one DB transaction, rolled back and logged on failure.
	 *
	 * A mid-loop insert failure must never leave the dashboard with zero or
	 * partial placements. When no db connection is wired (test doubles) the
	 * operations run without a transaction.
	 *
	 * @param \Closure $restore Runs the restore and returns the applied snapshot JSON.
	 *
	 * @return string The applied snapshot JSON.
	 *
	 * @throws Throwable The restore's failure, after the rollback.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function inTransaction(\Closure $restore): string {
		$this->stores->db?->beginTransaction();

		try {
			$snapshotJson = $restore();

			$this->stores->db?->commit();
		} catch (Throwable $t) {
			$this->stores->db?->rollBack();

			$this->logger->error(
				message: 'launchpad: restoreVersion failed, transaction rolled back',
				context: ['exception' => $t]
			);
			throw $t;
		}

		return $snapshotJson;
	}//end inTransaction()

	/**
	 * Replace the dashboard's placements with those of a decoded snapshot.
	 *
	 * All-or-nothing: any failure is logged and re-thrown so the caller can
	 * surface a 500 rather than leave the dashboard in a partial state
	 * (REQ-VERS-005).
	 *
	 * @param Dashboard            $dashboard The target dashboard.
	 * @param array<string, mixed> $payload   Decoded snapshot body.
	 *
	 * @return void
	 *
	 * @throws Throwable When a mapper operation fails.
	 *
	 * @spec openspec/specs/dashboard-versioning/spec.md
	 */
	public function restore(Dashboard $dashboard, array $payload): void {
		$dashboardId = (int)$dashboard->getId();
		if ($dashboardId === 0) {
			return;
		}

		$rawPlacements = $payload['placements'] ?? [];
		if (is_array($rawPlacements) === false) {
			$rawPlacements = [];
		}

		try {
			$this->replace(dashboardId: $dashboardId, rawPlacements: $rawPlacements);
		} catch (Throwable $t) {
			$this->logger->error(
				message: 'launchpad: applySnapshotPayload failed for dashboard ' . $dashboardId,
				context: ['exception' => $t]
			);
			throw $t;
		}
	}//end restore()

	/**
	 * Delete the dashboard's placements and insert the snapshot's, skipping entries that cannot be hydrated.
	 *
	 * @param int   $dashboardId   The dashboard being restored.
	 * @param array $rawPlacements The snapshot's `placements` list.
	 *
	 * @return void
	 *
	 * @throws Throwable When a mapper operation fails.
	 */
	private function replace(int $dashboardId, array $rawPlacements): void {
		$this->stores->placementMapper->deleteByDashboardId(
			dashboardId: $dashboardId
		);

		foreach ($rawPlacements as $placementData) {
			if (is_array($placementData) === false) {
				continue;
			}

			$entity = $this->hydrate(
				placementData: $placementData,
				dashboardId: $dashboardId
			);
			if ($entity === null) {
				continue;
			}

			$this->stores->placementMapper->insert(entity: $entity);
		}
	}//end replace()

	/**
	 * Build one WidgetPlacement from a snapshot entry.
	 *
	 * @param array<string, mixed> $placementData One entry from the snapshot's
	 *                                            `placements` list.
	 * @param int                  $dashboardId   The dashboard being restored.
	 *
	 * @return WidgetPlacement|null The hydrated entity, or null when the entry
	 *                              cannot be inserted and must be skipped.
	 *
	 * @spec openspec/changes/archive/2026-11-29-publication-is-a-version/specs/dashboards/spec.md#requirement-readers-always-get-the-published-version-req-pub-003
	 */
	public function hydrate(array $placementData, int $dashboardId): ?WidgetPlacement {
		if ($this->hasWidgetId(placementData: $placementData, dashboardId: $dashboardId) === false) {
			return null;
		}

		$entity = new WidgetPlacement();
		// phpcs:ignore CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		$entity->setDashboardId($dashboardId);

		// `id`: do not re-use the old PK, let the DB assign one.
		// `dashboardId`: already set, and taking it from the snapshot would let a
		// snapshot captured elsewhere move placements onto a different dashboard.
		unset($placementData['id'], $placementData['dashboardId']);
		(new PlacementSnapshotFields(entity: $entity))->apply(fields: $placementData);

		return $entity;
	}//end hydrate()

	/**
	 * Whether a snapshot placement carries a widget id. One without cannot be
	 * inserted (the column is NOT NULL and has no default): it is skipped
	 * loudly instead of letting the DB turn it into a 500.
	 *
	 * @param array<string, mixed> $placementData One entry from the snapshot's `placements` list.
	 * @param int                  $dashboardId   The dashboard being restored.
	 *
	 * @return bool True when the entry has a non-empty string widgetId.
	 */
	private function hasWidgetId(array $placementData, int $dashboardId): bool {
		$widgetId = ($placementData['widgetId'] ?? '');
		if (is_string($widgetId) === true && $widgetId !== '') {
			return true;
		}

		$this->logger->warning(
			message: 'launchpad: skipping a snapshot placement with no widgetId',
			context: ['dashboardId' => $dashboardId]
		);
		return false;
	}//end hasWidgetId()
}//end class
