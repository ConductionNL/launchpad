<?php

/**
 * DashboardReferenceCache
 *
 * Drops every cached reference card of one dashboard.
 *
 * @category  Reference
 * @package   OCA\LaunchPad\Reference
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

namespace OCA\LaunchPad\Reference;

use OCA\LaunchPad\Db\DashboardMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\Collaboration\Reference\IReferenceManager;

/**
 * A dashboard's cards are cached under one prefix per dashboard key: its
 * uuid for the hash and uuid links, its numeric id for `/dashboards/<id>`.
 * Invalidation drops both, for every viewer and every share token.
 *
 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
 */
class DashboardReferenceCache {
	/**
	 * Cache prefix of a dashboard's cards, followed by its uuid or id.
	 *
	 * @var string
	 */
	public const CACHE_PREFIX = 'launchpad/dashboard/';

	/**
	 * Constructor.
	 *
	 * @param IReferenceManager $references Nextcloud's reference cache.
	 * @param DashboardMapper   $dashboards Finds the uuid of a dashboard known by id.
	 */
	public function __construct(
		private readonly IReferenceManager $references,
		private readonly DashboardMapper $dashboards,
	) {
	}//end __construct()

	/**
	 * Drop the cards of a dashboard known by uuid and, when given, id.
	 *
	 * @param string   $uuid        The dashboard uuid.
	 * @param int|null $dashboardId The dashboard id, when known.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function invalidate(string $uuid, ?int $dashboardId): void {
		foreach ([$uuid, (string)$dashboardId] as $key) {
			if ($key !== '') {
				$this->references->invalidateCache(cachePrefix: self::CACHE_PREFIX . $key);
			}
		}
	}//end invalidate()

	/**
	 * Drop the cards of a dashboard known by id only.
	 *
	 * @param int $dashboardId The dashboard id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-reference-cards/specs/dashboard-references/spec.md#requirement-req-ref-005-cards-are-cached-per-viewer-and-dropped-on-change
	 */
	public function invalidateById(int $dashboardId): void {
		$uuid = '';
		try {
			$uuid = (string)$this->dashboards->find(id: $dashboardId)->getUuid();
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			// Gone already: only the id-keyed cards remain to drop.
		}

		$this->invalidate(uuid: $uuid, dashboardId: $dashboardId);
	}//end invalidateById()
}//end class
