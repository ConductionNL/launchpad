<?php
/**
 * MoveTitleIntoGrid
 *
 * Repair step: every dashboard and template gets its title widget
 * (dashboard-title-widget REQ-TTL-008).
 *
 * @category Repair
 * @package  OCA\LaunchPad\Repair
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

namespace OCA\LaunchPad\Repair;

use DateTime;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCA\LaunchPad\Service\TitlePlacementService;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Give every dashboard and template its title widget, so the page reads as
 * before the upgrade:
 *  - a greeting header on the page ground (`content.ground`) becomes the
 *    title in greeting mode with its switches, at its own place and size;
 *  - any other dashboard gets the title at the top, the column count wide
 *    and two rows high, in description mode (the old page header line), and
 *    every other widget moves down by two rows.
 * Idempotent: a dashboard that has its title is skipped. It writes no version.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TitlePlacementService builds the title placement and its content.
 *
 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
 */
class MoveTitleIntoGrid implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection         $db         Lists every dashboard.
	 * @param DashboardMapper       $dashboards The dashboards.
	 * @param WidgetPlacementMapper $placements The widget placements.
	 * @param LoggerInterface       $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly DashboardMapper $dashboards,
		private readonly WidgetPlacementMapper $placements,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the human-readable name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
	 */
	#[\Override]
	public function getName(): string {
		return 'Put the title of every dashboard into its grid';
	}//end getName()

	/**
	 * Run the step. A failing dashboard is a warning and does not stop the others.
	 *
	 * @param IOutput $output Migration output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-title-widget/specs/dashboard-title-widget/spec.md#requirement-existing-dashboards-get-the-title-widget-on-upgrade-req-ttl-008
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$ids = $this->dashboardIds();
		} catch (Throwable $e) {
			$this->logger->warning(message: '[MoveTitleIntoGrid] could not read the dashboards: ' . $e->getMessage());
			$output->warning(message: 'The dashboards did not get their title widget: ' . $e->getMessage());
			return;
		}

		$changed = 0;
		foreach ($ids as $id) {
			try {
				$changed += $this->repair(dashboardId: $id);
			} catch (Throwable $e) {
				$this->logger->warning(message: '[MoveTitleIntoGrid] dashboard {id}: ' . $e->getMessage(), context: ['id' => $id]);
			}
		}

		$output->info(message: sprintf('%d dashboard(s) got their title widget.', $changed));
	}//end run()

	/**
	 * Give one dashboard its title; 1 when it got one, else 0.
	 *
	 * @param int $dashboardId The dashboard.
	 *
	 * @return int
	 */
	private function repair(int $dashboardId): int {
		$placements = $this->placements->findByDashboardId(dashboardId: $dashboardId);
		$ground     = null;
		foreach ($placements as $placement) {
			if ($placement->isTitleWidget() === true) {
				return 0;
			}

			if ($ground === null && TitlePlacementService::isGroundHeader(placement: $placement) === true) {
				$ground = $placement;
			}
		}

		$now = (new DateTime())->format(format: 'Y-m-d H:i:s');
		if ($ground !== null) {
			TitlePlacementService::convertGroundHeader(header: $ground, now: $now);
			$this->placements->update(entity: $ground);
			return 1;
		}

		$dashboard = $this->dashboards->find(id: $dashboardId);
		foreach ($placements as $placement) {
			$placement->setGridY((int) $placement->getGridY() + TitlePlacementService::HEIGHT);
			$placement->setUpdatedAt($now);
			$this->placements->update(entity: $placement);
		}

		$this->placements->insert(
			entity: TitlePlacementService::newTitle(
				dashboardId: $dashboardId,
				columns: max(1, (int) $dashboard->getGridColumns()),
				content: TitlePlacementService::content(subline: TitlePlacementService::SUBLINE_DESCRIPTION),
				now: $now
			)
		);

		return 1;
	}//end repair()

	/**
	 * Every dashboard and template id.
	 *
	 * @return list<int>
	 */
	private function dashboardIds(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from(from: 'launchpad_dashboards')->orderBy(sort: 'id', order: 'ASC');
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return array_map(intval(...), array_column($rows, 'id'));
	}//end dashboardIds()
}//end class
