<?php

/**
 * SeedPlacementBuilder
 *
 * Builds the placements of a seeded dashboard from their payloads, with the
 * read receipt a payload asks for.
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 * @spec      openspec/specs/demo-data-showcases/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\WidgetPlacement;

/**
 * Turns seed placement payloads into placements.
 *
 * @spec openspec/specs/demo-data-showcases/spec.md
 */
class SeedPlacementBuilder {

	/**
	 * Builds placements from payloads, the same way showcases and imports do.
	 *
	 * @var PlacementPayloadHydrator
	 */
	private readonly PlacementPayloadHydrator $hydrator;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->hydrator = new PlacementPayloadHydrator();
	}//end __construct()

	/**
	 * A placement for a payload, with its read receipt when the payload asks
	 * for one. A relative deadline (`+4 days`) resolves against the run time.
	 *
	 * @param integer              $dashboardId The dashboard id.
	 * @param array<string, mixed> $payload     The placement payload.
	 *
	 * @return WidgetPlacement The placement, not yet persisted.
	 *
	 * @spec openspec/specs/demo-data-showcases/spec.md
	 */
	public function placementFor(int $dashboardId, array $payload): WidgetPlacement {
		return $this->hydrator->applyAcknowledgement(
			placement: $this->hydrator->hydrate(dashboardId: $dashboardId, payload: $payload),
			payload: $payload
		);
	}//end placementFor()
}//end class
