<?php

/**
 * ImportedDashboardWriter
 *
 * Validates the dashboards read from an export archive and stores each one
 * with its placements, in a transaction of its own, so one bad dashboard
 * cannot poison the batch (REQ-EXIM-011).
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

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stores the dashboards of an import batch and reports why one is skipped.
 *
 * @spec openspec/specs/dashboard-export-import/spec.md
 */
class ImportedDashboardWriter {

	/**
	 * Internal payload key holding the UUID an archive gave a dashboard.
	 *
	 * @var string
	 */
	public const KEY_SOURCE_UUID = DashboardImportChecks::KEY_SOURCE_UUID;

	/**
	 * Validates payloads and words their errors.
	 *
	 * @var DashboardImportChecks
	 */
	private readonly DashboardImportChecks $checks;

	/**
	 * Inserts one dashboard with its placements.
	 *
	 * @var ImportedDashboardInserter
	 */
	private readonly ImportedDashboardInserter $inserter;

	/**
	 * Constructor.
	 *
	 * @param DashboardMapper            $dashboardMapper Dashboard data mapper.
	 * @param WidgetPlacementMapper      $placementMapper Widget placement mapper.
	 * @param IDBConnection              $db              Database connection.
	 * @param LoggerInterface            $logger          PSR-3 logger.
	 * @param TitlePlacementService|null $titles          Gives a new dashboard its title widget (REQ-TTL-002).
	 * @param MetadataFieldImport|null   $fields          Matches, creates and assigns metadata fields (REQ-EXIM-006).
	 */
	public function __construct(
		private readonly DashboardMapper $dashboardMapper,
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ?TitlePlacementService $titles = null,
		private readonly ?MetadataFieldImport $fields = null,
	) {
		$this->checks   = new DashboardImportChecks(fields: $fields, logger: $logger);
		$this->inserter = $this->newInserter();
	}//end __construct()

	/**
	 * The inserter that stores each dashboard of the batch with its placements.
	 *
	 * @return ImportedDashboardInserter
	 */
	private function newInserter(): ImportedDashboardInserter {
		return new ImportedDashboardInserter(
			dashboardMapper: $this->dashboardMapper,
			placementMapper: $this->placementMapper,
			logger: $this->logger,
			checks: $this->checks,
			titles: $this->titles,
			fields: $this->fields
		);
	}//end newInserter()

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
		return $this->checks->skipReason(payload: $payload);
	}//end skipReason()

	/**
	 * Persist a batch of remapped dashboards.
	 *
	 * Each dashboard runs in its own DB transaction so a single bad
	 * record cannot poison the batch (REQ-EXIM-011).
	 *
	 * @param array<int, array<string, mixed>> $dashboards Decoded dashboards.
	 * @param DashboardImportRun               $run        The batch: importing UID, preserve flag, tally.
	 *
	 * @return array{importedDashboardCount:int, skippedDashboardCount:int,
	 *               errors:array<int, array<string,mixed>>,
	 *               dashboards:array<int, array{sourceUuid:string, uuid:string, id:int}>}
	 *
	 * @spec openspec/specs/dashboard-export-import/spec.md
	 */
	public function importBatch(array $dashboards, DashboardImportRun $run): array {
		foreach ($dashboards as $payload) {
			$this->importOneDashboard(run: $run, payload: $payload);
		}

		return $run->summary();
	}//end importBatch()

	/**
	 * Import one dashboard of the batch, or record why it was skipped.
	 *
	 * @param DashboardImportRun   $run     The batch.
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return void
	 */
	private function importOneDashboard(DashboardImportRun $run, array $payload): void {
		$skipped = $this->checks->skipReason(payload: $payload);
		if ($skipped !== null) {
			$run->recordSkipped(error: $skipped);
			return;
		}

		$this->persistInTransaction(run: $run, payload: $payload);
	}//end importOneDashboard()

	/**
	 * Insert one dashboard in its own transaction, and record the outcome.
	 *
	 * @param DashboardImportRun   $run     The batch.
	 * @param array<string, mixed> $payload The decoded dashboard.
	 *
	 * @return void
	 */
	private function persistInTransaction(DashboardImportRun $run, array $payload): void {
		// The archive's UUID, not the one a remap may have minted: it is
		// what the admin can find in their file.
		$uuid = $this->checks->reportableUuid(payload: $payload);
		$this->db->beginTransaction();
		try {
			$persisted = $this->inserter->insert(run: $run, payload: $payload);
			$this->db->commit();
			$run->recordImported(sourceUuid: $uuid, persisted: $persisted);
		} catch (Throwable $e) {
			$this->db->rollBack();
			$run->recordSkipped(error: $this->checks->failedDashboardError(payload: $payload, exception: $e));
		}
	}//end persistInTransaction()
}//end class
