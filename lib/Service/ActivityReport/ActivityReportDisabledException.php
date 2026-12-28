<?php

/**
 * ActivityReportDisabledException
 *
 * The refusal that activity reporting is switched off (REQ-DWMS-005).
 *
 * @category Exception
 * @package  OCA\LaunchPad\Service\ActivityReport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service\ActivityReport;

/**
 * An activity report refused because activity reporting is switched off.
 *
 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/specs/dashboards-and-who-may-see-them/spec.md#requirement-req-dwms-005-activity-reporting-names-its-purpose
 */
class ActivityReportDisabledException extends ActivityReportRefusedException {

	/**
	 * Whether the refusal is that activity reporting is off.
	 *
	 * @return bool Always true.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-4.4
	 */
	#[\Override]
	public function isDisabled(): bool {
		return true;
	}//end isDisabled()
}//end class
