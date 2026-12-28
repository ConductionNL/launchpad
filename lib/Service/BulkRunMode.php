<?php
/**
 * BulkRunMode
 *
 * How a bulk delete, move or reindex runs: as a preview or for real, and
 * for a delete whether it recurses into child dashboards (REQ-BULK-001,
 * REQ-BULK-002, REQ-BULK-004).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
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

namespace OCA\LaunchPad\Service;

/**
 * The preview and cascade choices of one bulk run. The default is a real
 * run; callers state both choices.
 *
 * @spec openspec/specs/dashboard-bulk-operations/spec.md
 */
final class BulkRunMode {

	/**
	 * Constructor
	 *
	 * @param bool $dryRun  When true, preview only.
	 * @param bool $cascade When true, a delete recurses into child dashboards.
	 */
	public function __construct(
		public readonly bool $dryRun,
		public readonly bool $cascade,
	) {
	}//end __construct()
}//end class
