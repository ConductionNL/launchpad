<?php

/**
 * BookmarkPlacementImporter
 *
 * Creates the placements of a browser bookmark import on a dashboard: each
 * folder becomes a container of link tiles and each loose bookmark a tile,
 * appended below the existing widgets, in one transaction and within the
 * dashboard's widget quota (launcher-bookmark-import REQ-BMI-001, REQ-BMI-003).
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
 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\IDBConnection;
use Throwable;

/**
 * Writes a bookmark import plan as placements.
 *
 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md
 */
class BookmarkPlacementImporter {

	/**
	 * Constructor
	 *
	 * @param WidgetPlacementMapper   $placementMapper    Reads and writes the placements.
	 * @param PlacementUpdaters       $updaters           The tile updater that fills each tile.
	 * @param PublicShareContext|null $publicShareContext Public-share bearer guard.
	 * @param QuotaService|null       $quotaService       Widget-quota enforcer; when absent no quota is enforced.
	 * @param IDBConnection|null      $db                 Wraps the import in one transaction (REQ-BMI-003).
	 * @param PlacementSpots|null     $spots              Builds a visible placement at a spot.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly PlacementUpdaters $updaters,
		private readonly ?PublicShareContext $publicShareContext = null,
		private readonly ?QuotaService $quotaService = null,
		private readonly ?IDBConnection $db = null,
		private readonly ?PlacementSpots $spots = null,
	) {
	}//end __construct()

	/**
	 * Create the placements of a bookmark import below the dashboard's
	 * existing widgets, in one transaction: a failure leaves nothing behind.
	 *
	 * @param int                $dashboardId The dashboard.
	 * @param BookmarkImportPlan $plan        The folders and bookmarks to place.
	 *
	 * @return WidgetPlacement[] The created placements, in plan order.
	 *
	 * @throws \OCA\LaunchPad\Exception\QuotaExceededException When the import does not fit the widget quota.
	 *
	 * @spec openspec/changes/launcher-bookmark-import/specs/tiles/spec.md#requirement-users-can-import-a-browser-bookmarks-file-as-tiles-req-bmi-001
	 */
	public function importBookmarks(int $dashboardId, BookmarkImportPlan $plan): array {
		$this->publicShareContext?->requireMutable();
		$this->assertImportFits(dashboardId: $dashboardId, plan: $plan);

		$bottom = 0;
		foreach ($this->placementMapper->findByDashboardId(dashboardId: $dashboardId) as $existing) {
			$bottom = max($bottom, ((int)$existing->getGridY() + (int)$existing->getGridHeight()));
		}

		$this->db?->beginTransaction();
		try {
			$created = [];
			foreach ($plan->layout(bottom: $bottom) as $spec) {
				$created[] = $this->placementMapper->insert(entity: $this->importedPlacement(dashboardId: $dashboardId, spec: $spec));
			}

			$this->db?->commit();
		} catch (Throwable $e) {
			$this->db?->rollBack();
			throw $e;
		}

		return $created;
	}//end importBookmarks()

	/**
	 * Refuse an import that does not fit the dashboard's widget quota, before
	 * anything is written.
	 *
	 * @param int                $dashboardId The dashboard.
	 * @param BookmarkImportPlan $plan        The import.
	 *
	 * @return void
	 *
	 * @throws \OCA\LaunchPad\Exception\QuotaExceededException When it does not fit.
	 *
	 * @spec openspec/changes/archive/2026-11-28-edit-mode-draft-and-save/specs/dashboards/spec.md#requirement-the-edit-bar-holds-a-draft-req-edit-001
	 */
	public function assertImportFits(int $dashboardId, BookmarkImportPlan $plan): void {
		$this->quotaService?->assertCanAddPlacements(dashboardId: $dashboardId, count: $plan->placementCount());
	}//end assertImportFits()

	/**
	 * One placement of the plan: a link tile for a bookmark, or the widget the
	 * plan names (a container of tiles for a folder).
	 *
	 * @param int   $dashboardId The dashboard.
	 * @param array $spec        The plan's entry: grid, and `tile` or `widgetId` with `content`.
	 *
	 * @return WidgetPlacement
	 */
	private function importedPlacement(int $dashboardId, array $spec): WidgetPlacement {
		$spots = $this->spots ?? new PlacementSpots(placementMapper: $this->placementMapper);
		$placement = $spots->placementAt(dashboardId: $dashboardId, grid: $spec, now: date('Y-m-d H:i:s'));

		if (isset($spec['tile']) === true) {
			$placement->setWidgetId('tile-' . uniqid());
			$this->updaters->tileUpdater->applyTileConfig(
				placement: $placement,
				tileData: [
					'title' => $spec['tile']['title'],
					'linkType' => 'url',
					'linkVal' => $spec['tile']['url'],
					'icon' => 'icon-link',
					'iconType' => 'class',
				]
			);
			return $placement;
		}

		$placement->setWidgetId((string)$spec['widgetId']);
		$placement->setContentArray($spec['content']);
		return $placement;
	}//end importedPlacement()
}//end class
