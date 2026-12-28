<?php
/**
 * WorkingDayLayout
 *
 * How the start page's working-day row is laid out.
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
 * The working day's heading description, the seeds before the calendar, and
 * the width and first column of the calendar; recent work follows the calendar
 * at the same width.
 *
 * @spec openspec/specs/default-widget-bundle/spec.md#requirement-req-dwb-008-the-start-page-is-the-vandaag-layout
 */
final class WorkingDayLayout {

	/**
	 * Constructor.
	 *
	 * @param string                           $heading The heading's description.
	 * @param array<int, array<string, mixed>> $lead    Seeds placed before the calendar.
	 * @param int                              $width   The width of the calendar and of recent work.
	 * @param int                              $column  The calendar's first column.
	 */
	public function __construct(
		public readonly string $heading,
		public readonly array $lead,
		public readonly int $width,
		public readonly int $column,
	) {
	}//end __construct()
}//end class
