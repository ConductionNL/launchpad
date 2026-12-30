<?php

/**
 * VisibleDashboards
 *
 * The visible-dashboard list the Workspace render reads once: resolving the
 * opened dashboard can hand a first-time user their copy of an admin template
 * (REQ-TMPL-019), which a list read before it does not hold.
 *
 * @category Controller
 * @package  OCA\LaunchPad\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-019-a-member-is-shown-their-template-on-the-first-visit
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Controller;

/**
 * Keeps the visible list when it holds the opened dashboard, else reads it again.
 *
 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-019-a-member-is-shown-their-template-on-the-first-visit
 */
final class VisibleDashboards {

	/**
	 * The visible list that holds the opened dashboard.
	 *
	 * @param array      $visible The visible dashboards as read before resolving.
	 * @param array|null $active  The opened dashboard as resolved, or null.
	 * @param callable(): array $read Reads the visible dashboards.
	 *
	 * @return array The list as given when it holds the opened dashboard (or nothing opened), else a new read.
	 *
	 * @spec openspec/specs/admin-templates/spec.md#requirement-req-tmpl-019-a-member-is-shown-their-template-on-the-first-visit
	 */
	public static function holding(array $visible, ?array $active, callable $read): array {
		if ($active === null) {
			return $visible;
		}

		$uuid = (string)$active['dashboard']->getUuid();
		foreach ($visible as $entry) {
			if ((string)$entry['dashboard']->getUuid() === $uuid) {
				return $visible;
			}
		}

		return $read();
	}//end holding()

	/**
	 * The id of the visible dashboard a `dashboards/<id or uuid>` address names
	 * (REQ-ROUTE-003), so the first load opens it instead of the default
	 * dashboard followed by a switch.
	 *
	 * @param string     $deepLink The path from the URL.
	 * @param array|null $visible  The visible dashboards when already read, or null.
	 * @param callable(): array $read Reads the visible dashboards; called only for an address when none were given.
	 *
	 * @return int|null The dashboard id; null for any other path or an id or uuid the caller cannot see.
	 *
	 * @spec openspec/changes/deep-link-address-in-first-load/tasks.md#task-1
	 */
	public static function addressed(string $deepLink, ?array $visible, callable $read): ?int {
		$match = [];
		if (preg_match(pattern: '#^dashboards/([^/]+)$#', subject: $deepLink, matches: $match) !== 1) {
			return null;
		}

		$ref = $match[1];
		foreach ($visible ?? $read() as $entry) {
			$dashboard = $entry['dashboard'];
			if ((string)$dashboard->getUuid() === $ref || (string)$dashboard->getId() === $ref) {
				return (int)$dashboard->getId();
			}
		}

		return null;
	}//end addressed()
}//end class
