<?php

/**
 * UserDeletionMappers
 *
 * The three mappers the user-deletion cascade reads and deletes through,
 * bundled so the listener's constructor stays short.
 *
 * @category  Listener
 * @package   OCA\LaunchPad\Listener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Listener;

use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;

/**
 * The share, dashboard and placement mappers of the user-deletion cascade.
 *
 * @spec openspec/specs/dashboard-cascade-events/spec.md
 */
final class UserDeletionMappers {
	/**
	 * Constructor.
	 *
	 * @param DashboardShareMapper  $shares     The share mapper.
	 * @param DashboardMapper       $dashboards The dashboard mapper.
	 * @param WidgetPlacementMapper $placements The placement mapper.
	 */
	public function __construct(
		public readonly DashboardShareMapper $shares,
		public readonly DashboardMapper $dashboards,
		public readonly WidgetPlacementMapper $placements,
	) {
	}//end __construct()
}//end class
