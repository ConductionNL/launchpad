<?php

/**
 * ImportedDashboardInserter
 *
 * Inserts one imported dashboard with its widget placements, its title
 * widget and its metadata field assignments.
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

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use Psr\Log\LoggerInterface;

/**
 * Stores one dashboard of an import batch.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
class ImportedDashboardInserter {

	/**
	 * Builds placements from their exported form.
	 *
	 * @var PlacementPayloadHydrator
	 */
	private readonly PlacementPayloadHydrator $placementHydrator;

	/**
	 * Builds the Dashboard entity of one imported payload.
	 *
	 * @var ImportedDashboardBuilder
	 */
	private readonly ImportedDashboardBuilder $dashboardBuilder;

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper            $dashboardMapper Dashboard data mapper.
	 * @param WidgetPlacementMapper      $placementMapper Widget placement mapper.
	 * @param LoggerInterface            $logger          PSR-3 logger.
	 * @param DashboardImportChecks      $checks          Reads the assignments of a payload.
	 * @param TitlePlacementService|null $titles          Gives a new dashboard its title widget (REQ-TTL-002).
	 * @param MetadataFieldImport|null   $fields          Assigns metadata fields (REQ-EXIM-006).
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		LoggerInterface $logger,
		private readonly DashboardImportChecks $checks,
		private readonly ?TitlePlacementService $titles=null,
		private readonly ?MetadataFieldImport $fields=null,
	) {
		$this->placementHydrator = new PlacementPayloadHydrator();
		$this->dashboardBuilder  = new ImportedDashboardBuilder(logger: $logger);
	}//end __construct()

	/**
	 * Insert one dashboard and its widget placements.
	 *
	 * @param DashboardImportRun   $run     The batch.
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return Dashboard The inserted dashboard.
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function insert(DashboardImportRun $run, array $payload): Dashboard {
		$dashboard = $this->dashboardBuilder->build(
			payload: $payload,
			ownership: new ImportOwnership(currentUserId: $run->currentUserId, preserveUuids: $run->preserveUuids)
		);

		$persisted = $this->dashboardMapper->insert(entity: $dashboard);
		$this->insertPlacements(persisted: $persisted, widgets: ($payload['widgets'] ?? []));
		$this->titles?->ensure(dashboardId: (int)$persisted->getId());
		$this->fields?->forArchive(definitions: $run->fieldDefinitions)
			->assign(dashboardUuid: (string)$persisted->getUuid(), assignments: $this->checks->assignmentsOf(payload: $payload));

		return $persisted;
	}//end insert()

	/**
	 * Insert a placement for every widget entry that is an object; other
	 * entries, and a widgets value that is not a list, are ignored.
	 *
	 * @param Dashboard $persisted The inserted dashboard.
	 * @param mixed     $widgets   The dashboard's widgets value.
	 *
	 * @return void
	 */
	private function insertPlacements(Dashboard $persisted, mixed $widgets): void {
		if (is_array($widgets) === false) {
			return;
		}

		foreach ($widgets as $widgetPayload) {
			if (is_array($widgetPayload) === false) {
				continue;
			}

			$placement = $this->placementHydrator->hydrate(
				dashboardId: (int)$persisted->getId(),
				payload: $widgetPayload,
				asTemplate: $persisted->getType() === Dashboard::TYPE_ADMIN_TEMPLATE
			);
			$this->placementMapper->insert(entity: $placement);
		}
	}//end insertPlacements()
}//end class
