<?php

/**
 * AnnouncementLikes
 *
 * Which announcements a reader liked, read from Nextcloud's comments table
 * in one query. A like is a comment with the verb `like` by the reader on
 * the announcement ({@see \OCA\LaunchPad\Service\AnnouncementCommentService}).
 *
 * @category  Db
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

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * ICommentsManager reads one object at a time when the actor matters, so
 * the "liked by me" flag of a list is read here, from the same table.
 *
 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
 */
class AnnouncementLikes {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Of the given announcements, the ones the user liked, in one query per
	 * 1000 announcements.
	 *
	 * @param string       $objectType The comments object type of an announcement.
	 * @param string       $verb       The verb of a like.
	 * @param string       $userId     The reader.
	 * @param list<string> $uuids      The announcements.
	 *
	 * @return array<string, true> The liked uuids as keys.
	 *
	 * @spec openspec/changes/engagement-announcements/specs/announcements/spec.md#requirement-readers-like-and-comment-through-nextcloud-comments-req-ann-002
	 */
	public function likedBy(string $objectType, string $verb, string $userId, array $uuids): array {
		$liked = [];
		foreach (array_chunk(array_values(array_unique($uuids)), 1000) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('object_id')
				->from('comments')
				->where($qb->expr()->eq('object_type', $qb->createNamedParameter($objectType)))
				->andWhere($qb->expr()->eq('verb', $qb->createNamedParameter($verb)))
				->andWhere($qb->expr()->eq('actor_type', $qb->createNamedParameter('users')))
				->andWhere($qb->expr()->eq('actor_id', $qb->createNamedParameter($userId)))
				->andWhere($qb->expr()->in('object_id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			$result = $qb->executeQuery();
			foreach ($result->fetchAll() as $row) {
				$liked[(string)$row['object_id']] = true;
			}

			$result->closeCursor();
		}

		return $liked;
	}//end likedBy()
}//end class
