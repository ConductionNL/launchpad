<?php

/**
 * VersionStores
 *
 * Where dashboard versions are stored: the version, dashboard and placement mappers and the
 * database.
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
 * @spec openspec/specs/dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardTranslationMapper;
use OCA\LaunchPad\Db\DashboardVersionMapper;
use OCA\LaunchPad\Db\WidgetPlacementMapper;
use OCP\IDBConnection;
use Throwable;

/**
 * Where dashboard versions are stored: the version, dashboard and placement mappers and the
 * database.
 *
 * @spec openspec/specs/dashboards/spec.md
 */
class VersionStores {
	/**
	 * Constructor.
	 *
	 * @param DashboardVersionMapper $versionMapper Version row mapper.
	 * @param DashboardMapper        $dashboardMapper Dashboard row mapper.
	 * @param WidgetPlacementMapper  $placementMapper Widget placement mapper (drives snapshot payload assembly).
	 * @param IDBConnection|null     $db DB connection used to wrap restoreVersion in a transaction (WF1 fix).
	 *                                   Nullable for backwards-compat with existing test doubles.
	 */
	public function __construct(
		public readonly DashboardVersionMapper $versionMapper,
		public readonly DashboardMapper $dashboardMapper,
		public readonly WidgetPlacementMapper $placementMapper,
		public readonly ?IDBConnection $db=null,
	) {
	}//end __construct()

	/**
	 * The language variants of a dashboard, as a snapshot carries them, so a
	 * version holds the dashboard in every language (publication-is-a-version).
	 * Empty without a database or when the variants cannot be read.
	 *
	 * @param Dashboard $dashboard The dashboard.
	 *
	 * @return array<int, array<string, string|bool|null>> The variants: language, name, description,
	 *                                                   widgetTreeJson, isPrimary.
	 *
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	public function translationsOf(Dashboard $dashboard): array {
		$mapper = $this->translationMapper();
		$uuid   = (string)$dashboard->getUuid();
		if ($mapper === null || $uuid === '') {
			return [];
		}

		try {
			$rows = $mapper->findByDashboardUuid(dashboardUuid: $uuid);
		} catch (Throwable) {
			return [];
		}

		$variants = [];
		foreach ($rows as $row) {
			$variants[] = [
				'language' => $row->getLanguageCode(),
				'name' => $row->getName(),
				'description' => $row->getDescription(),
				'widgetTreeJson' => $row->getWidgetTreeJson(),
				'isPrimary' => (bool)$row->getIsPrimary(),
			];
		}

		return $variants;
	}//end translationsOf()

	/**
	 * The translations mapper, on the same database.
	 *
	 * @return DashboardTranslationMapper|null The mapper, or null without a database.
	 *
	 * @spec openspec/changes/publication-is-a-version/specs/dashboards/spec.md#requirement-exactly-one-version-of-a-dashboard-is-published-req-pub-001
	 */
	protected function translationMapper(): ?DashboardTranslationMapper {
		if ($this->db === null) {
			return null;
		}

		return new DashboardTranslationMapper(db: $this->db);
	}//end translationMapper()
}//end class
