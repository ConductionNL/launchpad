<?php

/**
 * AdminPageStateBuilder
 *
 * The initial-state builder of the admin settings page: the shared contract
 * of {@see InitialStateBuilder} plus the page's own optional keys, the tabs
 * the viewer may open (REQ-ADM-034) and the running app version its version
 * card reads (REQ-ADM-032).
 *
 * @category  Service
 * @package   OCA\LaunchPad\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-delegated-admin-settings-per-area-req-adm-034
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

/**
 * Initial state of the admin settings page.
 *
 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-delegated-admin-settings-per-area-req-adm-034
 */
class AdminPageStateBuilder extends InitialStateBuilder {
	/**
	 * The tabs the viewer may open and the app version.
	 *
	 * @param list<string> $tabs    Tab ids, in the page's order.
	 * @param string       $version The app version.
	 *
	 * @return self For chaining.
	 *
	 * @spec openspec/changes/archive/2026-11-28-admin-page-in-nextcloud-settings/specs/admin-settings/spec.md#requirement-delegated-admin-settings-per-area-req-adm-034
	 */
	public function setAdminPage(array $tabs, string $version): self {
		$this->values['adminTabs'] = $tabs;
		$this->values['version']   = $version;
		return $this;
	}//end setAdminPage()

	/**
	 * The numbers on the admin page's tab pills, keyed by tab id. An empty
	 * set reaches the page as `[]` (Nextcloud's initial state refuses a
	 * plain object); the page reads either shape.
	 *
	 * @param array<string, int> $counts Tab id to count.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-admin-settings-ui-req-aset-008
	 */
	public function setAdminTabCounts(array $counts): self {
		$this->values['adminTabCounts'] = $counts;
		return $this;
	}//end setAdminTabCounts()

	/**
	 * The API reads the page makes as it mounts, as `[{path, params, data}]`
	 * (see {@see \OCA\LaunchPad\Settings\AdminApiReads}): the browser answers
	 * each of those GETs once from the page instead of asking. Optional key;
	 * left out when there is none.
	 *
	 * @param list<array{path: string, params: array<string, mixed>, data: mixed}> $reads The reads.
	 *
	 * @return self For chaining.
	 *
	 * @spec openspec/changes/archive/2026-12-12-admin-page-carries-its-first-reads/specs/admin-settings/spec.md
	 */
	public function setAdminApiReads(array $reads): self {
		if ($reads !== []) {
			$this->values['adminApiReads'] = $reads;
		}

		return $this;
	}//end setAdminApiReads()
}//end class
