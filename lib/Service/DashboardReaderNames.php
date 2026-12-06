<?php

/**
 * DashboardReaderNames
 *
 * Names a list of dashboards in the reader's language, from the per-language
 * variants in oc_launchpad_dash_translations (REQ-DASH-045,
 * dashboard-language-content).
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

use OCA\LaunchPad\Db\DashboardTranslationMapper;

/**
 * The names of several dashboards in one reader's language, in one query.
 *
 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
 */
class DashboardReaderNames {
	/**
	 * Constructor.
	 *
	 * @param DashboardTranslationMapper $translationMapper The per-language variants.
	 */
	public function __construct(
		private readonly DashboardTranslationMapper $translationMapper,
	) {
	}//end __construct()

	/**
	 * The names of several dashboards in a reader's language, by dashboard
	 * UUID; a dashboard without a filled name in that language is left out,
	 * so its own (primary) name stays.
	 *
	 * @param list<string> $dashboardUuids The dashboard UUIDs.
	 * @param string       $language       The reader's raw language.
	 *
	 * @return array<string, string> The names by UUID.
	 *
	 * @spec openspec/specs/dashboard-language-content/spec.md#requirement-req-dash-045-the-dashboard-list-names-each-dashboard-in-the-readers-language
	 */
	public function namesInLanguage(array $dashboardUuids, string $language): array {
		$names = [];
		foreach ($this->translationMapper->findByDashboardUuidsAndLanguage(dashboardUuids: $dashboardUuids, languageCode: $language) as $row) {
			$name = trim((string)$row->getName());
			if ($name !== '') {
				$names[(string)$row->getDashboardUuid()] = $name;
			}
		}

		return $names;
	}//end namesInLanguage()
}//end class
