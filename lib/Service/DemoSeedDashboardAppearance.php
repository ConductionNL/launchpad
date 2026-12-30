<?php

/**
 * DemoSeedDashboardAppearance
 *
 * Writes the look, the hierarchies and the create action of a seeded
 * dashboard, validated the way the editors store them.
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
 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use InvalidArgumentException;
use OCA\LaunchPad\Db\Dashboard;
use RuntimeException;

/**
 * The appearance fields of a seeded dashboard.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DashboardLook and DashboardCreateAction are pure helpers of their arguments.
 */
class DemoSeedDashboardAppearance {
	/**
	 * Write the look, hierarchies and create action the definition names.
	 *
	 * @param Dashboard            $dashboard  The dashboard to fill.
	 * @param array<string, mixed> $definition The seed dashboard.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a hierarchy or the create action is invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-25-launchpad-demo-seed/specs/demo-data-showcases/spec.md
	 */
	public function apply(Dashboard $dashboard, array $definition): void {
		$this->applyLook(dashboard: $dashboard, definition: $definition);
		$this->applyHierarchies(dashboard: $dashboard, definition: $definition);
		$this->applyCreateAction(dashboard: $dashboard, definition: $definition);
	}//end apply()

	/**
	 * Write the seeded look onto a dashboard: its background colour, its own
	 * CSS and its conversation switch. Each is written only when the seed
	 * names it, so a seed without the key keeps the stored value.
	 *
	 * @param Dashboard            $dashboard  The dashboard.
	 * @param array<string, mixed> $definition The seed dashboard.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardLook::normaliseHex is a pure helper.
	 */
	private function applyLook(Dashboard $dashboard, array $definition): void {
		// Entity setters resolve through __call, which reads $args[0].
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		if (isset($definition['themeBackgroundColor']) === true) {
			$background = DashboardLook::normaliseHex(colour: (string)$definition['themeBackgroundColor'], field: 'themeBackgroundColor');
			$dashboard->setThemeBackgroundColor($background);
		}

		// The dashboard's own CSS (REQ-THM-003), cleaned and scoped to its
		// region exactly as the look editor stores it; only an explicit value
		// is written, so a seed without the key keeps the stored one.
		if (array_key_exists(key: 'customCss', array: $definition) === true) {
			$sanitiser = new CustomCssSanitiser();
			$result    = $sanitiser->sanitise(
				css: (string)$definition['customCss'],
				scope: $sanitiser->dashboardScope(uuid: (string)$dashboard->getUuid())
			);
			$stored = null;
			if ($result['css'] !== '') {
				$stored = $result['css'];
			}

			$dashboard->setCustomCss($stored);
		}

		// The dashboard's conversation switch (REQ-LEAF-006): only an explicit
		// value is written, so a seed without the key keeps the stored one.
		if (array_key_exists(key: 'conversationEnabled', array: $definition) === true) {
			$dashboard->setConversationEnabled((int)(bool)$definition['conversationEnabled']);
		}

		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
	}//end applyLook()
	/**
	 * Write the seed's drill-down hierarchies onto a dashboard, as the importer
	 * and the showcases do (REQ-CWF-011), so its filter bus names each level.
	 * Only an explicit value is written.
	 *
	 * @param Dashboard            $dashboard  The dashboard.
	 * @param array<string, mixed> $definition The seed dashboard.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the seed's hierarchies are not valid descriptors.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardHierarchies is a stateless validator.
	 *
	 * @spec openspec/changes/archive/2026-11-25-drill-down-cross-widget-filter/specs/cross-widget-filter/spec.md#requirement-req-cwf-011-a-dashboard-stores-its-hierarchies
	 */
	private function applyHierarchies(Dashboard $dashboard, array $definition): void {
		if (array_key_exists(key: 'hierarchies', array: $definition) === false) {
			return;
		}

		try {
			$dashboard->setHierarchiesArray((new DashboardHierarchies())->validated(value: $definition['hierarchies']));
		} catch (InvalidArgumentException $e) {
			throw new RuntimeException(message: 'Seed dashboard ' . (string)$definition['key'] . ': ' . $e->getMessage(), previous: $e);
		}
	}//end applyHierarchies()
	/**
	 * Write the seed's create action onto a dashboard: what its start page
	 * lets the reader create (REQ-DCA-002). Only an explicit value is
	 * written; null clears it.
	 *
	 * @param Dashboard            $dashboard  The dashboard.
	 * @param array<string, mixed> $definition The seed dashboard.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the seed's create action is not valid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DashboardCreateAction is a stateless validator.
	 *
	 * @spec openspec/changes/dashboard-create-action/specs/dashboard-create-action/spec.md#requirement-req-dca-002-a-demo-seed-names-each-start-pages-create-action
	 */
	private function applyCreateAction(Dashboard $dashboard, array $definition): void {
		if (array_key_exists(key: 'createAction', array: $definition) === false) {
			return;
		}

		try {
			$dashboard->setCreateActionArray(DashboardCreateAction::validated(value: $definition['createAction']));
		} catch (InvalidArgumentException $e) {
			throw new RuntimeException(message: 'Seed dashboard ' . (string)$definition['key'] . ': ' . $e->getMessage(), previous: $e);
		}
	}//end applyCreateAction()
}//end class
