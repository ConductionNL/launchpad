<?php

/**
 * DashboardChangedEvent
 *
 * @category  Event
 * @package   OCA\LaunchPad\Event
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2027 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Event;

use OCP\EventDispatcher\Event;

/**
 * A dashboard was saved (name, description, look) or its public links changed.
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
 */
final class DashboardChangedEvent extends Event {

	/**
	 * Constructor.
	 *
	 * @param string   $dashboardUuid The dashboard's uuid.
	 * @param int|null $dashboardId   The dashboard's id, when known.
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function __construct(
		public readonly string $dashboardUuid,
		public readonly ?int $dashboardId=null,
	) {
		parent::__construct();
	}//end __construct()
}//end class
