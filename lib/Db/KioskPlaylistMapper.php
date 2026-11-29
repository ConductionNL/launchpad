<?php

/**
 * KioskPlaylistMapper
 *
 * QBMapper for launchpad_kiosk_playlists. Covers token lookup (active-only),
 * per-creator listing, admin listing, and soft-revoke. The computed public
 * URL is hydrated onto every returned entity via IURLGenerator.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\LaunchPad\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;
use OCP\IURLGenerator;

/**
 * Mapper for KioskPlaylist entities.
 *
 * @extends QBMapper<KioskPlaylist>
 *
 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
 */
class KioskPlaylistMapper extends QBMapper {
	use ColumnMatchQueries;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 * @param IURLGenerator $urlGenerator URL generator for computing kiosk URLs.
	 */
	public function __construct(
		IDBConnection $db,
		private readonly IURLGenerator $urlGenerator,
	) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_kiosk_playlists',
			entityClass: KioskPlaylist::class
		);
	}//end __construct()

	/**
	 * Populate the computed URL on a playlist entity.
	 *
	 * @param KioskPlaylist $playlist The playlist to hydrate.
	 *
	 * @return KioskPlaylist The same playlist with URL set.
	 */
	private function hydrateUrl(KioskPlaylist $playlist): KioskPlaylist {
		if ($playlist->getToken() !== null) {
			$playlist->setUrl(
				$this->urlGenerator->linkToRouteAbsolute(
					routeName: 'launchpad.kiosk.render',
					arguments: ['token' => $playlist->getToken()]
				)
			);
		}

		return $playlist;
	}//end hydrateUrl()

	/**
	 * Insert a playlist and return it with its computed URL, so the create
	 * response carries it (REQ-KIOSK-002).
	 *
	 * @param KioskPlaylist $entity The playlist.
	 *
	 * @return KioskPlaylist The stored playlist.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		return $this->hydrateUrl(playlist: parent::insert(entity: $entity));
	}//end insert()

	/**
	 * Update a playlist and return it with its computed URL.
	 *
	 * @param KioskPlaylist $entity The playlist.
	 *
	 * @return KioskPlaylist The stored playlist.
	 *
	 * @spec openspec/specs/dashboard-kiosk-mode/spec.md
	 */
	#[\Override]
	public function update(Entity $entity): Entity {
		return $this->hydrateUrl(playlist: parent::update(entity: $entity));
	}//end update()

	/**
	 * Find an active (non-revoked) playlist by its unique token.
	 *
	 * @param string $token The playlist token.
	 *
	 * @return KioskPlaylist
	 *
	 * @throws DoesNotExistException When no active playlist matches the token.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
	 */
	public function findByToken(string $token): KioskPlaylist {
		$qb = $this->selectWhere(match: ['token' => $token]);
		$qb->andWhere($qb->expr()->isNull(x: 'revoked_at'));

		// @phpstan-ignore-next-line
		$playlist = $this->findEntity(query: $qb);
		return $this->hydrateUrl(playlist: $playlist);
	}//end findByToken()

	/**
	 * Find an active playlist by its primary key.
	 *
	 * @param int $id The playlist primary key.
	 *
	 * @return KioskPlaylist
	 *
	 * @throws DoesNotExistException When no active playlist matches the id.
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
	 */
	public function findById(int $id): KioskPlaylist {
		$qb = $this->selectWhere(match: ['id' => $id]);
		$qb->andWhere($qb->expr()->isNull(x: 'revoked_at'));

		// @phpstan-ignore-next-line
		$playlist = $this->findEntity(query: $qb);
		return $this->hydrateUrl(playlist: $playlist);
	}//end findById()

	/**
	 * Find the active screen link of a dashboard (REQ-KIOSK-006): the
	 * newest playlist marked with that dashboard that is not revoked.
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return KioskPlaylist|null The screen link, or null when there is none.
	 *
	 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-1
	 */
	public function findActiveScreenLink(string $dashboardUuid): ?KioskPlaylist {
		$qb = $this->selectWhere(match: ['screen_dashboard_uuid' => $dashboardUuid]);
		$qb->andWhere($qb->expr()->isNull(x: 'revoked_at'))
			->orderBy(sort: 'id', order: 'DESC')
			->setMaxResults(maxResults: 1);

		$found = $this->findEntities(query: $qb);
		if ($found === []) {
			return null;
		}

		return $this->hydrateUrl(playlist: $found[0]);
	}//end findActiveScreenLink()

	/**
	 * Soft-revoke every active screen link of a dashboard, when the
	 * dashboard is deleted (REQ-KIOSK-006).
	 *
	 * @param string $dashboardUuid The dashboard UUID.
	 *
	 * @return int The number of screen links revoked.
	 *
	 * @spec openspec/changes/archive/2026-11-27-dashboard-show-on-a-screen/tasks.md#task-3
	 */
	public function revokeScreenLinksOf(string $dashboardUuid): int {
		$qb = $this->updateWhere(
			set: ['revoked_at' => $this->now()],
			match: ['screen_dashboard_uuid' => $dashboardUuid]
		);
		$qb->andWhere($qb->expr()->isNull(x: 'revoked_at'));

		return $qb->executeStatement();
	}//end revokeScreenLinksOf()

	/**
	 * Find all active playlists created by a given user.
	 *
	 * @param string $createdBy The creator user ID.
	 *
	 * @return KioskPlaylist[]
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
	 */
	public function findByCreator(string $createdBy): array {
		$qb = $this->selectWhere(match: ['created_by' => $createdBy]);
		$qb->andWhere($qb->expr()->isNull(x: 'revoked_at'))
			->orderBy(sort: 'created_at', order: 'DESC');

		$playlists = $this->findEntities(query: $qb);
		return array_map(
			callback: fn (KioskPlaylist $playlist) => $this->hydrateUrl(playlist: $playlist),
			array: $playlists
		);
	}//end findByCreator()

	/**
	 * Find all active playlists (admin scope).
	 *
	 * @return KioskPlaylist[]
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
	 */
	public function findAllActive(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(from: $this->getTableName())
			->where($qb->expr()->isNull(x: 'revoked_at'))
			->orderBy(sort: 'created_at', order: 'DESC');

		$playlists = $this->findEntities(query: $qb);
		return array_map(
			callback: fn (KioskPlaylist $playlist) => $this->hydrateUrl(playlist: $playlist),
			array: $playlists
		);
	}//end findAllActive()

	/**
	 * Soft-revoke a playlist by setting revokedAt to now.
	 *
	 * Idempotent: if revokedAt is already set, this is a no-op.
	 *
	 * @param int $id The playlist primary key.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-kiosk-mode/tasks.md#task-2
	 */
	public function softRevoke(int $id): void {
		$qb = $this->updateWhere(set: ['revoked_at' => $this->now()], match: ['id' => $id]);
		$qb->andWhere($qb->expr()->isNull(x: 'revoked_at'));

		$qb->executeStatement();
	}//end softRevoke()
}//end class
