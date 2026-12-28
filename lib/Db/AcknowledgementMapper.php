<?php

/**
 * AcknowledgementMapper
 *
 * Database mapper for Acknowledgement entities. Covers the local
 * `oc_launchpad_acknowledgements` receipt table — idempotent
 * mandatory-read acknowledgements. REQ-ACK-003..006.
 *
 * @category  Database
 * @package   OCA\LaunchPad\Db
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

namespace OCA\LaunchPad\Db;

use DateTime;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Mapper for Acknowledgement receipts.
 *
 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
 *
 * @extends QBMapper<Acknowledgement>
 */
class AcknowledgementMapper extends QBMapper {
	use ColumnMatchQueries;

	/**
	 * Constructor
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(
			db: $db,
			tableName: 'launchpad_acknowledgements',
			entityClass: Acknowledgement::class
		);
	}//end __construct()

	/**
	 * Determine whether a receipt already exists for the exact
	 * `(announcementKey, userId, contentVersion)` tuple. Backs the
	 * idempotency guarantee (REQ-ACK-003) and the outstanding-item
	 * calculation (REQ-ACK-002).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId The user ID.
	 * @param int $contentVersion The content version.
	 *
	 * @return bool True when a matching receipt exists.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function existsFor(
		string $announcementKey,
		string $userId,
		int $contentVersion,
	): bool {
		$match = ['announcement_key' => $announcementKey, 'user_id' => $userId, 'content_version' => $contentVersion];

		return $this->countWhere(match: $match) > 0;
	}//end existsFor()

	/**
	 * Return the single receipt for an exact tuple, or null when none
	 * exists. Used to surface the original `acknowledgedAt` on an
	 * idempotent repeat (REQ-ACK-003).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId The user ID.
	 * @param int $contentVersion The content version.
	 *
	 * @return Acknowledgement|null The receipt or null.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function findOneFor(
		string $announcementKey,
		string $userId,
		int $contentVersion,
	): ?Acknowledgement {
		$qb = $this->selectWhere(match: ['announcement_key' => $announcementKey, 'user_id' => $userId, 'content_version' => $contentVersion]);
		$qb->setMaxResults(maxResults: 1);

		$entities = $this->findEntities(query: $qb);
		if (empty($entities) === true) {
			return null;
		}

		return $entities[0];
	}//end findOneFor()

	/**
	 * Every stored confirmation in id order: the rows the one-off copy into the register reads.
	 *
	 * @return list<Acknowledgement> The confirmations.
	 *
	 * @spec openspec/changes/acknowledgements-report-template/proposal.md
	 */
	public function findAllReceipts(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->orderBy(sort: 'id', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findAllReceipts()

	/**
	 * Find every receipt for an announcement at a given content version.
	 * Backs the read-receipt report (REQ-ACK-004).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param int $contentVersion The content version.
	 *
	 * @return Acknowledgement[] The receipts (may be empty).
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function findByAnnouncement(
		string $announcementKey,
		int $contentVersion,
	): array {
		$qb = $this->selectWhere(match: ['announcement_key' => $announcementKey, 'content_version' => $contentVersion]);
		$qb->orderBy(sort: 'acknowledged_at', order: 'ASC')
			->addOrderBy(sort: 'id', order: 'ASC');

		return $this->findEntities(query: $qb);
	}//end findByAnnouncement()

	/**
	 * Find all receipts the given user holds for an announcement across
	 * every content version. Used to answer "which version has this user
	 * already acknowledged" (REQ-ACK-005 `reacknowledgeOnChange = 0`).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId The user ID.
	 *
	 * @return Acknowledgement[] The receipts (may be empty).
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function findByUserForAnnouncement(
		string $announcementKey,
		string $userId,
	): array {
		$qb = $this->selectWhere(match: ['announcement_key' => $announcementKey, 'user_id' => $userId]);
		$qb->orderBy(sort: 'content_version', order: 'DESC');

		return $this->findEntities(query: $qb);
	}//end findByUserForAnnouncement()

	/**
	 * Every receipt the user holds for any of these announcements, at any
	 * content version, in one query per 1000 keys. Backs the pending list
	 * (REQ-ACK-002, REQ-ACK-005).
	 *
	 * @param string       $userId           The user ID.
	 * @param list<string> $announcementKeys The announcement keys.
	 *
	 * @return Acknowledgement[] The receipts (may be empty).
	 *
	 * @spec openspec/specs/dashboard-acknowledgements/spec.md
	 */
	public function findByUserForAnnouncements(string $userId, array $announcementKeys): array {
		return $this->findWhereIn(column: 'announcement_key', values: array_map('strval', $announcementKeys), match: ['user_id' => $userId]);
	}//end findByUserForAnnouncements()

	/**
	 * Insert a receipt row. Throws on duplicate — the caller is expected
	 * to swallow the unique-constraint violation for idempotent semantics
	 * (REQ-ACK-003).
	 *
	 * @param string $announcementKey The announcement identity.
	 * @param string $userId The user ID.
	 * @param int $contentVersion The content version.
	 *
	 * @return Acknowledgement The inserted receipt.
	 *
	 * @throws \OCP\DB\Exception When the unique constraint is violated.
	 *
	 * @spec openspec/changes/dashboard-acknowledgements/specs/dashboard-acknowledgements/spec.md
	 */
	public function record(
		string $announcementKey,
		string $userId,
		int $contentVersion,
	): Acknowledgement {
		$entity = new Acknowledgement();
		// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters
		// Entity setters resolve via __call which forwards $args[0]; named
		// parameters MUST NOT be used here.
		$entity->setAnnouncementKey($announcementKey);
		$entity->setUserId($userId);
		$entity->setContentVersion($contentVersion);
		$entity->setAcknowledgedAt(new DateTime());
		// phpcs:enable CustomSniffs.Functions.NamedParameters.RequireNamedParameters

		return $this->insert(entity: $entity);
	}//end record()

	/**
	 * Of the given announcement keys, the ones the user holds a receipt
	 * for at any version, in one query. Backs the "I have read this" state
	 * of every card in a list (REQ-ANN-007).
	 *
	 * @param string   $userId           The user.
	 * @param string[] $announcementKeys The keys to look for.
	 *
	 * @return string[] The keys the user confirmed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-announcement-form-board-sync/specs/announcements/spec.md#requirement-an-announcement-asks-for-a-read-confirmation-req-ann-007
	 */
	public function findKeysConfirmedBy(string $userId, array $announcementKeys): array {
		if ($announcementKeys === []) {
			return [];
		}

		$qb = $this->selectWhere(match: ['user_id' => $userId]);
		$qb->andWhere(
			$qb->expr()->in(
				x: 'announcement_key',
				y: $qb->createNamedParameter(
					value: array_values($announcementKeys),
					type: IQueryBuilder::PARAM_STR_ARRAY
				)
			)
		);

		$keys = array_map(
			array: $this->findEntities(query: $qb),
			callback: static fn (Acknowledgement $receipt): string => (string) $receipt->getAnnouncementKey()
		);

		return array_values(array_unique($keys));
	}//end findKeysConfirmedBy()
}//end class
