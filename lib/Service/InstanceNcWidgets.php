<?php

/**
 * InstanceNcWidgets
 *
 * A screen or public link leaves out a Nextcloud widget the instance does not
 * have, as the dashboard page does (REQ-WDG-074), so the screen still shows
 * the same widgets at the same place as the page (REQ-KIOSK-001).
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
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCP\Dashboard\IManager;

/**
 * The instance's Nextcloud widget registry as a catalogue for
 * {@see UnavailableNcWidgets}. A screen has no signed-in reader, so no role
 * allow-list applies: only a widget whose app is missing is left out.
 *
 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
 */
class InstanceNcWidgets {
	/**
	 * Constructor.
	 *
	 * @param IManager $dashboards Nextcloud's dashboard widget registry.
	 */
	public function __construct(
		private readonly IManager $dashboards,
	) {
	}//end __construct()

	/**
	 * The serialised placements without the Nextcloud widgets the instance
	 * does not have, the rest of each such row widened to fill it.
	 *
	 * @param list<array<string, mixed>> $placements The serialised placements.
	 *
	 * @return list<array<string, mixed>> The placements a screen shows.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UnavailableNcWidgets is the one stateless rule the page and the first paint share.
	 *
	 * @spec openspec/specs/widgets/spec.md#requirement-a-nextcloud-widget-whose-app-is-missing-is-left-out-outside-edit-mode-req-wdg-074
	 */
	public function without(array $placements): array {
		$catalogue = [];
		foreach (array_keys($this->dashboards->getWidgets()) as $id) {
			$catalogue[] = ['id' => (string) $id];
		}

		return UnavailableNcWidgets::without(placements: $placements, catalogue: $catalogue);
	}//end without()
}//end class
