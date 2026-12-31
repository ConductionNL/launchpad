<?php

/**
 * Which announcement keys a user is in the audience of, in one pass.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\LaunchPad\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Service;

use OCA\LaunchPad\Db\Dashboard;
use OCA\LaunchPad\Db\DashboardMapper;
use OCA\LaunchPad\Db\DashboardShare;
use OCA\LaunchPad\Db\DashboardShareMapper;
use OCA\LaunchPad\Db\WidgetPlacement;
use OCA\LaunchPad\Db\WidgetPlacementMapper;

/**
 * Answers, for many announcement keys at once, whether a user is addressed by each.
 *
 * @spec openspec/specs/dashboard-acknowledgements/spec.md#requirement-req-ack-004-admin-read-receipt-report-scoped-to-the-audience
 */
class AddressedAnnouncements {

	/**
	 * Constructor.
	 *
	 * @param WidgetPlacementMapper $placementMapper Placements by announcement key.
	 * @param DashboardMapper       $dashboardMapper The dashboards holding the placements.
	 * @param DashboardShareMapper  $shareMapper     The shares of the personal dashboards among them.
	 * @param PlacementAudience     $audience        Resolves the live audience of the placements.
	 */
	public function __construct(
		private readonly WidgetPlacementMapper $placementMapper,
		private readonly DashboardMapper $dashboardMapper,
		private readonly DashboardShareMapper $shareMapper,
		private readonly PlacementAudience $audience,
	) {
	}//end __construct()

	/**
	 * Whether the user is in the audience of each announcement key.
	 *
	 * @param list<string> $keys   The announcement keys.
	 * @param string       $userId The user.
	 *
	 * @return array<string, bool> Per key, whether the user is in its audience.
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function among(array $keys, string $userId): array {
		if ($keys === []) {
			return [];
		}

		$byKey    = $this->placementsByKey(keys: $keys);
		$holders  = $this->holdersOf(placements: array_merge([], ...array_values($byKey)));
		$addressed = [];
		foreach ($keys as $key) {
			$placements      = ($byKey[$key] ?? []);
			$audience        = ($placements === []) ? [] : $this->audienceOf(placements: $placements, holders: $holders);
			$addressed[$key] = in_array(needle: $userId, haystack: $audience, strict: true);
		}

		return $addressed;
	}//end among()

	/**
	 * The placements of the keys, grouped by announcement key.
	 *
	 * @param list<string> $keys The announcement keys.
	 *
	 * @return array<string, list<WidgetPlacement>> Placements per key.
	 */
	private function placementsByKey(array $keys): array {
		$byKey = [];
		foreach ($this->placementMapper->findByAnnouncementKeys(announcementKeys: $keys) as $placement) {
			$byKey[(string)$placement->getAnnouncementKey()][] = $placement;
		}

		return $byKey;
	}//end placementsByKey()

	/**
	 * The live audience of the placements of one key, read from the dashboards already loaded.
	 *
	 * @param WidgetPlacement[]                                                                           $placements The placements sharing the key.
	 * @param array{dashboards: array<int, Dashboard>, shares: array<int, list<DashboardShare>>} $holders    Their dashboards and shares.
	 *
	 * @return array<int, string> Sorted, de-duplicated user ids.
	 */
	private function audienceOf(array $placements, array $holders): array {
		$dashboards = array_map(
			static fn (WidgetPlacement $placement): ?Dashboard => ($holders['dashboards'][(int)$placement->getDashboardId()] ?? null),
			$placements
		);

		return $this->audience->resolve(dashboards: $dashboards, holders: $holders);
	}//end audienceOf()

	/**
	 * The dashboards holding the placements, by id, and the shares of the
	 * personal ones among them, by dashboard id, in one read each.
	 *
	 * @param WidgetPlacement[] $placements The placements.
	 *
	 * @return array{dashboards: array<int, Dashboard>, shares: array<int, list<DashboardShare>>}
	 */
	private function holdersOf(array $placements): array {
		$dashboards = [];
		$ids = array_map(static fn (WidgetPlacement $placement): int => (int)$placement->getDashboardId(), $placements);
		foreach ($this->dashboardMapper->findByIds(ids: $ids) as $dashboard) {
			$dashboards[(int)$dashboard->getId()] = $dashboard;
		}

		$personal = array_keys(array_filter($dashboards, static fn (Dashboard $dashboard): bool => $dashboard->getType() === Dashboard::TYPE_USER));
		$shares = array_fill_keys($personal, []);
		foreach ($this->shareMapper->findByDashboardIds(dashboardIds: $personal) as $share) {
			$shares[(int)$share->getDashboardId()][] = $share;
		}

		return ['dashboards' => $dashboards, 'shares' => $shares];
	}//end holdersOf()
}//end class
