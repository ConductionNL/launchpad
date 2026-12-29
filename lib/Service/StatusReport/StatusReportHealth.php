<?php

/**
 * StatusReportHealth
 *
 * Rates how a body of work is going from its computed figures.
 *
 * @category Service
 * @package  OCA\LaunchPad\Service\StatusReport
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

namespace OCA\LaunchPad\Service\StatusReport;

/**
 * The health rating of StatusReportService: off track, at risk or on track.
 *
 * Needs the using class's `NEAR_DAYS` and `NEAR_DONE` constants.
 */
trait StatusReportHealth {

	/**
	 * The rating the figures give.
	 *
	 * Off track: the deadline passed with items open, or more than a quarter of the open items are overdue.
	 * At risk: any item is overdue, or the deadline is within NEAR_DAYS days with less than NEAR_DONE percent closed.
	 * On track otherwise.
	 *
	 * @param array<string,int|null> $figures The figures.
	 *
	 * @return string One of HEALTH.
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.2
	 */
	public static function health(array $figures): string {
		if (self::isOffTrack(figures: $figures) === true) {
			return 'off-track';
		}

		if (self::isAtRisk(figures: $figures) === true) {
			return 'at-risk';
		}

		return 'on-track';
	}//end health()

	/**
	 * Off track: the deadline passed with items open, or more than a quarter
	 * of the open items are overdue.
	 *
	 * @param array<string,int|null> $figures The figures.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.2
	 */
	private static function isOffTrack(array $figures): bool {
		$days = $figures['daysToDeadline'];
		return ($days !== null && $days < 0 && $figures['open'] > 0) || ($figures['overdue'] * 4) > $figures['open'];
	}//end isOffTrack()

	/**
	 * At risk: any item is overdue, or the deadline is within NEAR_DAYS days
	 * with less than NEAR_DONE percent closed and items open.
	 *
	 * @param array<string,int|null> $figures The figures.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-19-dashboards-and-who-may-see-them/tasks.md#task-3.2
	 */
	private static function isAtRisk(array $figures): bool {
		$days = $figures['daysToDeadline'];
		return $figures['overdue'] > 0
			|| ($days !== null && $days <= self::NEAR_DAYS && $figures['percentClosed'] < self::NEAR_DONE && $figures['open'] > 0);
	}//end isAtRisk()
}//end trait
